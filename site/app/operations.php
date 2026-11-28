<?php
declare(strict_types=1);
function ops_ready(PDO $db):bool{return (int)q($db,"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('late_records','late_rules','expired_products','expired_products_log','pet_orders')")->fetchColumn()===5;}
function ops_store_names(PDO $db,array $u,bool $active=true):array{return array_column(finance_stores($db,$u,$active),'name');}
function ops_store(PDO $db,array $u,string $name):void{if(!in_array($name,ops_store_names($db,$u),true))throw new DomainException('Магазин недоступен.');}
function ops_text(string $key,int $max):string{$v=post_string($key);if(preg_match('//u',$v)!==1||preg_match_all('/./us',$v)>$max)throw new DomainException('Некорректное или слишком длинное поле.');return $v;}
function ops_int(string $key,int $min=0):int{$v=post_string($key);if(!preg_match('/\A[0-9]{1,10}\z/',$v)||(int)$v<$min||(int)$v>2147483647)throw new DomainException('Введите корректное количество.');return (int)$v;}
function ops_time(string $v):string{if(!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/',$v))throw new DomainException('Некорректное время.');return strlen($v)===5?$v.':00':$v;}
function ops_seconds(string $v):int{$p=array_map('intval',explode(':',$v));return $p[0]*3600+$p[1]*60+($p[2]??0);}
function ops_lock_store(PDO $db,string $name):void{if(!q($db,'SELECT id FROM stores WHERE name=? AND is_active=1 FOR UPDATE',[$name])->fetchColumn())throw new DomainException('Магазин недоступен.');}
function ops_tx(PDO $db,callable $fn):void{$db->beginTransaction();try{$fn();$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('Запись уже существует или данные конфликтуют.');throw $e;}}
function ops_rule_map(PDO $db):array{$map=[];foreach(q($db,'SELECT * FROM late_rules ORDER BY id')->fetchAll() as $r)$map[$r['store']]=$r;return $map;}
function ops_rule(array $map,string $store):array{return $map[$store]??$map['all']??['late_rule_time'=>'10:00:00','bonus_rule_time'=>'09:45:00'];}
function ops_late_count(array $rows,array $rules):int{$n=0;foreach($rows as $r)if(!$r['is_excused']&&ops_seconds($r['arrival_time'])>ops_seconds(ops_rule($rules,$r['store'])['late_rule_time']))$n++;return $n;}
function ops_bonus(array $rows,array $prev,array $prev2,array $rules):array{
    $count=ops_late_count($prev,$rules);$mult=$count<3?1:(ops_late_count($prev2,$rules)>=3?4:2);$percent=0;$fine=0;$details=[];
    usort($rows,fn($a,$b)=>[$a['work_date'],$a['id']??0]<=>[$b['work_date'],$b['id']??0]);
    foreach($rows as $r){
        $a=ops_seconds($r['arrival_time']);$limit=ops_seconds(ops_rule($rules,$r['store'])['late_rule_time']);
        $change=$r['is_excused']?0:($a<35100?7:($a<36000?0:-20));
        $percent=max(0,min(150,$percent+$change));
        $penalty=$r['is_excused']?0:(int)ceil(max(0,(int)floor(($a-$limit)/60))/10)*100*$mult;
        $fine+=$penalty;$details[]=array_merge($r,['change'=>$change,'running_percent'=>$percent,'fine'=>$penalty]);
    }return ['percent'=>$percent,'fine'=>$fine,'multiplier'=>$mult,'prev_count'=>$count,'details'=>$details];
}
function ops_bonus_for(PDO $db,int $id,string $month):array{
    [$start,$end]=finance_period($month);$date=new DateTimeImmutable($start);$p=$date->modify('-1 month')->format('Y-m-d');$p2=$date->modify('-2 months')->format('Y-m-d');
    $get=fn($a,$b)=>q($db,'SELECT * FROM late_records WHERE employee_id=? AND work_date>=? AND work_date<? ORDER BY work_date,id',[$id,$a,$b])->fetchAll();
    return ops_bonus($get($start,$end),$get($p,$start),$get($p2,$p),ops_rule_map($db));
}
function ops_late_save(PDO $db,array $u):void{
    finance_require_manager($u);$id=(int)post_string('id');$employee=ops_int('employee_id',1);$store=post_string('store');ops_store($db,$u,$store);
    $date=post_string('work_date');if(!finance_date($date)||$date>local_day())throw new DomainException('Некорректная дата.');
    $arrival=ops_time(post_string('arrival_time'));$departure=post_string('departure_time');$departure=$departure===''?null:ops_time($departure);$reason=ops_text('late_reason',2000);$excused=post_string('is_excused')==='1'?1:0;
    ops_tx($db,function()use($db,$u,$id,$employee,$store,$date,$arrival,$departure,$reason,$excused){
        $emp=q($db,'SELECT id,is_active FROM employees WHERE id=? FOR UPDATE',[$employee])->fetch();if(!$emp||(!$emp['is_active']&&!$id))throw new DomainException('Сотрудник недоступен.');
        $old=$id?q($db,'SELECT * FROM late_records WHERE id=? FOR UPDATE',[$id])->fetch():null;if($id&&!$old)throw new DomainException('Запись не найдена.');
        if(q($db,'SELECT id FROM late_records WHERE employee_id=? AND work_date=? AND id<>? LIMIT 1',[$employee,$date,$id])->fetchColumn())throw new DomainException('Запись за этот день уже существует.');
        $args=[$employee,$store,$date,$arrival,$departure,$reason,$excused];
        if($id)q($db,'UPDATE late_records SET employee_id=?,store=?,work_date=?,arrival_time=?,departure_time=?,late_reason=?,is_excused=? WHERE id=?',[...$args,$id]);
        else{q($db,'INSERT INTO late_records(employee_id,store,work_date,arrival_time,departure_time,late_reason,is_excused,created_by) VALUES(?,?,?,?,?,?,?,?)',[...$args,$u['id']]);$id=(int)$db->lastInsertId();}
        audit($db,(int)$u['id'],'late_saved',['id'=>$id,'old'=>$old?:null]);
    });
}
function ops_late_delete(PDO $db,array $u):void{finance_require_manager($u);$id=ops_int('id',1);ops_tx($db,function()use($db,$u,$id){$r=q($db,'SELECT * FROM late_records WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)throw new DomainException('Запись не найдена.');audit($db,(int)$u['id'],'late_deleted',['record'=>$r]);q($db,'DELETE FROM late_records WHERE id=?',[$id]);});}
function ops_rule_save(PDO $db,array $u):void{finance_require_manager($u);$store=post_string('store');if($store!=='all')ops_store($db,$u,$store);$late=ops_time(post_string('late_rule_time'));$bonus=ops_time(post_string('bonus_rule_time'));if($bonus>$late)throw new DomainException('Время премии не может быть позже начала опоздания.');ops_tx($db,function()use($db,$u,$store,$late,$bonus){q($db,'INSERT INTO late_rules(store,late_rule_time,bonus_rule_time) VALUES(?,?,?) ON DUPLICATE KEY UPDATE late_rule_time=VALUES(late_rule_time),bonus_rule_time=VALUES(bonus_rule_time)',[$store,$late,$bonus]);audit($db,(int)$u['id'],'late_rule_saved',['store'=>$store,'late'=>$late,'bonus'=>$bonus]);});}
function ops_rule_delete(PDO $db,array $u):void{finance_require_manager($u);$store=post_string('store');if($store==='all')throw new DomainException('Общее правило нельзя удалить.');ops_tx($db,function()use($db,$u,$store){q($db,'DELETE FROM late_rules WHERE store=?',[$store]);audit($db,(int)$u['id'],'late_rule_deleted',['store'=>$store]);});}
function ops_expiry_log(PDO $db,array $u,int $id,string $action,?array $old,?array $new):void{q($db,'INSERT INTO expired_products_log(product_id,action,old_data,new_data,changed_by) VALUES(?,?,?,?,?)',[$id,$action,$old===null?null:json_encode($old,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$new===null?null:json_encode($new,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$u['id']]);}
function ops_expiry_save(PDO $db,array $u):void{
    $id=(int)post_string('id');$store=post_string('store');ops_store($db,$u,$store);$name=ops_text('product_name',255);$code=ops_text('product_kod',11);$date=post_string('expiry_date');$qty=ops_int('quantity',1);$comment=ops_text('comment',2000);
    if($name===''||!finance_date($date))throw new DomainException('Укажите товар и срок годности.');
    ops_tx($db,function()use($db,$u,$id,$store,$name,$code,$date,$qty,$comment){
        $old=$id?q($db,'SELECT * FROM expired_products WHERE id=? FOR UPDATE',[$id])->fetch():null;
        if($id){if(!$old)throw new DomainException('Товар не найден.');ops_store($db,$u,$old['store']);}
        $d=['store'=>$store,'product_name'=>$name,'product_kod'=>$code?:null,'expiry_date'=>$date,'quantity'=>$qty,'comment'=>$comment];
        if($id)q($db,'UPDATE expired_products SET store=?,product_name=?,product_kod=?,expiry_date=?,quantity=?,comment=? WHERE id=?',[...array_values($d),$id]);
        else{q($db,'INSERT INTO expired_products(store,product_name,product_kod,expiry_date,quantity,comment,created_by,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())',[...array_values($d),$u['id']]);$id=(int)$db->lastInsertId();}
        ops_expiry_log($db,$u,$id,$old?'update':'add',$old?:null,$d);
    });
}
function ops_expiry_delete(PDO $db,array $u):void{$id=ops_int('id',1);ops_tx($db,function()use($db,$u,$id){$r=q($db,'SELECT * FROM expired_products WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)throw new DomainException('Товар не найден.');ops_store($db,$u,$r['store']);ops_expiry_log($db,$u,$id,'delete',$r,null);q($db,'DELETE FROM expired_products WHERE id=?',[$id]);});}
function ops_pet_save(PDO $db,array $u):void{
    $store=post_string('store');ops_store($db,$u,$store);$id=(int)post_string('id');$sizes=[ops_int('size_05'),ops_int('size_1'),ops_int('size_15')];if(array_sum($sizes)===0)throw new DomainException('Укажите хотя бы одну упаковку.');if(max($sizes)>10)throw new DomainException('Максимум 10 упаковок каждого объёма.');
    ops_tx($db,function()use($db,$u,$store,$id,$sizes){
        ops_lock_store($db,$store);
        $old=$id?q($db,'SELECT * FROM pet_orders WHERE id=? FOR UPDATE',[$id])->fetch():q($db,"SELECT * FROM pet_orders WHERE store=? AND status='pending' ORDER BY id DESC LIMIT 1 FOR UPDATE",[$store])->fetch();
        if($id&&!$old)throw new DomainException('Заявка не найдена.');
        if($old&&($old['store']!==$store||$old['status']!=='pending'))throw new DomainException('Заявка уже отправлена или магазин не совпадает.');
        if($old){$id=(int)$old['id'];q($db,'UPDATE pet_orders SET size_05=?,size_1=?,size_15=?,employee_id=?,order_date=UTC_TIMESTAMP() WHERE id=?',[...$sizes,$u['id'],$id]);}
        else{q($db,'INSERT INTO pet_orders(store,size_05,size_1,size_15,employee_id) VALUES(?,?,?,?,?)',[$store,...$sizes,$u['id']]);$id=(int)$db->lastInsertId();}
        audit($db,(int)$u['id'],'pet_saved',['id'=>$id,'old'=>$old?:null,'sizes'=>$sizes]);
    });
}
function ops_pet_action(PDO $db,array $u,string $action):void{
    $id=ops_int('id',1);if($action==='pet_sent')finance_require_manager($u);
    ops_tx($db,function()use($db,$u,$id,$action){
        $r=q($db,'SELECT * FROM pet_orders WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)throw new DomainException('Заявка не найдена.');ops_store($db,$u,$r['store']);if($r['status']!=='pending')throw new DomainException('Отправленную заявку нельзя изменить.');
        if($action==='pet_sent')q($db,"UPDATE pet_orders SET status='sent' WHERE id=?",[$id]);else q($db,'DELETE FROM pet_orders WHERE id=?',[$id]);audit($db,(int)$u['id'],$action,['order'=>$r]);
    });
}
function ops_select_store(array $stores,string $current='',bool $all=false):void{echo '<select name="store"'.($all?'':' required').'>';echo '<option value="">'.($all?'Все магазины':'Выберите магазин').'</option>';foreach($stores as $s)echo '<option value="'.e($s).'" '.($s===$current?'selected':'').'>'.e($s).'</option>';echo '</select>';}
function ops_scope_sql(array $stores,string $column):array{if(!$stores)return ['1=0',[]];return [$column.' IN ('.implode(',',array_fill(0,count($stores),'?')).')',$stores];}

function ops_batch_values(array $input,string $store):array{
    $rows=$input['products']??null;if(!is_array($rows)||count($rows)<1||count($rows)>50)throw new DomainException('Добавьте от 1 до 50 товаров.');
    $out=[];foreach($rows as $i=>$r){
        if(!is_array($r))throw new DomainException('Некорректная строка товара.');
        $d=[];foreach(['product_name'=>255,'product_kod'=>11,'expiry_date'=>10,'quantity'=>10,'comment'=>2000] as $k=>$max){
            $v=$r[$k]??'';if(!is_string($v)||preg_match('//u',$v)!==1||preg_match_all('/./us',$v)>$max)throw new DomainException('Некорректное поле товара.');$d[$k]=trim($v);
        }
        if($d['product_name']===''||!finance_date($d['expiry_date'])||!preg_match('/\A[0-9]{1,10}\z/',$d['quantity'])||(int)$d['quantity']<1||(int)$d['quantity']>2147483647)throw new DomainException('Строка '.(count($out)+1).': заполните название, дату и положительное количество.');
        $out[]=['store'=>$store,'product_name'=>$d['product_name'],'product_kod'=>$d['product_kod']?:null,'expiry_date'=>$d['expiry_date'],'quantity'=>(int)$d['quantity'],'comment'=>$d['comment']];
    }return $out;
}
function ops_expiry_batch(PDO $db,array $u):void{
    $store=post_string('store');ops_store($db,$u,$store);$rows=ops_batch_values($_POST,$store);
    ops_tx($db,function()use($db,$u,$store,$rows){
        ops_lock_store($db,$store);
        foreach($rows as $d){
            q($db,'INSERT INTO expired_products(store,product_name,product_kod,expiry_date,quantity,comment,created_by,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())',[...array_values($d),$u['id']]);
            ops_expiry_log($db,$u,(int)$db->lastInsertId(),'add',null,$d);
        }
    });
}
function ops_expiry_quick(PDO $db,array $u):void{
    $id=ops_int('id',1);$key=post_string('field');
    if(!in_array($key,['quantity','comment'],true))throw new DomainException('Недопустимое поле.');
    $v=$key==='quantity'?ops_int('quantity',1):ops_text('comment',2000);
    ops_tx($db,function()use($db,$u,$id,$key,$v){
        $r=q($db,'SELECT * FROM expired_products WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)throw new DomainException('Товар не найден.');
        ops_store($db,$u,$r['store']);
        if((string)$r[$key]!==post_string('old_value'))throw new DomainException('Данные уже изменены. Повторите операцию.');
        q($db,'UPDATE expired_products SET '.$key.'=? WHERE id=?',[$v,$id]);
        ops_expiry_log($db,$u,$id,'update_'.$key,[$key=>$r[$key]],[$key=>$v]);
    });
}
function ops_expiry_days(string $date):int{return (int)(new DateTimeImmutable(local_day()))->diff(new DateTimeImmutable($date))->format('%r%a');}
