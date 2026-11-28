<?php
if(!finance_ready($db)):?>
<section class="panel"><h2>Требуется установка финансового модуля</h2><p>Администратор должен импортировать SQL для финансовых отчётов в тестовую базу.</p></section>
<?php return;endif;
$manager=finance_manager($user);$stores=finance_stores($db,$user,false);$activeStores=finance_stores($db,$user);
$month=finance_month();$store=(int)($_GET['store']??0);
if($store&&!finance_allowed($stores,$store))$store=0;
$labels=report_fields();
if($page!=='reports')finance_require_manager($user);
?>
<section class="page-heading"><div class="eyebrow">Финансы</div><h1><?=e($nav[$page])?></h1><p class="muted"><?=$page==='reports'?'Отправка, проверка и история ежедневных отчётов.':($page==='analytics'?'Итоги торговых точек за выбранный месяц.':($page==='report_errors'?'Проверка выбранного и предыдущего месяца.':'Проверка поступивших инкассаций.'))?></p></section>
<?php if($page==='reports'):
$draft=$_SESSION['report_draft']??null;unset($_SESSION['report_draft']);
$editId=(int)($_GET['edit']??($draft['id']??0));$edit=$editId?report_read($db,$editId):null;
if($editId&&(!$edit||(!report_can_edit($user,$edit,$activeStores)&&(!$manager&&(int)$edit['employee_id']!==(int)$user['id'])))){http_response_code(403);exit('Отчёт недоступен.');}
$readonly=$edit&&!report_can_edit($user,$edit,$activeStores);
$v=$draft['values']??$edit??[];
$people=$manager?q($db,'SELECT id,last_name,first_name,is_active FROM employees WHERE is_active=1 OR id=? ORDER BY last_name,first_name',[$edit['employee_id']??0])->fetchAll():[];
?>
<section class="panel"><h2><?=$readonly?'Просмотр отчёта':($edit?'Редактировать отчёт':'Новый отчёт')?></h2>
<?php if($draft&&$draft['warnings']):?><div class="notice learn"><strong>Обнаружены расхождения</strong><?php foreach($draft['warnings'] as $w):?><p><?=e($w)?></p><?php endforeach;?><p>Исправьте данные или подтвердите отправку с расхождениями.</p></div><?php endif;?>
<?php if(!$activeStores&&!$readonly):?><p>Нет доступных активных магазинов.</p><?php else:?>
<form method="post" class="form-stack finance-form" data-report-form><?=csrf_field()?><?=hidden('action','report_save')?><?=hidden('id',$editId)?><?=hidden('version',$draft['version']??($edit?report_version($edit):''))?>
<fieldset <?=$readonly?'disabled':''?>><div class="finance-grid">
<label>Дата<input type="date" name="report_date" required max="<?=e(local_day())?>" value="<?=e($v['report_date']??local_day())?>" <?=$manager?'':'readonly'?>></label>
<label>Магазин<select name="store" required><option value="">Выберите</option><?php foreach($readonly?$stores:$activeStores as $s):?><option value="<?=$s['id']?>" <?=isset($v['store'])?(int)$v['store']===(int)$s['id']?'selected':'':$s['name']===$user['store']?'selected':''?>><?=e($s['name'])?></option><?php endforeach;?></select></label>
<?php if($manager):?><label>Сотрудник<select name="employee_id" required><?php foreach($people as $p):?><option value="<?=$p['id']?>" <?=(int)($v['employee_id']??$user['id'])===(int)$p['id']?'selected':''?>><?=e($p['last_name'].' '.$p['first_name'])?></option><?php endforeach;?></select></label><?php endif;?>
</div><div class="finance-grid">
<?php foreach(['cash_start','cash_end','revenue','cashless','purchase','expense','income','encashment'] as $key):?><label><?=e($labels[$key])?>, ₽<input type="number" inputmode="numeric" name="<?=$key?>" min="0" max="2147483647" step="1" required value="<?=e($v[$key]??(in_array($key,['purchase','expense','income','encashment'],true)?'0':''))?>"></label><?php endforeach;?>
</div><div class="cash-summary"><span>Расчётная касса на конец</span><strong data-cash-expected>—</strong><small data-cash-difference></small></div>
<div class="finance-grid"><label>Комментарий к закупке<textarea name="purchase_comment" rows="2" maxlength="4000"><?=e($v['purchase_comment']??'')?></textarea></label><label>Комментарий к расходу<textarea name="expense_comment" rows="2" maxlength="4000"><?=e($v['expense_comment']??'')?></textarea></label></div>
<h2>Баллоны</h2><div class="finance-grid"><?php foreach(['co2_full','co2_empty','nitrogen_full','nitrogen_empty'] as $key):?><label><?=e($labels[$key])?><input name="<?=$key?>" type="number" inputmode="numeric" min="0" max="2147483647" step="1" required value="<?=e($v[$key]??'')?>"></label><?php endforeach;?></div>
</fieldset><?php if(!$readonly):?><div class="actions"><button type="submit" class="primary"><?=$edit?'Сохранить изменения':'Отправить отчёт'?></button><?php if($draft&&$draft['warnings']):?><button name="confirm" value="1" type="submit" class="secondary">Отправить с расхождениями</button><?php endif;?></div><?php endif;?>
<?php if($edit):?><a href="index.php?page=reports" class="secondary">Новый отчёт / Назад</a><?php endif;?></form>
<?php endif;?>
<?php if($edit&&$user['role']==='admin'):?><form method="post" class="actions"><?=csrf_field()?><?=hidden('action','report_delete')?><?=hidden('id',$edit['id'])?><?=hidden('version',report_version($edit))?><label class="delete-confirm"><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление</label><button class="secondary small danger-text">Удалить отчёт</button></form><?php endif;?></section>
<?php if($edit):$history=q($db,'SELECT h.*,e.first_name,e.last_name FROM report_history h JOIN employees e ON e.id=h.changed_by WHERE h.report_id=? ORDER BY h.id DESC',[$edit['id']])->fetchAll();?><section class="panel"><h2>История изменений</h2><?php foreach($history as $h):?><div class="history-entry"><strong><?=e($labels[$h['field_name']]??$h['field_name'])?></strong><p><?=e($h['old_value'])?> → <?=e($h['new_value'])?></p><small><?=e($h['last_name'].' '.$h['first_name'].' · '.$h['changed_at'])?> UTC</small></div><?php endforeach;?><?php if(!$history):?><p class="muted">Изменений пока нет.</p><?php endif;?></section><?php endif;?>
<?php endif;?>
<section class="panel"><form method="get" class="finance-filters"><?=hidden('page',$page)?><label>Месяц<input type="month" name="month" value="<?=e($month)?>"></label><label>Магазин<select name="store"><option value="0">Все</option><?php foreach($stores as $s):?><option value="<?=$s['id']?>" <?=$store===(int)$s['id']?'selected':''?>><?=e($s['name'])?></option><?php endforeach;?></select></label><button class="secondary">Показать</button></form></section>
<?php $rows=finance_rows($db,$user,$month,$store);
if($page==='analytics'):
$tot=['revenue'=>0,'cashless'=>0,'encashment'=>0,'purchase'=>0,'expense'=>0,'income'=>0];$by=[];
foreach($rows as $r){$sid=$r['store'];$by[$sid]??=['name'=>$r['store_name'],'count'=>0,'revenue'=>0,'cashless'=>0,'encashment'=>0,'purchase'=>0,'expense'=>0,'income'=>0];$by[$sid]['count']++;foreach($tot as $key=>$n){$tot[$key]+=(int)$r[$key];$by[$sid][$key]+=(int)$r[$key];}}
?>
<div class="finance-kpis"><?php foreach($tot as $key=>$n):?><section class="panel"><div class="eyebrow"><?=e($labels[$key])?></div><h2><?=e(rub($n))?></h2></section><?php endforeach;?></div>
<section class="panel"><h2>По магазинам</h2><p class="muted">Отчётов: <?=count($rows)?></p><div class="finance-table"><table><thead><tr><th>Магазин</th><th>Дней</th><?php foreach($tot as $key=>$n):?><th><?=e($labels[$key])?></th><?php endforeach;?></tr></thead><tbody><?php foreach($by as $r):?><tr><td><?=e($r['name'])?></td><td><?=$r['count']?></td><?php foreach($tot as $key=>$n):?><td><?=e(rub($r[$key]))?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php if(!$rows):?><p class="muted">Нет отчётов за период.</p><?php endif;?></section>
<?php elseif($page==='report_errors'):$issues=finance_errors($db,$user,$month,$store);?>
<section class="panel"><h2>Отчёты с замечаниями: <?=count($issues)?></h2><p class="muted">Отсутствие данных продаж отмечается отдельно. Пока интеграция отключена, сверка возможна только при заполненной таблице sales_data.</p><?php foreach($issues as $issue):$r=$issue['report'];?><article class="history-entry"><strong><?=e($r['store_name'].' · '.$r['report_date'])?></strong><?php foreach($issue['messages'] as $w):?><p><?=e($w)?></p><?php endforeach;?><a class="secondary small" href="index.php?page=reports&amp;edit=<?=$r['id']?>">Открыть отчёт</a></article><?php endforeach;?><?php if(!$issues):?><p>Нет замечаний среди имеющихся отчётов за проверяемый период.</p><?php endif;?></section>
<?php elseif($page==='incassations'):
$rows=array_values(array_filter($rows,fn($r)=>(int)$r['encashment']>0));$sum=array_sum(array_column($rows,'encashment'));$checked=array_sum(array_map(fn($r)=>$r['is_checked']?(int)$r['encashment']:0,$rows));?>
<div class="finance-kpis"><?php foreach(['Всего'=>$sum,'Проверено'=>$checked,'Не проверено'=>$sum-$checked] as $label=>$amount):?><section class="panel"><div class="eyebrow"><?=e($label)?></div><h2><?=e(rub($amount))?></h2></section><?php endforeach;?></div><section class="panel"><h2>Инкассации · <?=count($rows)?></h2><?php foreach($rows as $r):?><article class="training-row"><div><strong><?=e($r['store_name'].' · '.rub($r['encashment']))?></strong><small><?=e($r['report_date'].' · '.$r['last_name'].' '.$r['first_name'])?></small><small><?=$r['is_checked']?'Проверено':'Не проверено'?></small></div><form method="post"><?=csrf_field()?><?=hidden('action','finance_check')?><?=hidden('id',$r['id'])?><?=hidden('version',report_version($r))?><?=hidden('checked',$r['is_checked']?0:1)?><button class="secondary small"><?=$r['is_checked']?'Снять отметку':'Проверено'?></button></form></article><?php endforeach;?><?php if(!$rows):?><p class="muted">Нет инкассаций за период.</p><?php endif;?></section>
<?php else:?>
<section class="panel"><h2><?=$manager?'Отчёты сети':'Мои отчёты'?> · <?=count($rows)?></h2><div class="finance-table"><table><thead><tr><th>Дата / магазин</th><th>Сотрудник</th><th>Выручка</th><th>Безнал</th><th>Касса конец</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=e($r['store_name'])?></strong><small><?=e($r['report_date'])?></small></td><td><?=e($r['last_name'].' '.$r['first_name'])?></td><td><?=e(rub($r['revenue']))?></td><td><?=e(rub($r['cashless']))?></td><td><?=e(rub($r['cash_end']))?></td><td><a class="secondary small" href="index.php?page=reports&amp;edit=<?=$r['id']?>"><?=report_can_edit($user,$r,$activeStores)?'Изменить':'Открыть'?></a></td></tr><?php endforeach;?></tbody></table></div><?php if(!$rows):?><p class="muted">Нет отчётов за период.</p><?php endif;?></section><?php endif;?>
