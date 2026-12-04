<?php
declare(strict_types=1);

/** Tenant setting accessors. Secret values are AES-256-GCM encrypted with app.key. */
function tenant_setting(int $tenantId, string $key, ?string $default = null): ?string {
    $q = db()->prepare('SELECT setting_value FROM tenant_settings WHERE tenant_id=? AND setting_key=? LIMIT 1');
    $q->execute([$tenantId, $key]);
    $v = $q->fetchColumn();
    return $v === false ? $default : (string)$v;
}
function tenant_secret(int $tenantId, string $key, string $default = ''): string {
    $v = tenant_setting($tenantId, $key);
    return $v === null || $v === '' ? $default : decrypt_secret($v);
}
function save_tenant_setting(int $tenantId, string $key, string $value): void {
    $q = db()->prepare('INSERT INTO tenant_settings(tenant_id,setting_key,setting_value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    $q->execute([$tenantId, $key, $value]);
}
function save_tenant_secret(int $tenantId, string $key, string $plain): void {
    if ($plain === '') return; // blank form field means keep existing secret
    save_tenant_setting($tenantId, $key, encrypt_secret($plain) ?? '');
}
function tenant_momo_config(int $tenantId): array {
    // Do not fall back to platform-wide credentials: each hotel settles to its own merchant.
    return [
        'environment' => tenant_setting($tenantId, 'momo.environment', 'sandbox'),
        'partner_code' => tenant_setting($tenantId, 'momo.partner_code', ''),
        'access_key' => tenant_secret($tenantId, 'momo.access_key'),
        'secret_key' => tenant_secret($tenantId, 'momo.secret_key'),
        'partner_name' => tenant_setting($tenantId, 'momo.partner_name', 'Hotel'),
        'store_id' => tenant_setting($tenantId, 'momo.store_id', 'Hotel'),
    ];
}
function tenant_bank_config(int $tenantId): array {
    return [
        'enabled' => tenant_setting($tenantId, 'bank.enabled', '0') === '1',
        'bank_id' => tenant_setting($tenantId, 'bank.bank_id', '970436'), // Vietcombank BIN
        'account_no' => tenant_setting($tenantId, 'bank.account_no', ''),
        'account_name' => tenant_setting($tenantId, 'bank.account_name', ''),
        'template' => tenant_setting($tenantId, 'bank.template', 'compact2'),
    ];
}
function vietqr_image_url(array $payment, int $tenantId): string {
    $c = tenant_bank_config($tenantId);
    if (!$c['enabled'] || $c['account_no'] === '') return '';
    return 'https://img.vietqr.io/image/' . rawurlencode($c['bank_id']) . '-' . rawurlencode($c['account_no']) . '-' . rawurlencode($c['template']) . '.png?amount=' . (int)$payment['amount'] . '&addInfo=' . rawurlencode($payment['transaction_ref']) . '&accountName=' . rawurlencode($c['account_name']);
}

/** Provider callbacks must already be authenticated before calling this function. */
function confirm_payment(string $reference, array $payload, string $provider='bank'): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT p.*,b.status booking_status,b.payment_status booking_payment_status FROM payments p JOIN bookings b ON b.id=p.booking_id WHERE p.transaction_ref=? FOR UPDATE');
        $q->execute([$reference]); $p = $q->fetch();
        if (!$p) { $pdo->rollBack(); return false; }
        if (in_array($p['booking_status'], ['cancelled','expired'], true)) { $pdo->rollBack(); return false; }
        if ($p['status'] === 'paid') { $pdo->commit(); send_booking_confirmation((int)$p['booking_id']); return true; }
        if ($provider === 'momo' && $p['provider'] !== 'momo') { $pdo->rollBack(); return false; }
        if ($provider === 'bank' && !in_array($p['provider'], ['bank_api','vietqr'], true)) { $pdo->rollBack(); return false; }
        $received = (int)($payload['amount'] ?? 0);
        $expected = (int)round((float)$p['amount']);
        if ($received !== $expected) { $pdo->rollBack(); return false; }
        $q = $pdo->prepare("UPDATE payments SET status='paid',raw_payload=?,paid_at=NOW() WHERE id=? AND status='pending'");
        $q->execute([json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), $p['id']]);
        $q = $pdo->prepare("UPDATE bookings SET payment_status='paid',status='confirmed' WHERE id=? AND payment_status='unpaid'");
        $q->execute([$p['booking_id']]);
        $pdo->commit();
        send_booking_confirmation((int)$p['booking_id']);
        return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Manual bank reconciliation for personal Vietcombank accounts. This is an audited staff action, not an automatic bank callback. */
