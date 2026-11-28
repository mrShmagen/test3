<?php
if(!finance_ready($db))return;
$dm=finance_month();
if(finance_manager($user)&&$page==='home'):
 $drows=finance_rows($db,$user,$dm);$total=array_sum(array_column($drows,'revenue'));$noncash=array_sum(array_column($drows,'cashless'));$inc=array_sum(array_column($drows,'encashment'));
?>
<section class="panel"><div class="eyebrow">Дашборд руководителя</div><h2>Показатели сети</h2><form method="get" class="finance-filters"><?=hidden('page','home')?><label>Месяц<input type="month" name="month" value="<?=e($dm)?>"></label><button class="secondary">Показать</button></form></section>
<div class="finance-kpis"><?php foreach(['Выручка'=>rub($total),'Безналичные'=>rub($noncash),'Инкассации'=>rub($inc),'Отчётов'=>count($drows)] as $label=>$value):?><section class="panel"><div class="eyebrow"><?=e($label)?></div><h2><?=e($value)?></h2></section><?php endforeach;?></div>
<section class="panel"><h2>Последняя выручка магазинов</h2><div class="module-grid"><?php foreach(dashboard_store_latest($db) as $s):$value=$s['today_revenue']??$s['yesterday_revenue'];?><a class="module" href="index.php?page=reports&amp;store=<?=$s['id']?>"><small><?=e($s['name'])?></small><h2><?=e($value===null?'Нет отчёта':rub($value))?></h2><small><?=$s['today_revenue']!==null?'Сегодня':($s['yesterday_revenue']!==null?'Вчера':'Нет данных за два дня')?></small></a><?php endforeach;?></div></section>
<?php else:
$id=$page==='staff_stats'?(int)($_GET['employee_id']??0):(int)$user['id'];
if($page==='staff_stats')finance_require_manager($user);
$p=q($db,'SELECT id,first_name,last_name,store,role FROM employees WHERE id=?',[$id])->fetch();if(!$p){echo '<section class="panel">Сотрудник не найден.</section>';return;}
$d=dashboard_stats($db,$id,$dm);$bonus=ops_ready($db)?ops_bonus_for($db,$id,$dm):null;
?>
<section class="panel"><div class="eyebrow">Личная статистика</div><h2><?=e($p['first_name'].' '.$p['last_name'])?></h2><form method="get" class="finance-filters"><?=hidden('page',$page)?><?php if($page==='staff_stats'):?><?=hidden('employee_id',$id)?><?php endif;?><label>Месяц<input type="month" name="month" value="<?=e($dm)?>"></label><button class="secondary">Показать</button></form></section>
<div class="finance-kpis"><?php foreach(['Выручка'=>rub($d['revenue']),'Прошлый месяц'=>rub($d['previous']),'Динамика'=>$d['change']===null?'Нет базы':(($d['change']>0?'+':'').$d['change'].'%'),'Отчётов'=>$d['reports'],'Дней с отчётом'=>$d['days'],'Место в рейтинге'=>$d['rank']===null?'—':$d['rank'].' из '.$d['total']] as $label=>$value):?><section class="panel"><div class="eyebrow"><?=e($label)?></div><h2><?=e($value)?></h2></section><?php endforeach;?></div>
<section class="panel"><h2>План продаж</h2><p><?=e(rub($d['revenue']).' из '.rub($d['target']))?></p><?php if($d['target']>0):?><progress max="100" value="<?=min(100,max(0,$d['revenue']/$d['target']*100))?>"></progress><strong><?=e(round($d['revenue']/$d['target']*100,1))?>%</strong><?php endif;?><p class="muted">Максимальная выручка продавца: <?=e(rub($d['top']))?>. <?=$d['rating']===null?'Оценка не задана.':'Оценка: '.e($d['rating'])?></p><?php if($d['planned']!==null&&$d['planned']>0):?><p>План рабочих дней: <?=e($d['planned'])?> · выполнено <?=e(round($d['days']/$d['planned']*100,1))?>%</p><?php endif;?></section>
<?php if($bonus):?><section class="panel feature"><div><h2>Пунктуальность и премия</h2><p>Премия: <?=e($bonus['percent'])?>% · расчёт штрафов: <?=e(rub($bonus['fine']))?></p><p class="muted">Опозданий с 10:00: <?=count(array_filter($bonus['details'],fn($r)=>!$r['is_excused']&&ops_seconds($r['arrival_time'])>=36000))?></p></div><a class="primary" href="index.php?page=bonus&amp;employee_id=<?=$id?>&amp;month=<?=e($dm)?>">Подробнее</a></section><?php endif;?>
<?php endif;?>
