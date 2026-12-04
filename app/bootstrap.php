<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) { session_set_cookie_params(['httponly'=>true,'secure'=>(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'samesite'=>'Lax']); session_start(); } elseif (PHP_SAPI === 'cli' && session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$configFile = __DIR__ . '/../config/config.php';
if (!file_exists($configFile)) { http_response_code(500); exit('Missing config/config.php. Copy config.example.php and configure database.'); }
$GLOBALS['config'] = require $configFile;
date_default_timezone_set($GLOBALS['config']['app']['timezone'] ?? 'Asia/Ho_Chi_Minh');
function cfg(string $key, $default=null) { $v=$GLOBALS['config']; foreach(explode('.', $key) as $p){ if(!is_array($v)||!array_key_exists($p,$v)) return $default; $v=$v[$p]; } return $v; }
function db(): PDO { static $pdo=null; if(!$pdo){$c=cfg('db'); $pdo=new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}",$c['user'],$c['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);} return $pdo; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path=''): string { return rtrim(cfg('app.url'),'/').'/'.ltrim($path,'/'); }
function redirect(string $path): never { header('Location: '.url($path)); exit; }
function csrf(): string { if(empty($_SESSION['_csrf'])) $_SESSION['_csrf']=bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function verify_csrf(): void { if(!hash_equals($_SESSION['_csrf']??'', $_POST['_csrf']??'')){http_response_code(419);exit('CSRF token invalid');} }
function user(): ?array { return $_SESSION['user']??null; }
function require_login(): void { if(!user()) redirect('login'); }
function require_role(array $roles): void { require_login(); if(!in_array(user()['role'],$roles,true)){http_response_code(403);exit('Forbidden');} }
function tenant_id(): ?int { $u=user(); if(!$u || $u['tenant_id']===null) return null; return (int)$u['tenant_id']; }
function encrypt_secret(?string $plain): ?string { if($plain===null||$plain==='')return null; $key=hash('sha256',(string)cfg('app.key'),true); $iv=random_bytes(12); $tag=''; $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag); return base64_encode($iv.$tag.$cipher); }
function decrypt_secret(?string $enc): string { if(!$enc)return ''; $raw=base64_decode($enc,true); if(!$raw||strlen($raw)<29)return ''; $key=hash('sha256',(string)cfg('app.key'),true); return openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16))?:''; }
function layout(string $title, string $content): void { $u=user(); ?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> · <?=e(cfg('app.name'))?></title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="<?=e(url('assets/app.css'))?>" rel="stylesheet"></head><body><nav class="navbar navbar-expand-lg navbar-dark bg-dark"><div class="container"><a class="navbar-brand" href="<?=e(url())?>">Hotel SaaS</a><div class="ms-auto text-white small"><?php if($u): ?><?=e($u['name'])?> · <a class="text-white" href="<?=e(url('logout'))?>">Đăng xuất</a><?php else: ?><a class="text-white" href="<?=e(url('login'))?>">Quản trị</a><?php endif; ?></div></div></nav><main class="container py-4"><?=$content?></main><footer class="text-center text-secondary small py-4">Hotel SaaS · PHP + MySQL</footer></body></html><?php }
