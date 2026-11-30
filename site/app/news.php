<?php
declare(strict_types=1);
function news_ready(PDO $db):bool{return profile_table($db,'v2_news')&&profile_table($db,'v2_portal_settings');}
function news_enabled(PDO $db):bool{return news_ready($db)&&(string)q($db,"SELECT setting_value FROM v2_portal_settings WHERE setting_key='news_enabled'")->fetchColumn()==='1';}
function news_save(PDO $db,array $u,string $action):void{
 finance_require_manager($u);if(!news_ready($db))throw new DomainException('Установите SQL новостей.');
 ops_tx($db,function()use($db,$u,$action){
 if($action==='news_settings'){require_admin($u);q($db,"INSERT INTO v2_portal_settings(setting_key,setting_value) VALUES('news_enabled',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[post_string('enabled')==='1'?'1':'0']);audit($db,(int)$u['id'],'news_settings');return;}
 $id=(int)post_string('id');
 $old=$id?q($db,'SELECT * FROM v2_news WHERE id=? FOR UPDATE',[$id])->fetch():null;
 if($id&&!$old)throw new DomainException('Публикация не найдена.');
 if($action==='news_toggle'||$action==='news_delete'){
 if(!$old)throw new DomainException('Публикация не найдена.');
 if($action==='news_delete')q($db,'DELETE FROM v2_news WHERE id=?',[$id]);else q($db,'UPDATE v2_news SET active=IF(active=1,0,1) WHERE id=?',[$id]);
 }else{
 $title=ops_text('title',180);$body=ops_text('body',4000);$kind=post_string('kind');$tone=post_string('tone');$audience=post_string('audience');$from=post_string('starts_on');$until=post_string('ends_on');$event=post_string('event_on');
 if($title===''||$body===''||!in_array($kind,['news','event'],true)||!in_array($tone,['orange','blue','purple','green','red'],true)||!in_array($audience,['all','employee','management'],true))throw new DomainException('Заполните заголовок, текст и настройки.');
 foreach([$from,$until,$event] as $date)if($date!==''&&!finance_date($date))throw new DomainException('Некорректная дата.');
 if($from!==''&&$until!==''&&$until<$from)throw new DomainException('Дата окончания раньше начала.');
 $args=[$title,$body,$kind,$tone,$audience,$from?:null,$until?:null,$event?:null,post_string('pinned')==='1'?1:0,post_string('active')==='1'?1:0];
 if($old)q($db,'UPDATE v2_news SET title=?,body=?,kind=?,tone=?,audience=?,starts_on=?,ends_on=?,event_on=?,pinned=?,active=? WHERE id=?',[...$args,$id]);
 else{q($db,'INSERT INTO v2_news(title,body,kind,tone,audience,starts_on,ends_on,event_on,pinned,active,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[...$args,$u['id']]);$id=(int)$db->lastInsertId();}
 }audit($db,(int)$u['id'],$action,['id'=>$id]);
 });
}
function news_visible(PDO $db,array $u):array{
 if(!news_enabled($db)||!personnel_block($db,$u,'news'))return [];
 return q($db,"SELECT * FROM v2_news WHERE active=1 AND audience IN ('all',?) AND (starts_on IS NULL OR starts_on<=?) AND (ends_on IS NULL OR ends_on>=?) ORDER BY pinned DESC,created_at DESC,id DESC LIMIT 50",[$u['role']==='employee'?'employee':'management',local_day(),local_day()])->fetchAll();
}
