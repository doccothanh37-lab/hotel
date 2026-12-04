<?php
declare(strict_types=1);
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => false,
    'error' => 'disabled_for_personal_vietcombank',
    'message' => 'Tài khoản Vietcombank cá nhân đang dùng QR chuyển khoản và đối soát thủ công. Không bật webhook/API ngân hàng cho cấu hình này.'
], JSON_UNESCAPED_UNICODE);
