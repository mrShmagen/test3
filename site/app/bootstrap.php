<?php
declare(strict_types=1);
ini_set('display_errors','0');
ini_set('log_errors','1');
set_exception_handler(function(Throwable $e):void{
    error_log('[pivland-v2] '.get_class($e).': '.$e->getMessage());
    if(!headers_sent()){http_response_code(500);header('Content-Type: text/plain; charset=UTF-8');}
    echo 'Внутренняя ошибка. Обратитесь к администратору.';
});
$root=dirname(__DIR__);
$config=['timezone'=>'Europe/Simferopol','questions_per_day'=>7,'require_https'=>true];
if(is_file($root.'/config.php')){$custom=require $root.'/config.php';if(!is_array($custom))throw new RuntimeException('Invalid config');$config=array_replace($config,$custom);}
date_default_timezone_set($config['timezone']);
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/quiz.php';
if(!is_file($root.'/configpass.php')){http_response_code(503);header('Content-Type: text/plain; charset=UTF-8');exit('Пивляндия V2: создайте configpass.php для отдельной тестовой базы.');}
require $root.'/configpass.php';
if(!isset($host,$dbname,$username,$password)||$dbname==='TEST_DATABASE'||$dbname==='u1677858_report')throw new RuntimeException('Use a separate test database');
$db=new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4",$username,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone = '+00:00'");
unset($host,$dbname,$username,$password);
if(PHP_SAPI!=='cli'){
    $secure=!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off';
    if($config['require_https']&&!$secure){http_response_code(403);exit('Требуется HTTPS.');}
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    session_name('PIVLAND_V2');
    session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    header('X-Frame-Options: DENY');
}
