require("dotenv").config();
const express = require("express");
const session = require("express-session");
const SQLiteStore = require("connect-sqlite3")(session);
const Database = require("better-sqlite3");
const bcrypt = require("bcryptjs");
const helmet = require("helmet");
const path = require("path");
const crypto = require("crypto");

const app = express();
const db = new Database(process.env.DB_FILE || "hoteldesk.sqlite");
db.pragma("journal_mode = WAL");
db.exec(`
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL,
 password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'admin', created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS rooms (
 id INTEGER PRIMARY KEY AUTOINCREMENT, room_no TEXT UNIQUE NOT NULL, room_type TEXT NOT NULL,
 price INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'available', note TEXT DEFAULT ''
);
CREATE TABLE IF NOT EXISTS bookings (
 id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, guest_name TEXT NOT NULL,
 phone TEXT, zalo_user_id TEXT, room_id INTEGER NOT NULL, checkin TEXT NOT NULL, checkout TEXT NOT NULL,
 guests INTEGER DEFAULT 1, nights INTEGER NOT NULL, total INTEGER NOT NULL,
 paid INTEGER DEFAULT 0, status TEXT DEFAULT 'booked', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(room_id) REFERENCES rooms(id)
);
CREATE TABLE IF NOT EXISTS payments (
 id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER NOT NULL, amount INTEGER NOT NULL,
 method TEXT DEFAULT 'vietqr', reference TEXT, status TEXT DEFAULT 'pending', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(booking_id) REFERENCES bookings(id)
);
`);
const count = db.prepare("SELECT COUNT(*) n FROM rooms").get().n;
if (!count) {
 const ins = db.prepare("INSERT INTO rooms(room_no,room_type,price,status) VALUES(?,?,?,'available')");
 const tx = db.transaction(() => {
   for (let i=1;i<=30;i++) ins.run(String(100+i), i<=12?"Standard":i<=24?"Deluxe":"Suite", i<=12?450000:i<=24?650000:950000);
 });
 tx();
}
if (!db.prepare("SELECT id FROM users WHERE username=?").get(process.env.ADMIN_USERNAME || "admin")) {
 const username = process.env.ADMIN_USERNAME || "admin";
 const password = process.env.ADMIN_PASSWORD || "ChangeMe123!";
 db.prepare("INSERT INTO users(username,password_hash,role) VALUES(?,?,?)")
   .run(username, bcrypt.hashSync(password, 12), "admin");
}
app.use(helmet({ contentSecurityPolicy: false }));
app.use(express.json({limit:"1mb"}));
app.use(express.urlencoded({extended:false}));
app.use(session({
 secret: process.env.SESSION_SECRET || "development-only-change-this-secret",
 resave:false, saveUninitialized:false,
 store:new SQLiteStore({db: "sessions.sqlite", dir: process.cwd()}),
 cookie:{httpOnly:true,sameSite:"lax",secure:process.env.NODE_ENV==="production",maxAge:8*60*60*1000}
}));
app.use(express.static(path.join(__dirname,"public")));
const auth=(req,res,next)=>req.session.user?next():res.status(401).json({error:"Vui lòng đăng nhập."});
const admin=(req,res,next)=>req.session.user?.role==="admin"?next():res.status(403).json({error:"Không đủ quyền."});
const setting=(key)=>process.env[key]||"";
const getBooking=(code)=>db.prepare(`SELECT b.*,r.room_no,r.room_type FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.code=?`).get(code);

app.post("/api/login",(req,res)=>{
 const {username,password}=req.body||{};
 const u=db.prepare("SELECT * FROM users WHERE username=?").get(username||"");
 if(!u||!bcrypt.compareSync(password||"",u.password_hash)) return res.status(401).json({error:"Sai tài khoản hoặc mật khẩu."});
 req.session.user={id:u.id,username:u.username,role:u.role}; res.json({user:req.session.user});
});
app.post("/api/logout",(req,res)=>req.session.destroy(()=>res.json({ok:true})));
app.get("/api/me",(req,res)=>res.json({user:req.session.user||null,hotel:{name:setting("HOTEL_NAME")||"HotelDesk",phone:setting("HOTEL_PHONE")}}));

