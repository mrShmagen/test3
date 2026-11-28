<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/personnel.php';
require_once __DIR__.'/app/profile.php';
$u=current_user($db);$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
if(!$u||!$id){http_response_code(404);exit;}
if((int)$u['id']!==$id&&!in_array($u['role'],['manager','deputy','admin'],true)){http_response_code(404);exit;}
if(!profile_table($db,'v2_staff_photos')){http_response_code(404);exit;}
$data=q($db,'SELECT image_data FROM v2_staff_photos WHERE employee_id=?',[$id])->fetchColumn();
if(!$data){http_response_code(404);exit;}
header('Content-Type: image/jpeg');header('Content-Length: '.strlen($data));echo $data;
