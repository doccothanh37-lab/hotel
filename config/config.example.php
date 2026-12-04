<?php
return [
  'app' => ['name'=>'Hotel SaaS','url'=>'https://hotel.example.com','env'=>'production','timezone'=>'Asia/Ho_Chi_Minh','key'=>'CHANGE_TO_RANDOM_64_HEX_CHARS'],
  'db' => ['host'=>'127.0.0.1','port'=>3306,'name'=>'hotel_saas','user'=>'hotel_user','pass'=>'CHANGE_ME','charset'=>'utf8mb4'],
  // Tenant payment settings are configured in /admin/payment-settings.
  // These platform-level examples are retained for legacy compatibility only.
  'payments' => [
    'vietqr'=>['bank_id'=>'970436','account_no'=>'','account_name'=>'','template'=>'compact2'],
    'bank'=>['webhook_secret'=>'CHANGE_TO_BANK_WEBHOOK_SECRET'],
    'vietcombank'=>[
      'mode'=>'sepay_oneqr',
      'sepay_api_base'=>'https://userapi.sepay.vn/v2',
      'sepay_api_token'=>'',
      'bank_account_xid'=>'',
      'terminal_id'=>'',
      'webhook_secret'=>'',
    ],
    'momo'=>['environment'=>'sandbox','partner_code'=>'','access_key'=>'','secret_key'=>'','partner_name'=>'Hotel SaaS','store_id'=>'HotelSaaS'],
  ],
  'zalo'=>['oa_id'=>'','access_token'=>'','api_url'=>'https://openapi.zalo.me/v3.0/oa/message/cs'],
];