app.get("/api/dashboard",auth,(req,res)=>{
 const rooms=db.prepare("SELECT status,COUNT(*) count FROM rooms GROUP BY status").all();
 const revenue=db.prepare("SELECT COALESCE(SUM(total),0) total FROM bookings WHERE paid=1").get().total;
 const bookings=db.prepare(`SELECT b.*,r.room_no FROM bookings b JOIN rooms r ON r.id=b.room_id ORDER BY b.id DESC LIMIT 8`).all();
 res.json({rooms,revenue,bookings});
});
app.get("/api/rooms",auth,(req,res)=>res.json(db.prepare("SELECT * FROM rooms ORDER BY room_no").all()));
app.post("/api/rooms",auth,admin,(req,res)=>{
 const {room_no,room_type,price}=req.body||{};
 if(!room_no||!room_type||!Number.isInteger(Number(price))||Number(price)<0) return res.status(400).json({error:"Thông tin phòng không hợp lệ."});
 try { const info=db.prepare("INSERT INTO rooms(room_no,room_type,price) VALUES(?,?,?)").run(String(room_no).trim(),room_type,Number(price)); res.json({id:info.lastInsertRowid}); }
 catch(e){res.status(409).json({error:"Số phòng đã tồn tại."});}
});
app.patch("/api/rooms/:id",auth,admin,(req,res)=>{
 const r=db.prepare("SELECT * FROM rooms WHERE id=?").get(req.params.id); if(!r)return res.status(404).json({error:"Không tìm thấy phòng."});
 const status=req.body.status??r.status, price=Number(req.body.price??r.price);
 if(!["available","booked","occupied","maintenance"].includes(status)||!Number.isInteger(price)||price<0)return res.status(400).json({error:"Dữ liệu không hợp lệ."});
 db.prepare("UPDATE rooms SET status=?,price=?,room_type=?,note=? WHERE id=?").run(status,price,req.body.room_type??r.room_type,req.body.note??r.note,r.id);res.json({ok:true});
});
app.get("/api/bookings",auth,(req,res)=>res.json(db.prepare(`SELECT b.*,r.room_no,r.room_type FROM bookings b JOIN rooms r ON r.id=b.room_id ORDER BY b.id DESC`).all()));
app.post("/api/bookings",auth,(req,res)=>{
 const {guest_name,phone,zalo_user_id,room_id,checkin,checkout,guests}=req.body||{};
 if(!guest_name||!room_id||!checkin||!checkout||!Number.isInteger(Date.parse(checkin))||!Number.isInteger(Date.parse(checkout)))return res.status(400).json({error:"Vui lòng nhập đủ thông tin hợp lệ."});
 const nights=Math.round((Date.parse(checkout)-Date.parse(checkin))/86400000);
 if(nights<1)return res.status(400).json({error:"Ngày trả phòng phải sau ngày nhận phòng."});
 const room=db.prepare("SELECT * FROM rooms WHERE id=?").get(room_id);
 if(!room||room.status!=="available")return res.status(409).json({error:"Phòng không còn trống."});
 // Prevent overlapping reservations for the selected room.
 const conflict=db.prepare(`SELECT id FROM bookings WHERE room_id=? AND status IN ('booked','checked_in') AND checkin < ? AND checkout > ?`).get(room_id,checkout,checkin);
 if(conflict)return res.status(409).json({error:"Phòng đã có đặt phòng trùng thời gian."});
 const code="HD"+crypto.randomBytes(4).toString("hex").toUpperCase();
 const total=nights*room.price;
 const info=db.prepare(`INSERT INTO bookings(code,guest_name,phone,zalo_user_id,room_id,checkin,checkout,guests,nights,total)
 VALUES(?,?,?,?,?,?,?,?,?,?)`).run(code,guest_name,phone||"",zalo_user_id||"",room_id,checkin,checkout,Number(guests)||1,nights,total);
 db.prepare("UPDATE rooms SET status='booked' WHERE id=?").run(room_id);
 res.json({id:info.lastInsertRowid,code,total});
});
app.get("/api/bookings/:code",auth,(req,res)=>{const b=getBooking(req.params.code);b?res.json(b):res.status(404).json({error:"Không tìm thấy đặt phòng."})});
app.post("/api/bookings/:code/payment",auth,(req,res)=>{
 const b=getBooking(req.params.code);if(!b)return res.status(404).json({error:"Không tìm thấy đặt phòng."});
 const ref=String(req.body.reference||"").slice(0,100);
 db.prepare("INSERT INTO payments(booking_id,amount,reference,status) VALUES(?,?,?,'confirmed')").run(b.id,b.total,ref);
 db.prepare("UPDATE bookings SET paid=1 WHERE id=?").run(b.id);res.json({ok:true});
});
app.post("/api/bookings/:code/checkin",auth,(req,res)=>{
 const b=getBooking(req.params.code);if(!b)return res.status(404).json({error:"Không tìm thấy đặt phòng."});
 db.prepare("UPDATE bookings SET status='checked_in' WHERE id=?").run(b.id);
 db.prepare("UPDATE rooms SET status='occupied' WHERE id=?").run(b.room_id);res.json({ok:true});
});
app.post("/api/bookings/:code/checkout",auth,(req,res)=>{
 const b=getBooking(req.params.code);if(!b)return res.status(404).json({error:"Không tìm thấy đặt phòng."});
 db.prepare("UPDATE bookings SET status='checked_out' WHERE id=?").run(b.id);
 db.prepare("UPDATE rooms SET status='available' WHERE id=?").run(b.room_id);res.json({ok:true});
});
app.get("/api/bookings/:code/qr",auth,(req,res)=>{
 const b=getBooking(req.params.code);if(!b)return res.status(404).json({error:"Không tìm thấy đặt phòng."});
 const bank=setting("BANK_ID"),account=setting("BANK_ACCOUNT");
 if(!bank||!account)return res.status(400).json({error:"Chưa cấu hình tài khoản nhận tiền."});
 const url=`https://img.vietqr.io/image/${encodeURIComponent(bank)}-${encodeURIComponent(account)}-compact2.png?amount=${b.total}&addInfo=${encodeURIComponent("Thanh toan "+b.code)}&accountName=${encodeURIComponent(setting("BANK_ACCOUNT_NAME"))}`;
 res.json({url,amount:b.total,bank,account,accountName:setting("BANK_ACCOUNT_NAME")});
});
app.post("/api/bookings/:code/send-zalo",auth,async(req,res)=>{
 const b=getBooking(req.params.code);if(!b)return res.status(404).json({error:"Không tìm thấy đặt phòng."});
 if(!setting("ZALO_OA_ACCESS_TOKEN")||!setting("ZALO_TEMPLATE_ID"))return res.status(400).json({error:"Chưa cấu hình Zalo OA access token và template ID."});
 if(!b.zalo_user_id)return res.status(400).json({error:"Đặt phòng chưa có Zalo User ID của khách."});
 const payload={recipient:{user_id:b.zalo_user_id},template:{template_id:setting("ZALO_TEMPLATE_ID"),template_data:{
  hotel_name:setting("HOTEL_NAME")||"HotelDesk",guest_name:b.guest_name,booking_code:b.code,
  room_no:b.room_no,checkin:b.checkin,checkout:b.checkout,total:String(b.total)
 }}};
 try{
  const response=await fetch("https://openapi.zalo.me/v3.0/oa/message/template",{method:"POST",headers:{"Content-Type":"application/json","access_token":setting("ZALO_OA_ACCESS_TOKEN")},body:JSON.stringify(payload)});
  const data=await response.json();if(!response.ok||data.error!==0)return res.status(502).json({error:"Zalo chưa gửi được tin nhắn.",detail:data});
  res.json({ok:true,data});
 }catch(e){res.status(502).json({error:"Không kết nối được Zalo OA."});}
});
app.get("/api/settings/public",(req,res)=>res.json({hotelName:setting("HOTEL_NAME")||"HotelDesk",hotelPhone:setting("HOTEL_PHONE"),hotelAddress:setting("HOTEL_ADDRESS")}));
app.get("*",(req,res)=>res.sendFile(path.join(__dirname,"public","index.html")));
const port=Number(process.env.PORT)||3000;
app.listen(port, "0.0.0.0", ()=>console.log(`HotelDesk running on port ${port}`));
