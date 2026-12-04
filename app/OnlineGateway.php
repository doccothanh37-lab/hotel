<?php
declare(strict_types=1);

/** MoMo Standard Payment (captureWallet) integration. Credentials are per platform merchant. */
function momo_signature(array $fields, string $secret): string {
    $parts=[];
    foreach ($fields as $key=>$value) $parts[]=$key.'='.$value;
    return hash_hmac('sha256', implode('&',$parts), $secret);
}
function momo_create_checkout(array $booking, array $customer): array {
    require_once __DIR__ . '/Services.php';
    $c=tenant_momo_config((int)$booking['tenant_id']);
    foreach (['partner_code','access_key','secret_key'] as $key) if (empty($c[$key])) throw new RuntimeException('Thiếu cấu hình MoMo: '.$key);
    $orderId='HT'.(int)$booking['id'].'M'.strtoupper(bin2hex(random_bytes(4)));
    $requestId='REQ'.bin2hex(random_bytes(12));
    $amount=(int)round((float)$booking['amount']);
    $extraData=base64_encode(json_encode(['booking_id'=>(int)$booking['id'],'tenant_id'=>(int)$booking['tenant_id']],JSON_UNESCAPED_UNICODE));
    $ipnUrl=url('webhook-momo.php');
    $redirectUrl=url('momo-return/'.$booking['booking_code']);
    $orderInfo='Thanh toan dat phong '.$booking['booking_code'];
    $fields=[
        'accessKey'=>$c['access_key'], 'amount'=>$amount, 'extraData'=>$extraData,
        'ipnUrl'=>$ipnUrl, 'orderId'=>$orderId, 'orderInfo'=>$orderInfo,
        'partnerCode'=>$c['partner_code'], 'redirectUrl'=>$redirectUrl,
        'requestId'=>$requestId, 'requestType'=>'captureWallet'
    ];
    $payload=[
        'partnerCode'=>$c['partner_code'], 'partnerName'=>$c['partner_name']??'Hotel SaaS',
        'storeId'=>$c['store_id']??'HotelSaaS', 'requestId'=>$requestId,
        'amount'=>$amount, 'orderId'=>$orderId, 'orderInfo'=>$orderInfo,
        'redirectUrl'=>$redirectUrl, 'ipnUrl'=>$ipnUrl, 'lang'=>'vi',
        'requestType'=>'captureWallet', 'autoCapture'=>true, 'extraData'=>$extraData,
        'signature'=>momo_signature($fields,$c['secret_key'])
    ];
    $base=($c['environment']??'sandbox')==='production'?'https://payment.momo.vn':'https://test-payment.momo.vn';
    $ch=curl_init($base.'/v2/gateway/api/create');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json; charset=UTF-8'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_TIMEOUT=>35]);
    $raw=curl_exec($ch); $http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if ($raw===false || $http<200 || $http>=300) throw new RuntimeException('Không kết nối được MoMo (HTTP '.$http.'): '.$err);
    $result=json_decode($raw,true);
    if (!is_array($result) || (int)($result['resultCode']??-1)!==0 || empty($result['payUrl'])) throw new RuntimeException('MoMo từ chối tạo giao dịch: '.($result['message']??$raw));
    return ['order_id'=>$orderId,'request_id'=>$requestId,'pay_url'=>$result['payUrl'],'response'=>$result];
}
function momo_verify_ipn(array $data, int $tenantId): bool {
    require_once __DIR__ . '/Services.php';
    $c=tenant_momo_config($tenantId); if(empty($c['secret_key'])||empty($c['access_key'])) return false;
    $keys=['accessKey','amount','extraData','message','orderId','orderInfo','orderType','partnerCode','payType','requestId','responseTime','resultCode','transId'];
    $fields=[]; foreach($keys as $key){ if($key==='accessKey') $fields[$key]=$c['access_key']; else { if(!array_key_exists($key,$data)) return false; $fields[$key]=$data[$key]; } }
    return isset($data['signature']) && hash_equals(momo_signature($fields,$c['secret_key']), (string)$data['signature']);
}
