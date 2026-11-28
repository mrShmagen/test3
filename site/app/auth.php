<?php
declare(strict_types=1);
function current_user(PDO $db):?array{
    $id=$_SESSION['employee_id']??null;$token=$_SESSION['auth_token']??null;
    if(!$id||!is_string($token))return null;
    $row=q($db,'SELECT e.id,e.phone,e.first_name,e.last_name,e.role,e.store,e.additional_store,e.additional_store_2 FROM employees e JOIN v2_sessions s ON s.employee_id=e.id WHERE e.id=? AND e.is_active=1 AND s.token_hash=? AND s.expires_at>UTC_TIMESTAMP()',[$id,hash('sha256',$token)])->fetch();
    if(!$row||!in_array($row['role'],['employee','manager','deputy','admin'],true)){clear_local_session();return null;}
    return $row;
}
function clear_local_session():void{
    $_SESSION=[];
    if(session_status()===PHP_SESSION_ACTIVE){
        if(PHP_SAPI!=='cli'){$p=session_get_cookie_params();setcookie(session_name(),'', ['expires'=>1,'path'=>$p['path'],'secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Lax']);}
        session_destroy();
    }
}
function password_algorithm():string{return defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_BCRYPT;}
function make_password_hash(string $password):string{
    if($password===''||str_contains($password,"\0")||(password_algorithm()===PASSWORD_BCRYPT&&strlen($password)>72))throw new DomainException('Пароль требует сброса.');
    return password_hash($password,password_algorithm());
}
function normalize_phone(string $phone):string{
    $phone=trim($phone);
    if(!preg_match('/\A\+?[0-9() .-]{10,30}\z/',$phone))return '';
    $digits=preg_replace('/[^0-9]/','',$phone);
    if(strlen($digits)===10)$digits='7'.$digits;
    if(strlen($digits)===11&&$digits[0]==='8')$digits='7'.substr($digits,1);
    return preg_match('/\A7[0-9]{10}\z/',$digits)?$digits:'';
}
function login(PDO $db,string $phone,string $password):bool{
    $phone=normalize_phone($phone);
    if($phone===''||$password===''||strlen($password)>4096||str_contains($password,"\0"))return false;
    $keys=[hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??'unknown')),hash('sha256','phone:'.$phone)];
    foreach($keys as $key)q($db,'INSERT INTO v2_login_limits(bucket,attempts,window_start) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=IF(window_start<UTC_TIMESTAMP()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start<UTC_TIMESTAMP()-INTERVAL 15 MINUTE,UTC_TIMESTAMP(),window_start)',[$key]);
    foreach($keys as $i=>$key)if((int)q($db,'SELECT attempts FROM v2_login_limits WHERE bucket=?',[$key])->fetchColumn()>($i===0?60:8))return false;
    $user=q($db,'SELECT e.id,e.role,c.password_hash FROM employees e JOIN v2_credentials c ON c.employee_id=e.id WHERE e.phone=? AND e.is_active=1 LIMIT 1',[$phone])->fetch();
    $hash=$user['password_hash']??'$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid=!(strlen($password)>72&&str_starts_with($hash,'$2'))&&password_verify($password,$hash);
    if(!$user||!$valid||!in_array($user['role'],['employee','manager','deputy','admin'],true))return false;
    $token=bin2hex(random_bytes(32));
    $db->beginTransaction();
    try{
        q($db,'INSERT INTO v2_sessions(employee_id,token_hash,expires_at) VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 24 HOUR) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at),created_at=UTC_TIMESTAMP()',[$user['id'],hash('sha256',$token)]);
        if(password_needs_rehash($hash,password_algorithm()))q($db,'UPDATE v2_credentials SET password_hash=? WHERE employee_id=?',[make_password_hash($password),$user['id']]);
        q($db,'DELETE FROM v2_login_limits WHERE bucket=?',[$keys[1]]);
        audit($db,(int)$user['id'],'login');$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
    session_regenerate_id(true);
    $_SESSION=['employee_id'=>(int)$user['id'],'auth_token'=>$token,'csrf'=>bin2hex(random_bytes(32))];
    return true;
}
function logout(PDO $db):void{
    if(isset($_SESSION['employee_id'],$_SESSION['auth_token']))q($db,'DELETE FROM v2_sessions WHERE employee_id=? AND token_hash=?',[$_SESSION['employee_id'],hash('sha256',$_SESSION['auth_token'])]);
    clear_local_session();
}
function require_admin(array $u):void{if($u['role']!=='admin'){http_response_code(403);exit('Доступ запрещён.');}}
