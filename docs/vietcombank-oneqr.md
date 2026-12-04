> **Legacy note (v2.2):** This OneQR/SePay integration is not used for the selected personal Vietcombank account. The v2.2 application disables the legacy OneQR webhook routes and uses per-hotel VietQR with manual reconciliation instead. This document is retained only for a future eligible business/household-business account after provider onboarding.

# Vietcombank OneQR – Hotel SaaS

## Phạm vi triển khai

Adapter này tích hợp Vietcombank OneQR qua **SePay API v2**. Đây không phải public API trực tiếp của Vietcombank. Vietcombank mô tả kết nối trực tiếp Host-to-Host/API theo hợp đồng riêng; đặc tả kỹ thuật, chứng thư và thông tin xác thực được cấp trong quá trình onboarding.

Với phương án SePay, yêu cầu:
- Tài khoản Vietcombank doanh nghiệp hoặc hộ kinh doanh.
- Ký/kích hoạt dịch vụ OneQR với Vietcombank và liên kết tài khoản trên SePay.
- Có ít nhất một Terminal ID (TID) do Vietcombank cấp.
- SePay API Token và UUID tài khoản ngân hàng (`ba_xid`).
- SePay Webhook tạo ở chế độ HMAC-SHA256, lấy Webhook Secret.

Tài liệu tham khảo:
- Vietcombank Host-to-Host/API: https://www.vietcombank.com.vn/To-chuc/Trang-chu-DCTC/Giai-phap/DCTC---Thanh-toan/DCTC---Ket-noi-he-thong
- SePay VCB OneQR onboarding: https://docs.sepay.vn/ket-noi-vietcombank-doanh-nghiep-ho-kinh-doanh.html
- SePay order VA API: https://developer.sepay.vn/vi/sepay-api/v2/don-hang/bat-dau-nhanh
- SePay webhook HMAC: https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc

## Cấu hình

Thêm vào `config/config.php`:

```php
'payments' => [
  'vietcombank' => [
    'mode' => 'sepay_oneqr',
    'sepay_api_base' => 'https://userapi.sepay.vn/v2',
    'sepay_api_token' => getenv('SEPAY_API_TOKEN'),
    'bank_account_xid' => getenv('SEPAY_VCB_ACCOUNT_XID'),
    'terminal_id' => getenv('VCB_TERMINAL_ID'),
    'webhook_secret' => getenv('SEPAY_WEBHOOK_SECRET'),
  ],
],
```

Các giá trị trên phải được cấp cho chính tài khoản merchant của bạn. Không dùng thông tin đăng nhập VCB Digibiz/VCB Cashup làm API token.

## Cài đặt

- Cài mới: import `database/schema.sql`.
- Nâng cấp v2: chạy `database/migration-003-vietcombank.sql` một lần.
- Đặt callback trong SePay Webhooks: `https://YOUR-DOMAIN/webhook-vietcombank.php`.
- Chọn phương thức xác thực HMAC-SHA256 và lưu secret vào `SEPAY_WEBHOOK_SECRET` trên server.
- Chỉ bật webhook cho giao dịch tiền vào và tài khoản Vietcombank đã liên kết.
- Khách thanh toán qua `/payment/{booking_code}` → bấm **Tạo QR Vietcombank OneQR**.

## Quy tắc xác nhận

Endpoint kiểm tra chữ ký HMAC theo timestamp + raw body, timestamp trong ±5 phút, `gateway=Vietcombank`, `transferType=in`, mã `code` khớp `order_code`, số tiền khớp tuyệt đối và event id được lưu chống trùng. Chỉ webhook hợp lệ mới gọi `confirm_payment()`.

## Giới hạn

Vietcombank OneQR qua SePay hiện yêu cầu tài khoản doanh nghiệp/hộ kinh doanh và TID hợp lệ. Nếu bạn cần kết nối H2H/API trực tiếp không qua SePay, phải lấy tài liệu tích hợp, cơ chế ký, chứng thư TLS/mTLS, endpoint và sandbox từ Vietcombank theo hợp đồng; adapter trực tiếp không thể suy đoán từ tài liệu công khai.
