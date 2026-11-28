<?php
declare(strict_types=1);
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function q(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
function csrf():string{return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function hidden(string $name,mixed $value):string{return '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';}
function csrf_field():string{return hidden('csrf',csrf());}
function check_csrf():void{if(!is_string($_POST['csrf']??null)||!hash_equals(csrf(),$_POST['csrf'])){http_response_code(403);exit('Страница устарела. Обновите её и повторите действие.');}}
function post_string(string $key):string{return is_string($_POST[$key]??null)?trim($_POST[$key]):'';}
function redirect(string $page='home'):never{header('Location: index.php?page='.rawurlencode($page),true,303);exit;}
function flash(string $message,string $type='ok'):void{$_SESSION['flash']=[$message,$type];}
function take_flash():?array{$f=$_SESSION['flash']??null;unset($_SESSION['flash']);return $f;}
function audit(PDO $db,?int $id,string $event,array $details=[]):void{q($db,'INSERT INTO v2_audit(employee_id,event_type,details) VALUES(?,?,?)',[$id,$event,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);}
function local_day():string{return date('Y-m-d');}
function role_title(string $role):string{return ['employee'=>'Продавец','manager'=>'Менеджер','deputy'=>'Заместитель','admin'=>'Директор'][$role]??'Неизвестная роль';}
