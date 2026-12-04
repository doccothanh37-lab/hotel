<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/Services.php';
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
// Retry booking confirmations and check-in instructions whose prior Zalo send failed.
$q=db()->prepare("SELECT b.id FROM bookings b JOIN customers c ON c.id=b.customer_id WHERE b.payment_status='paid' AND c.zalo_consent_at IS NOT NULL AND c.zalo_user_id IS NOT NULL ORDER BY b.id");
$q->execute();$confirmationSent=0;$checkinSent=0;
foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){
  if(send_booking_confirmation((int)$id))$confirmationSent++;
  if(send_checkin_notification((int)$id))$checkinSent++;
}
echo "Booking confirmations sent/previously sent: {$confirmationSent}\n";
echo "Check-in notifications sent/previously sent: {$checkinSent}\n";
