<?php
declare(strict_types=1);
function finance_can_incassation(array $u):bool{return $u['role']==='admin';}
function finance_can_delete(array $u):bool{return in_array($u['role'],['admin','manager','deputy'],true);}
function finance_manager(array $u):bool{return in_array($u['role'],['manager','deputy','admin'],true);}
function finance_require_manager(array $u):void{if(!finance_manager($u)){http_response_code(403);exit('Доступ запрещён.');}}
function finance_ready(PDO $db):bool{
    return (int)q($db,"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('reportsnew','report_history','sales_data','incassation_checks')")->fetchColumn()===4;
}
function finance_stores(PDO $db,array $u,bool $active=true):array{
    $sql="SELECT id,name FROM stores WHERE name<>'Офис' AND id<>7777";$args=[];
    if($active)$sql.=' AND is_active=1';
    if(!finance_manager($u)){$sql.=' AND name IN (?,?,?)';$args=[$u['store'],$u['additional_store']??null,$u['additional_store_2']??null];}
    return q($db,$sql.' ORDER BY name',$args)->fetchAll();
}
function finance_allowed(array $stores,int $id):bool{return in_array($id,array_map('intval',array_column($stores,'id')),true);}
function report_numbers():array{return ['cash_start'=>'Касса на начало','cash_end'=>'Касса на конец','purchase'=>'Закупка','expense'=>'Расход','income'=>'Приход','encashment'=>'Инкассация','revenue'=>'Выручка','cashless'=>'Безналичные','co2_full'=>'CO₂ — полные','co2_empty'=>'CO₂ — пустые','nitrogen_full'=>'Азот — полные','nitrogen_empty'=>'Азот — пустые'];}
function report_fields():array{return array_merge(['store'=>'Магазин','report_date'=>'Дата','employee_id'=>'Сотрудник'],report_numbers(),['purchase_comment'=>'Комментарий к закупке','expense_comment'=>'Комментарий к расходу']);}
function report_expected(array $r):int{return (int)$r['cash_start']-(int)$r['purchase']-(int)$r['expense']+(int)$r['income']-(int)$r['encashment']+(int)$r['revenue']-(int)$r['cashless'];}
function report_warnings(array $r):array{
    $w=[];$expected=report_expected($r);
    if((int)$r['cash_end']!==$expected)$w[]='Касса на конец: указано '.$r['cash_end'].' ₽, по расчёту '.$expected.' ₽. Разница '.((int)$r['cash_end']-$expected).' ₽.';
    if((int)$r['co2_full']+(int)$r['co2_empty']!==4)$w[]='Общее количество баллонов CO₂ должно быть 4.';
    if((int)$r['nitrogen_full']+(int)$r['nitrogen_empty']!==2)$w[]='Общее количество баллонов азота должно быть 2.';
    return $w;
}
function finance_date(string $s):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d&&$d->format('Y-m-d')===$s;}
function finance_amount(string $key):int{
    $v=post_string($key);
    if($v===''&&in_array($key,['purchase','expense','income','encashment'],true))return 0;
    if(!preg_match('/\A[0-9]{1,10}\z/',$v)||(int)$v>2147483647)throw new DomainException('Укажите целое неотрицательное число: '.(report_numbers()[$key]??$key).'.');
    return (int)$v;
}
function report_can_edit(array $u,array $r,array $stores):bool{
    return finance_allowed($stores,(int)$r['store'])&&(finance_manager($u)||((int)$r['employee_id']===(int)$u['id']&&$r['report_date']===local_day()));
}
function report_read(PDO $db,int $id):?array{return q($db,'SELECT r.*,s.name AS store_name,COALESCE(e.first_name,\'\') AS first_name,COALESCE(e.last_name,CONCAT(\'Сотрудник №\',r.employee_id)) AS last_name FROM reportsnew r JOIN stores s ON s.id=r.store LEFT JOIN employees e ON e.id=r.employee_id WHERE r.id=?',[$id])->fetch()?:null;}
function report_save(PDO $db,array $u):?array{
    $id=(int)post_string('id');$manager=finance_manager($u);$stores=finance_stores($db,$u);
    $d=['store'=>(int)post_string('store'),'report_date'=>post_string('report_date'),'employee_id'=>$manager?(int)post_string('employee_id'):(int)$u['id']];
    if(!finance_allowed($stores,$d['store']))throw new DomainException('Нет доступа к этому магазину.');
    if(!finance_date($d['report_date'])||$d['report_date']>local_day()||(!$manager&&$d['report_date']!==local_day()))throw new DomainException('Продавцу доступен отчёт за сегодня; будущие даты запрещены.');
    foreach(report_numbers() as $key=>$label){
        if($key==='encashment'&&!finance_can_incassation($u))continue;
        $d[$key]=finance_amount($key);
    }
    if(!finance_can_incassation($u)){
        $existing=$id?report_read($db,$id):null;
        if($id&&(!$existing||!report_can_edit($u,$existing,$stores)))throw new DomainException('Недостаточно прав для изменения отчёта.');
        $d['encashment']=(int)($existing['encashment']??0);
    }
    foreach(['purchase_comment','expense_comment'] as $key){$v=post_string($key);if(strlen($v)>16000||preg_match('//u',$v)!==1)throw new DomainException('Комментарий слишком длинный.');$d[$key]=$v;}
    $version=post_string('version');
    $hash=hash('sha256',json_encode([$id,$version,$d],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $warnings=report_warnings($d);if(!finance_can_incassation($u))$warnings=array_values(array_filter($warnings,fn($w)=>!str_starts_with($w,'Касса на конец:')));
    $confirmed=is_string($_SESSION['report_confirm']??null)&&hash_equals($_SESSION['report_confirm'],$hash)&&post_string('confirm')==='1';
    if($warnings&&!$confirmed){$_SESSION['report_confirm']=$hash;return ['id'=>$id,'version'=>$version,'values'=>$d,'warnings'=>$warnings];}
    unset($_SESSION['report_confirm']);
    $db->beginTransaction();
    try{
        $store=q($db,'SELECT id,name,is_active FROM stores WHERE id=? FOR UPDATE',[$d['store']])->fetch();
        if(!$store||!$store['is_active']||$store['name']==='Офис')throw new DomainException('Магазин недоступен.');
        $old=$id?q($db,'SELECT * FROM reportsnew WHERE id=? FOR UPDATE',[$id])->fetch():null;
        if($id&&(!$old||!report_can_edit($u,$old,$stores)))throw new DomainException('Недостаточно прав для изменения отчёта.');
        if($old&&$version!==report_version($old))throw new DomainException('Отчёт был изменён. Откройте его заново.');
        if($old&&!finance_can_incassation($u))$d['encashment']=(int)$old['encashment'];
        if($old&&!$manager&&((int)$old['store']!==$d['store']||$old['report_date']!==$d['report_date']))throw new DomainException('Нельзя изменить магазин или дату отправленного отчёта.');
        $emp=q($db,'SELECT id,store,additional_store,additional_store_2,role,is_active FROM employees WHERE id=? FOR UPDATE',[$d['employee_id']])->fetch();
        if(!$emp||(!$emp['is_active']&&(!$old||(int)$old['employee_id']!==$d['employee_id'])))throw new DomainException('Сотрудник недоступен.');
        if(!$manager&&!in_array($store['name'],[$emp['store'],$emp['additional_store'],$emp['additional_store_2']],true))throw new DomainException('Магазин не назначен сотруднику.');
        if($manager&&(!$old||(int)$old['employee_id']!==$d['employee_id'])&&$emp['role']==='employee'&&!in_array($store['name'],[$emp['store'],$emp['additional_store'],$emp['additional_store_2']],true))throw new DomainException('Выбранному продавцу не назначен этот магазин.');
        if(q($db,'SELECT id FROM reportsnew WHERE store=? AND report_date=? AND id<>? LIMIT 1',[$d['store'],$d['report_date'],$id])->fetchColumn())throw new DomainException('Отчёт этого магазина за выбранный день уже существует.');
        $fields=array_keys($d);
        if($old){
            q($db,'UPDATE reportsnew SET '.implode('=?,',$fields).'=? WHERE id=?',[...array_values($d),$id]);
            foreach($d as $key=>$value)if((string)($old[$key]??'')!==(string)$value)q($db,'INSERT INTO report_history(report_id,changed_by,field_name,old_value,new_value) VALUES(?,?,?,?,?)',[$id,$u['id'],$key,$old[$key],(string)$value]);
            if((int)$old['encashment']!==$d['encashment']||(int)$old['store']!==$d['store']||$old['report_date']!==$d['report_date'])q($db,'DELETE FROM incassation_checks WHERE report_id=?',[$id]);
        }else{
            q($db,'INSERT INTO reportsnew('.implode(',',$fields).') VALUES('.implode(',',array_fill(0,count($fields),'?')).')',array_values($d));$id=(int)$db->lastInsertId();
        }
        audit($db,(int)$u['id'],$old?'report_updated':'report_created',['report_id'=>$id,'warnings'=>$warnings]);
        $db->commit();return null;
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();if($ex instanceof PDOException&&$ex->getCode()==='23000')throw new DomainException('Конфликт данных. Возможно, отчёт уже создан.');throw $ex;}
}
function report_version(array $r):string{$v=[];foreach(report_fields() as $key=>$label)$v[$key]=(string)($r[$key]??'');return hash('sha256',json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
function report_delete(PDO $db,array $u):void{
    if(!finance_can_delete($u)){http_response_code(403);exit('Доступ запрещён.');}
    if(post_string('confirm_delete')!=='1')throw new DomainException('Подтвердите удаление.');
    $id=(int)post_string('id');$db->beginTransaction();
    try{$r=q($db,'SELECT * FROM reportsnew WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$r||report_version($r)!==post_string('version'))throw new DomainException('Отчёт изменился или уже удалён.');
        audit($db,(int)$u['id'],'report_deleted',['report'=>$r]);
        q($db,'DELETE FROM incassation_checks WHERE report_id=?',[$id]);q($db,'DELETE FROM report_history WHERE report_id=?',[$id]);q($db,'DELETE FROM reportsnew WHERE id=?',[$id]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
function finance_month():string{$m=is_string($_GET['month']??null)?$_GET['month']:date('Y-m');return preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/',$m)&&finance_date($m.'-01')?$m:date('Y-m');}
function finance_period(string $m):array{$start=$m.'-01';return [$start,(new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d')];}
function finance_rows(PDO $db,array $u,string $month,int $store=0):array{
    [$start,$end]=finance_period($month);
    $sql='SELECT r.*,s.name AS store_name,COALESCE(e.first_name,\'\') AS first_name,COALESCE(e.last_name,CONCAT(\'Сотрудник №\',r.employee_id)) AS last_name,COALESCE(i.is_checked,0) AS is_checked,i.checked_at FROM reportsnew r JOIN stores s ON s.id=r.store LEFT JOIN employees e ON e.id=r.employee_id LEFT JOIN incassation_checks i ON i.report_id=r.id WHERE r.report_date>=? AND r.report_date<?';$args=[$start,$end];
    if(!finance_manager($u)){$sql.=' AND r.employee_id=?';$args[]=$u['id'];}
    if($store){if(!finance_allowed(finance_stores($db,$u,false),$store))return [];$sql.=' AND r.store=?';$args[]=$store;}
    return q($db,$sql.' ORDER BY r.report_date DESC,r.store,r.id DESC',$args)->fetchAll();
}
function finance_errors(PDO $db,array $u,string $month,int $store=0):array{
    finance_require_manager($u);[$start,$end]=finance_period($month);
    $prev=(new DateTimeImmutable($start))->modify('-1 month')->format('Y-m');
    $rows=array_merge(finance_rows($db,$u,$prev,$store),finance_rows($db,$u,$month,$store));
    usort($rows,fn($a,$b)=>[$a['store'],$a['report_date'],$a['id']]<=>[$b['store'],$b['report_date'],$b['id']]);
    $sales=q($db,'SELECT store_id,sale_date,total_amount,card_amount FROM sales_data WHERE sale_date>=? AND sale_date<?',[$prev.'-01',$end])->fetchAll();$map=[];
    foreach($sales as $s)$map[$s['store_id'].'|'.$s['sale_date']]=$s;
    $last=[];$out=[];
    foreach($rows as $r){
        $messages=report_warnings($r);if(!finance_can_incassation($u))$messages=array_map(fn($w)=>str_starts_with($w,'Касса на конец:')?'Касса на конец: обнаружено расхождение.':$w,$messages);$sid=$r['store'];$date=$r['report_date'];$p=$last[$sid]??null;
        if($p){$gap=(int)(new DateTimeImmutable($p['report_date']))->diff(new DateTimeImmutable($date))->format('%r%a');if($gap===1&&(int)$p['cash_end']!==(int)$r['cash_start'])$messages[]='Касса на начало не совпадает с концом предыдущего дня ('.$p['cash_end'].' ₽).';if($gap>1)$messages[]='Пропущено дней между отчётами: '.($gap-1).'.';if($gap===0)$messages[]='Дублирующий отчёт за день.';}
        $s=$map[$sid.'|'.$date]??null;
        if(!$s)$messages[]='Нет данных продаж для сверки.';
        else{if(abs((int)$r['revenue']-(int)$s['total_amount'])>1)$messages[]='Расхождение выручки с данными продаж: '.((int)$r['revenue']-(int)$s['total_amount']).' ₽.';if(abs((int)$r['cashless']-(int)$s['card_amount'])>1)$messages[]='Расхождение безналичных: '.((int)$r['cashless']-(int)$s['card_amount']).' ₽.';}
        if($messages)$out[]=['report'=>$r,'messages'=>$messages];$last[$sid]=$r;
    }return $out;
}
function finance_check(PDO $db,array $u):void{
    require_admin($u);$id=(int)post_string('id');$checked=post_string('checked');if(!in_array($checked,['0','1'],true))throw new DomainException('Некорректная отметка.');
    $db->beginTransaction();try{
        $r=q($db,'SELECT * FROM reportsnew WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$r||(int)$r['encashment']<=0)throw new DomainException('Инкассация отсутствует.');
        if(report_version($r)!==post_string('version'))throw new DomainException('Отчёт изменился. Обновите список.');
        if($checked==='1')q($db,'INSERT INTO incassation_checks(report_id,is_checked,checked_by,checked_at) VALUES(?,1,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE is_checked=1,checked_by=VALUES(checked_by),checked_at=UTC_TIMESTAMP()',[$id,$u['id']]);
        else q($db,'DELETE FROM incassation_checks WHERE report_id=?',[$id]);
        audit($db,(int)$u['id'],'incassation_checked',['report_id'=>$id,'checked'=>(int)$checked]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
function rub(mixed $v):string{return number_format((int)$v,0,',',' ').' ₽';}

function finance_error_type(string $s):string{
 if(str_starts_with($s,'Касса на конец:'))return 'cash';
 if(str_starts_with($s,'Общее количество баллонов'))return 'cylinders';
 if(str_starts_with($s,'Касса на начало'))return 'continuity';
 if(str_starts_with($s,'Пропущено'))return 'missing';
 if(str_starts_with($s,'Дублирующий'))return 'duplicate';
 if(str_starts_with($s,'Нет данных продаж'))return 'no_sales';
 if(str_starts_with($s,'Расхождение выручки'))return 'revenue';
 if(str_starts_with($s,'Расхождение безналичных'))return 'cashless';
 return 'other';
}
