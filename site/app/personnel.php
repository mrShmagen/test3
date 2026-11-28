<?php
declare(strict_types=1);
function staff_rank(string $role):int{return ['employee'=>1,'manager'=>2,'deputy'=>3,'admin'=>4][$role]??0;}
function staff_can_manage(array $actor,string $role):bool{return staff_rank($actor['role'])>=2&&staff_rank($role)>0&&staff_rank($actor['role'])>staff_rank($role);}
function require_management(array $actor):void{if(staff_rank($actor['role'])<2){http_response_code(403);exit('Доступ запрещён.');}}
function staff_date(string $value):?string{if($value==='')return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d||$d->format('Y-m-d')!==$value||$value>local_day())throw new DomainException('Укажите корректную дату трудоустройства.');return $value;}
function staff_text(string $key,int $max=100):string{$s=post_string($key);if(preg_match('//u',$s)!==1||preg_match_all('/./us',$s)>$max)throw new DomainException('Слишком длинное или некорректное поле.');return $s;}
function staff_save(PDO $db,array $actor):void{
    require_management($actor);
    $id=(int)post_string('id');$first=staff_text('first_name');$last=staff_text('last_name');$phone=normalize_phone(post_string('phone'));$role=post_string('role');
    $store=staff_text('store');$extra1=staff_text('additional_store')?:null;$extra2=staff_text('additional_store_2')?:null;$date=staff_date(post_string('hire_date'));
    $pass=is_string($_POST['password']??null)?$_POST['password']:'';
    if($first===''||$last===''||$phone===''||$store==='')throw new DomainException('Заполните ФИО, телефон и основной магазин.');
    if(!staff_can_manage($actor,$role))throw new DomainException('Недопустимая роль.');
    if(!$id&&$pass==='')throw new DomainException('Укажите пароль нового сотрудника.');
    if($pass!==''&&(strlen($pass)<8||strlen($pass)>72||str_contains($pass,"\0")))throw new DomainException('Новый пароль: от 8 до 72 байт, без нулевых символов.');
    $assigned=array_values(array_filter([$store,$extra1,$extra2]));
    if(count(array_unique($assigned))!==count($assigned))throw new DomainException('Магазины не должны повторяться.');
    $db->beginTransaction();
    try{
        $old=$id?q($db,'SELECT * FROM employees WHERE id=? FOR UPDATE',[$id])->fetch():null;
        if($id&&(!$old||!staff_can_manage($actor,$old['role'])))throw new DomainException('Недостаточно прав для изменения сотрудника.');
        foreach($assigned as $name){if(!q($db,'SELECT id FROM stores WHERE name=? AND is_active=1 FOR UPDATE',[$name])->fetchColumn())throw new DomainException('Выбран неактивный или неизвестный магазин.');}
        if(q($db,'SELECT id FROM employees WHERE phone=? AND id<>?',[$phone,$id])->fetchColumn())throw new DomainException('Этот телефон уже используется.');
        if($old){
            q($db,'UPDATE employees SET first_name=?,last_name=?,phone=?,store=?,additional_store=?,additional_store_2=?,role=?,hire_date=? WHERE id=?',[$first,$last,$phone,$store,$extra1,$extra2,$role,$date,$id]);
        }else{
            q($db,'INSERT INTO employees(login,first_name,last_name,phone,store,additional_store,additional_store_2,role,hire_date,created_by,is_active) VALUES(?,?,?,?,?,?,?,?,?,?,1)',['staff_'.bin2hex(random_bytes(12)),$first,$last,$phone,$store,$extra1,$extra2,$role,$date,$actor['id']]);
            $id=(int)$db->lastInsertId();
        }
        if($pass!=='')q($db,'INSERT INTO v2_credentials(employee_id,password_hash) VALUES(?,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)',[$id,make_password_hash($pass)]);
        if($pass!==''||($old&&($old['phone']!==$phone||$old['role']!==$role||$old['store']!==$store||$old['additional_store']!==$extra1||$old['additional_store_2']!==$extra2)))q($db,'DELETE FROM v2_sessions WHERE employee_id=?',[$id]);
        if($pass!=='')q($db,'DELETE FROM v2_login_limits WHERE bucket=?',[hash('sha256','phone:'.$phone)]);
        audit($db,(int)$actor['id'],$old?'staff_updated':'staff_created',['target_id'=>$id,'role'=>$role,'store'=>$store,'password_changed'=>$pass!=='']);
        $db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();if($ex instanceof PDOException&&$ex->getCode()==='23000')throw new DomainException('Телефон уже существует или данные конфликтуют.');throw $ex;}
}
function staff_toggle(PDO $db,array $actor,int $id):void{
    require_management($actor);$db->beginTransaction();
    try{
        $row=q($db,'SELECT role,is_active FROM employees WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$row||!staff_can_manage($actor,$row['role']))throw new DomainException('Недостаточно прав.');
        $active=(int)!$row['is_active'];
        q($db,'UPDATE employees SET is_active=? WHERE id=?',[$active,$id]);
        q($db,'DELETE FROM v2_sessions WHERE employee_id=?',[$id]);
        audit($db,(int)$actor['id'],'staff_status',['target_id'=>$id,'active'=>$active]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
function store_save(PDO $db,array $actor):void{
    require_admin($actor);$id=(int)post_string('id');$name=staff_text('name');$address=staff_text('address',1000);
    if($name==='')throw new DomainException('Укажите название магазина.');
    $db->beginTransaction();try{
        if($id){
            $old=q($db,'SELECT name FROM stores WHERE id=? FOR UPDATE',[$id])->fetch();
            if(!$old)throw new DomainException('Магазин не найден.');
            if($old['name']==='Офис'&&$name!=='Офис')throw new DomainException('Системное подразделение Офис нельзя переименовать.');
            if($old['name']!==$name)throw new DomainException('Переименование действующей точки пока запрещено, чтобы сохранить ссылки будущих модулей.');
            q($db,'UPDATE stores SET address=? WHERE id=?',[$address?:null,$id]);
        }else{
            q($db,'INSERT INTO stores(name,address) VALUES(?,?)',[$name,$address?:null]);$id=(int)$db->lastInsertId();
        }
        audit($db,(int)$actor['id'],'store_saved',['store_id'=>$id]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();if($ex instanceof PDOException&&$ex->getCode()==='23000')throw new DomainException('Магазин с таким названием уже существует.');throw $ex;}
}
function store_toggle(PDO $db,array $actor,int $id):void{
    require_admin($actor);$db->beginTransaction();try{
        $s=q($db,'SELECT name,is_active FROM stores WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$s||$s['name']==='Офис')throw new DomainException('Системное подразделение нельзя отключить.');
        if($s['is_active']&&q($db,'SELECT id FROM employees WHERE is_active=1 AND (store=? OR additional_store=? OR additional_store_2=?) LIMIT 1',[$s['name'],$s['name'],$s['name']])->fetchColumn())throw new DomainException('Сначала переназначьте активных сотрудников этой точки.');
        q($db,'UPDATE stores SET is_active=IF(is_active=1,0,1) WHERE id=?',[$id]);audit($db,(int)$actor['id'],'store_toggled',['store_id'=>$id]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
