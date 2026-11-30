<?php
declare(strict_types=1);
function personnel_blocks():array{return ['quiz'=>'Ежедневное тестирование','news'=>'Новости и события','plan'=>'План продаж','rating'=>'Рейтинг сотрудников'];}
function personnel_block(PDO $db,array $u,string $key):bool{
 if($u['role']!=='employee')return true;
 if(!isset(personnel_blocks()[$key]))return false;
 if(!profile_table($db,'v2_portal_settings'))return true;
 $value=q($db,'SELECT setting_value FROM v2_portal_settings WHERE setting_key=?',['staff_'.$key])->fetchColumn();
 return $value!=='0';
}
function personnel_settings_save(PDO $db,array $u):void{
 require_admin($u);
 if(!profile_table($db,'v2_portal_settings'))throw new DomainException('Установите таблицу настроек из SQL 050_news.sql.');
 $values=[];foreach(personnel_blocks() as $key=>$label)$values[$key]=post_string('staff_'.$key)==='1'?'1':'0';
 ops_tx($db,function()use($db,$u,$values){
 foreach($values as $key=>$value)q($db,'INSERT INTO v2_portal_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',['staff_'.$key,$value]);
 audit($db,(int)$u['id'],'personnel_settings',$values);
 });
}
