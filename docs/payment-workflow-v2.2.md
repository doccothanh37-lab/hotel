# Hotel SaaS v2.2 – thanh toán theo từng khách sạn

## Mô hình thanh toán đã chọn

- Vietcombank cá nhân: website sinh QR VietQR theo từng đơn (số tiền + nội dung chuyển khoản duy nhất). Đây chỉ là QR chuyển khoản; không có API đọc số dư hay webhook từ Vietcombank cá nhân. Nhân viên phải xác minh tiền vào trong VCB Digibank trước khi xác nhận.
- MoMo: mỗi tenant lưu Partner Code, Access Key, Secret Key, môi trường, Partner Name và Store ID riêng. Access Key/Secret Key được mã hóa AES-256-GCM bằng `app.key`.
- Zalo OA: mỗi tenant lưu OA ID, Access Token và API URL riêng; Access Token được mã hóa. Khách phải có OA UID hợp lệ và consent.

## Nâng cấp database

Sao lưu trước, sau đó chạy đúng một lần trên cơ sở dữ liệu v2.1:

```bash
mysql -u USER -p hotel_saas < database/migration-004-tenant-payments.sql
```

Cài mới: import `database/schema.sql`; không chạy migration 004 sau đó.

## Cấu hình từng khách sạn

Đăng nhập bằng tài khoản `owner` hoặc `manager` của khách sạn, mở:

- `/admin/payment-settings` – số tài khoản Vietcombank, chủ tài khoản, merchant MoMo và Zalo OA.
- `/admin/payments` – danh sách giao dịch, đối soát và xác nhận tiền vào.
- `/admin/notifications` – lịch sử gửi Zalo.

Mỗi khách sạn cần được cấp tài khoản owner. Tạo bằng CLI:

```bash
php bin-create-admin.php "Hotel A Owner" owner-a@example.com 'STRONG_PASSWORD' 1
```

Thay `1` bằng `tenant_id` thực tế. Không dùng cùng tài khoản nhận tiền cho nhiều khách sạn nếu yêu cầu tiền về tài khoản độc lập.

### Vietcombank QR thủ công

1. Mở cấu hình của khách sạn và nhập số tài khoản Vietcombank, tên chủ tài khoản.
2. Bật Vietcombank QR.
3. Trang thanh toán hiển thị QR theo số tiền và mã tham chiếu duy nhất.
4. Nhân viên tự mở ứng dụng VCB, kiểm tra giao dịch đã ghi có và đối chiếu số tiền.
5. Vào `/admin/payments`, nhập số tiền nhận, mã giao dịch ngân hàng (nếu có), thời gian và ghi chú; bấm xác nhận.
6. Hệ thống ghi audit record, chuyển payment và booking sang paid/confirmed, sau đó thử gửi thông báo đặt phòng qua Zalo.

**Không xác nhận theo ảnh chụp màn hình hoặc thông báo do khách tự cung cấp.** Không bật webhook ngân hàng giả định cho tài khoản VCB cá nhân.

### MoMo theo từng khách sạn

Mỗi khách sạn nhập bộ merchant credentials do MoMo cấp cho chính merchant đó. Dùng Sandbox trước. IPN chung `/webhook-momo.php` tra cứu order ID để xác định tenant, sau đó xác minh chữ ký bằng secret key riêng của tenant. Không chia sẻ merchant credentials nếu tiền cần về các tài khoản độc lập.

### Zalo OA theo từng khách sạn

Mỗi khách sạn nhập OA ID, Access Token còn hiệu lực và API URL. Booking chỉ gửi tin khi khách đã cung cấp OA UID hợp lệ và đồng ý nhận tin. Số điện thoại không thay thế OA UID. Quyền gửi tin chủ động và nội dung thông báo phải tuân theo loại tin, cửa sổ tương tác và mẫu Zalo đã duyệt; adapter hiện tại gửi text qua OA Customer Service API, không tự động chuyển thành ZBS template.

## Gửi tin tự động

Cấu hình cron mỗi 15 phút:

```cron
*/15 * * * * /usr/bin/php /ABSOLUTE/PATH/hotel-saas/bin-send-checkins.php >> /ABSOLUTE/PATH/hotel-saas/storage/logs/checkins.log 2>&1
```

Lệnh thử gửi lại thông báo đặt phòng đã thanh toán và thông báo nhận phòng đến ngày, với điều kiện khách đã consent, có UID, đã gán phòng và đơn đã thanh toán. Thông tin mật khẩu cửa/WiFi chỉ gửi trong thông báo nhận phòng.

## URLs quản trị

- `/admin/payment-settings`
- `/admin/payments`
- `/admin/notifications`
- `/admin/integrations`

## Bảo mật và giới hạn

- Bảo vệ `config/config.php`, database, logs và `app.key`; không đưa secrets lên Git hoặc gửi trong chat.
- Sao lưu cả database lẫn app key. Mất app key sẽ không giải mã được mật khẩu phòng và access token OA/MoMo đã mã hóa.
- Phân quyền đối soát chỉ dành cho owner/manager của tenant; truy vấn payment luôn giới hạn tenant.
- Đây là xác nhận thủ công có audit trail, không phải kết nối ngân hàng tự động. Đối soát chỉ an toàn khi nhân viên xác minh giao dịch ghi có thật trong tài khoản.
- MoMo production và Zalo production phải được test end-to-end bằng credentials của từng khách sạn. Chưa thể xác nhận live delivery nếu chưa có merchant/OA credentials.
