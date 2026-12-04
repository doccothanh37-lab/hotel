<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/Services.php';
require __DIR__.'/../app/OnlineGateway.php';
header('Content-Type: application/json; charset=utf-8');
$data=json_decode(file_get_contents('php://input'),true);
if(!is_array($data) || empty($data['orderId'])){http_response_code(400);echo json_encode(['ok'=>false]);exit;}
try{
  // Resolve tenant first: every hotel may have its own MoMo merchant credentials.
  $q=db()->prepare("SELECT p.transaction_ref,p.amount,p.tenant_id,p.provider,b.booking_code FROM payments p JOIN bookings b ON b.id=p.booking_id WHERE p.transaction_ref=? AND p.provider='momo' LIMIT 1");
  $q->execute([(string)$data['orderId']]);$payment=$q->fetch();
  if(!$payment){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'unknown_order']);exit;}
  $tenantId=(int)$payment['tenant_id'];
  if(!momo_verify_ipn($data,$tenantId)){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'invalid_signature']);exit;}
  $c=tenant_momo_config($tenantId);
  if(!hash_equals((string)$c['partner_code'],(string)($data['partnerCode']??''))){http_response_code(400);exit;}
  if((int)($data['resultCode']??-1)!==0){http_response_code(204);exit;}
  if((int)$payment['amount']!==(int)($data['amount']??0)){http_response_code(400);exit;}
  if(confirm_payment($payment['transaction_ref'],['amount'=>(int)$data['amount'],'momo'=>$data],'momo')){http_response_code(204);exit;}
  http_response_code(422);
}catch(Throwable $e){error_log('MoMo IPN: '.$e->getMessage());http_response_code(500);echo json_encode(['ok'=>false]);}