function manually_reconcile_payment(int $tenantId, int $paymentId, int $userId, int $receivedAmount, string $bankTransactionId, string $transferAt, string $note): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT p.*,b.payment_status,b.id booking_id,b.status booking_status FROM payments p JOIN bookings b ON b.id=p.booking_id WHERE p.id=? AND p.tenant_id=? AND b.tenant_id=? FOR UPDATE');
        $q->execute([$paymentId, $tenantId, $tenantId]); $p = $q->fetch();
        if (!$p) throw new RuntimeException('Không tìm thấy giao dịch thuộc khách sạn này.');
        if ($p['status'] === 'paid' || $p['payment_status'] === 'paid') throw new RuntimeException('Đơn này đã được xác nhận thanh toán.');
        if (in_array($p['booking_status'], ['cancelled','expired'], true)) throw new RuntimeException('Đơn đã hủy hoặc hết hạn, không thể xác nhận thanh toán.');
        if ($p['provider'] !== 'vietqr') throw new RuntimeException('Chỉ đối soát thủ công giao dịch QR ngân hàng.');
        if ($receivedAmount !== (int)round((float)$p['amount'])) throw new RuntimeException('Số tiền nhận không khớp số tiền đơn hàng.');
        $bankTransactionId = trim($bankTransactionId);
        if ($bankTransactionId !== '') {
            $dupe = $pdo->prepare('SELECT id FROM payment_reconciliations WHERE tenant_id=? AND bank_transaction_id=? LIMIT 1');
            $dupe->execute([$tenantId, $bankTransactionId]);
            if ($dupe->fetch()) throw new RuntimeException('Mã giao dịch ngân hàng này đã được đối soát.');
        }
        $q = $pdo->prepare("UPDATE payments SET status='paid',paid_at=NOW(),raw_payload=? WHERE id=? AND status='pending'");
        $q->execute([json_encode(['method'=>'manual_vietcombank_reconciliation','bank_transaction_id'=>$bankTransactionId,'amount_received'=>$receivedAmount,'transfer_at'=>$transferAt,'note'=>$note,'verified_by'=>$userId], JSON_UNESCAPED_UNICODE), $paymentId]);
        if ($q->rowCount() !== 1) throw new RuntimeException('Giao dịch đã được xử lý bởi phiên khác.');
        $q = $pdo->prepare("UPDATE bookings SET payment_status='paid',status='confirmed' WHERE id=? AND payment_status='unpaid'");
        $q->execute([$p['booking_id']]);
        $normalizedTransferAt = '';
        if ($transferAt !== '') { $dt = DateTime::createFromFormat('Y-m-d\TH:i', $transferAt) ?: new DateTime($transferAt); $normalizedTransferAt = $dt->format('Y-m-d H:i:s'); }
        $q = $pdo->prepare("INSERT INTO payment_reconciliations(tenant_id,payment_id,booking_id,verified_by,bank_transaction_id,amount_received,transfer_at,note,result) VALUES(?,?,?,?,?,?,NULLIF(?,''),?,'confirmed')");
        $q->execute([$tenantId,$paymentId,$p['booking_id'],$userId,$bankTransactionId ?: null,$receivedAmount,$normalizedTransferAt,$note]);
        $pdo->commit();
        send_booking_confirmation((int)$p['booking_id']);
        return true;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function zalo_send_text(string $userId, string $message, int $tenantId, int $bookingId, string $logChannel='zalo'): bool {
    $token = tenant_secret($tenantId, 'zalo.access_token');
    $api = tenant_setting($tenantId, 'zalo.api_url', 'https://openapi.zalo.me/v3.0/oa/message/cs');
    if ($token === '' || $userId === '') return false;
    $payload = ['recipient'=>['user_id'=>$userId], 'message'=>['text'=>$message]];
    $ch = curl_init($api);
    curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','access_token: '.$token],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_TIMEOUT=>15]);
    $response = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $decoded = is_string($response) ? json_decode($response, true) : null;
    $ok = $response !== false && $status >= 200 && $status < 300 && (!is_array($decoded) || (int)($decoded['error'] ?? 0) === 0);
    $messageId = is_array($decoded) ? (string)($decoded['data']['message_id'] ?? $decoded['message_id'] ?? '') : '';
    $q = db()->prepare('INSERT INTO notification_logs(tenant_id,booking_id,channel,recipient,provider_message_id,status,response) VALUES(?,?,?,?,?,?,?)');
    $q->execute([$tenantId,$bookingId,$logChannel,$userId,$messageId ?: null,$ok?'sent':'failed',$response===false?$err:(string)$response]);
    return $ok;
}
function send_booking_confirmation(int $bookingId): bool {
    $q = db()->prepare('SELECT b.*,c.name customer,c.zalo_user_id,t.name hotel FROM bookings b JOIN customers c ON c.id=b.customer_id JOIN tenants t ON t.id=b.tenant_id WHERE b.id=? AND c.zalo_consent_at IS NOT NULL');
    $q->execute([$bookingId]); $b = $q->fetch();
    if (!$b || !$b['zalo_user_id']) return false;
    $done = db()->prepare("SELECT COUNT(*) FROM notification_logs WHERE booking_id=? AND channel='zalo_booking' AND status='sent'");
    $done->execute([$bookingId]); if ((int)$done->fetchColumn() > 0) return true;
    $message = "{$b['hotel']} - Đặt phòng thành công\nMã đặt phòng: {$b['booking_code']}\nNgày nhận: {$b['checkin']}\nNgày trả: {$b['checkout']}\nSố tiền: ".number_format((float)$b['amount'],0,',','.')." VND\nThông tin số phòng và hướng dẫn nhận phòng sẽ được gửi khi đến ngày nhận phòng.";
    return zalo_send_text($b['zalo_user_id'],$message,(int)$b['tenant_id'],$bookingId,'zalo_booking');
}
function send_checkin_notification(int $bookingId): bool {
    $done = db()->prepare("SELECT COUNT(*) FROM notification_logs WHERE booking_id=? AND channel='zalo_checkin' AND status='sent'");
    $done->execute([$bookingId]); if ((int)$done->fetchColumn() > 0) return true;
    $q = db()->prepare("SELECT b.*,c.zalo_user_id,t.name hotel,r.room_number,r.door_password_enc,r.wifi_name,r.wifi_password_enc FROM bookings b JOIN customers c ON c.id=b.customer_id JOIN tenants t ON t.id=b.tenant_id LEFT JOIN rooms r ON r.id=b.room_id WHERE b.id=? AND b.payment_status='paid' AND c.zalo_consent_at IS NOT NULL");
    $q->execute([$bookingId]); $b = $q->fetch();
    if (!$b || !$b['room_number'] || !$b['zalo_user_id'] || $b['status']==='cancelled' || $b['checkin'] > date('Y-m-d')) return false;
    $door = decrypt_secret($b['door_password_enc']); $wifiPass = decrypt_secret($b['wifi_password_enc']);
    $message = "{$b['hotel']} - Thông tin nhận phòng\nMã đặt phòng: {$b['booking_code']}\nPhòng: {$b['room_number']}\nMật khẩu cửa: {$door}\nWiFi: {$b['wifi_name']}\nMật khẩu WiFi: {$wifiPass}";
    return zalo_send_text($b['zalo_user_id'],$message,(int)$b['tenant_id'],$bookingId,'zalo_checkin');
}
