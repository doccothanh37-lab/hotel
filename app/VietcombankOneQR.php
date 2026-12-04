<?php
declare(strict_types=1);

/** Vietcombank OneQR order-VA adapter via SePay API v2.
 * This is not a direct Vietcombank public API. It requires VCB OneQR activation,
 * a linked business/household account, an active TID, and SePay API credentials.
 */
function vcb_sepay_request(string $method, string $path, ?array $payload = null): array {
    $c = cfg('payments.vietcombank');
    $token = (string)($c['sepay_api_token'] ?? '');
    if ($token === '') throw new RuntimeException('Thiếu payments.vietcombank.sepay_api_token');
    $base = rtrim((string)($c['sepay_api_base'] ?? 'https://userapi.sepay.vn/v2'), '/');
    $url = $base . $path;
    $headers = ['Accept: application/json', 'Authorization: Bearer ' . $token];
    if ($payload !== null) $headers[] = 'Content-Type: application/json';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25,
    ]);
    $body = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($body === false) throw new RuntimeException('Không kết nối được SePay: ' . $err);
    $json = json_decode((string)$body, true);
    if ($status < 200 || $status >= 300 || !is_array($json) || (($json['status'] ?? '') !== 'success')) {
        throw new RuntimeException('SePay API lỗi HTTP ' . $status . ': ' . substr((string)$body, 0, 500));
    }
    return $json;
}

function vcb_create_order_payment(array $booking): array {
    $c = cfg('payments.vietcombank');
    $ba = trim((string)($c['bank_account_xid'] ?? ''));
    $tid = trim((string)($c['terminal_id'] ?? ''));
    if ($ba === '' || $tid === '') throw new RuntimeException('Cần cấu hình bank_account_xid và terminal_id Vietcombank OneQR.');
    // VCB requires 6–15 alphanumeric characters. Use the unique booking code.
    $orderCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)$booking['booking_code']));
    if (strlen($orderCode) < 6 || strlen($orderCode) > 15) throw new RuntimeException('Mã đặt phòng không hợp lệ cho Vietcombank OneQR (6–15 ký tự).');
    $result = vcb_sepay_request('POST', '/bank-accounts/' . rawurlencode($ba) . '/orders', [
        'tid' => $tid,
        'amount' => (int)round((float)$booking['amount']),
        'order_code' => $orderCode,
        'with_qrcode' => '1',
    ]);
    $data = $result['data'] ?? null;
    if (!is_array($data) || empty($data['id']) || empty($data['order_code']) || empty($data['qr_code_url']) && empty($data['qr_code'])) {
        throw new RuntimeException('SePay không trả về mã đơn hàng hoặc mã QR hợp lệ.');
    }
    return ['order_code' => (string)$data['order_code'], 'order_id' => (string)$data['id'], 'data' => $data, 'response' => $result];
}

function vcb_verify_sepay_webhook(string $raw, array $server): bool {
    $c = cfg('payments.vietcombank');
    $secret = (string)($c['webhook_secret'] ?? '');
    $signature = (string)($server['HTTP_X_SEPAY_SIGNATURE'] ?? '');
    $timestamp = (int)($server['HTTP_X_SEPAY_TIMESTAMP'] ?? 0);
    if ($secret === '' || $signature === '' || $timestamp < 1 || abs(time() - $timestamp) > 300) return false;
    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw, $secret);
    return hash_equals($expected, $signature);
}
