# HotelDesk Online

Bộ khung ứng dụng quản lý khách sạn online cho quy mô 20–50 phòng (mặc định tạo 30 phòng).

## Đã có
- Đăng nhập quản trị, session cookie và mật khẩu băm bcrypt.
- Dashboard: tổng phòng, phòng trống, đang đặt/đang ở, doanh thu đã ghi nhận.
- Danh sách phòng, thêm phòng, sửa giá và trạng thái.
- Tạo đặt phòng, tính số đêm và tiền phòng, kiểm tra trùng lịch cùng phòng.
- Tạo QR VietQR theo thông tin ngân hàng cấu hình.
- Ghi nhận thanh toán thủ công (không tự đối soát ngân hàng).
- Hóa đơn có thể in/lưu PDF từ trình duyệt.
- Endpoint gửi tin nhắn mẫu qua Zalo Official Account (OA), cần Zalo User ID và template đã được duyệt.

## Chạy thử trên máy
Yêu cầu Node.js 20 trở lên.

```bash
cp .env.example .env
# Sửa SESSION_SECRET, ADMIN_PASSWORD, BANK_ID, BANK_ACCOUNT...
npm install
npm start
```

Mở `http://localhost:3000`. Tài khoản mặc định đọc từ `.env` (`admin` / `ChangeMe123!` nếu chưa đổi).

## Đưa lên internet

Bản cấu hình mẫu đã đặt `BANK_ID=VCB` (Vietcombank, BIN 970436). Hãy nhập số tài khoản và tên chủ tài khoản của chính khách sạn trong biến môi trường; không đưa thông tin đăng nhập ngân hàng vào hệ thống.
1. Tạo dịch vụ Node.js trên Render, Railway hoặc VPS.
2. Đặt Start Command là `npm start`, Node 20+.
3. Cấu hình toàn bộ biến môi trường trong `.env.example`.
4. Gắn domain và bật HTTPS.
5. Gắn persistent disk/volume và đặt `DB_FILE` vào đường dẫn trên volume. SQLite không phù hợp khi chạy nhiều bản sao server; khi mở rộng, chuyển sang PostgreSQL.
6. Sao lưu database thường xuyên, giới hạn quyền nhân viên và đổi mật khẩu quản trị mặc định.

## Kết nối Zalo OA

**Cảnh báo phiên bản API:** tài liệu Zalo hiện hành năm 2026 chuyển hướng tin nhắn mẫu giao dịch sang ZBS Template Message. Endpoint gửi Zalo trong starter này chỉ là phần tích hợp minh họa/legacy, cần được thay bằng đúng API, payload và template được OA của bạn duyệt trước khi vận hành thật. Không coi nút gửi Zalo là đã sẵn sàng production.
- Tạo/duy trì Zalo Official Account và đăng ký quyền API phù hợp.
- Lấy access token theo luồng OAuth chính thức; token có vòng đời và cần quy trình refresh an toàn.
- Tạo template tin nhắn giao dịch trên OA, gửi duyệt và đặt `ZALO_TEMPLATE_ID`.
- Lưu `ZALO_OA_ACCESS_TOKEN` ở biến môi trường phía server, tuyệt đối không đưa token vào HTML/frontend.
- Khi đặt phòng, nhập Zalo User ID hợp lệ của khách vào trường tương ứng. OA chỉ có thể nhắn trong phạm vi quyền và chính sách cửa sổ/tin nhắn của Zalo.
- API gửi mẫu hiện gửi thông tin đặt phòng cơ bản. Để gửi hóa đơn PDF hoặc QR như file/ảnh, cần triển khai luồng upload media và message phù hợp theo API OA hiện hành.

## Thanh toán
QR VietQR chỉ tạo nội dung chuyển khoản. Nút “Ghi nhận đã nhận tiền” là thao tác thủ công. Muốn tự động xác nhận, cần tích hợp ngân hàng/đơn vị trung gian thanh toán có webhook, xác thực chữ ký, chống gửi lặp và đối soát giao dịch. Không đánh dấu đã thanh toán chỉ vì khách hiển thị ảnh QR hoặc gửi ảnh biên lai.

## Lưu ý trước khi vận hành thật
Đây là starter có thể chạy và triển khai, chưa phải hệ thống production đã kiểm thử bảo mật/tuân thủ. Cần bổ sung phân quyền lễ tân/quản lý, đổi mật khẩu, giới hạn đăng nhập, CSRF protection, audit log, backup/restore, kiểm thử tải và quy trình bảo vệ dữ liệu khách. Trạng thái phòng hiện là trạng thái vận hành đơn giản; lịch sử nhiều lượt đặt/đổi phòng nên được mở rộng trước khi vận hành quy mô lớn.
