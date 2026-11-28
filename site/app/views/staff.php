<?php
require_management($user);
$editId=(int)($_GET['edit']??0);
$edit=$editId?q($db,'SELECT id,first_name,last_name,phone,store,additional_store,additional_store_2,role,hire_date,is_active FROM employees WHERE id=?',[$editId])->fetch():null;
if($editId&&(!$edit||!staff_can_manage($user,$edit['role']))){http_response_code(403);exit('Доступ запрещён.');}
$rows=q($db,'SELECT id,first_name,last_name,phone,store,additional_store,additional_store_2,role,hire_date,is_active FROM employees ORDER BY is_active DESC,store,last_name,first_name')->fetchAll();
$stores=q($db,'SELECT name FROM stores WHERE is_active=1 ORDER BY name')->fetchAll();
$active=array_sum(array_column($rows,'is_active'));
?>
<section class="page-heading"><div class="eyebrow">Управление персоналом</div><h1>Сотрудники</h1><p class="muted">Активные: <?=e($active)?> · Всего: <?=count($rows)?></p></section>
<div class="admin-grid staff-grid">
<section class="panel"><h2><?=$edit?'Редактирование':'Новый сотрудник'?></h2>
<form method="post" class="form-stack"><?=csrf_field()?><?=hidden('action','staff_save')?><?=hidden('id',$edit['id']??0)?>
<label>Фамилия<input name="last_name" maxlength="100" required value="<?=e($edit['last_name']??'')?>"></label>
<label>Имя<input name="first_name" maxlength="100" required value="<?=e($edit['first_name']??'')?>"></label>
<label>Телефон<input type="tel" inputmode="tel" name="phone" required maxlength="30" value="<?=e($edit['phone']??'')?>" placeholder="+7 (___) ___-__-__"></label>
<label>Роль<select name="role" required><?php foreach(['employee','manager','deputy','admin'] as $r):if(!staff_can_manage($user,$r))continue;?><option value="<?=e($r)?>" <?=($edit['role']??'employee')===$r?'selected':''?>><?=e(role_title($r))?></option><?php endforeach;?></select></label>
<?php foreach(['store'=>'Основной магазин','additional_store'=>'Дополнительный магазин','additional_store_2'=>'Второй дополнительный магазин'] as $key=>$label):?>
<label><?=e($label)?><select name="<?=e($key)?>" <?=$key==='store'?'required':''?>><option value=""><?=$key==='store'?'Выберите магазин':'Не назначен'?></option><?php foreach($stores as $s):?><option value="<?=e($s['name'])?>" <?=($edit[$key]??'')===$s['name']?'selected':''?>><?=e($s['name'])?></option><?php endforeach;?></select></label>
<?php endforeach;?>
<label>Дата трудоустройства<input type="date" name="hire_date" max="<?=e(local_day())?>" value="<?=e($edit['hire_date']??'')?>"></label>
<label><?=$edit?'Новый пароль (оставить пустым, чтобы не менять)':'Пароль'?> <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" <?=$edit?'':'required'?>></label>
<button class="primary">Сохранить</button><?php if($edit):?><a href="index.php?page=staff" class="secondary">Отмена</a><?php endif;?>
</form><?php if($edit&&profile_table($db,'v2_staff_photos')):?><div class="photo-editor"><?=profile_avatar($edit,$photos)?><form method="post" enctype="multipart/form-data" class="form-stack"><?=csrf_field()?><?=hidden('action','photo_save')?><?=hidden('id',$edit['id'])?><label>Фото сотрудника<input type="file" name="photo" accept="image/jpeg,image/png" required></label><button class="secondary">Загрузить фото</button></form><?php if(isset($photos[$edit['id']])):?><form method="post" class="actions"><?=csrf_field()?><?=hidden('action','photo_remove')?><?=hidden('id',$edit['id'])?><button class="secondary small" data-confirm="Удалить фото?">Удалить фото</button></form><?php endif;?></div><?php endif;?></section>
<section class="panel"><h2>Список сотрудников</h2><label class="staff-filter">Поиск<input type="search" data-staff-search placeholder="Имя, телефон, магазин"></label>
<div class="staff-list"><?php foreach($rows as $r):?><article class="staff-row" data-staff-row><?=profile_avatar($r,$photos)?><div class="staff-info"><strong><?=e($r['last_name'].' '.$r['first_name'])?></strong><small><?=e(role_title($r['role']))?> · <?=e($r['store'])?></small><small><?=e($r['phone'])?></small><?php if($r['additional_store']||$r['additional_store_2']):?><small>Доп.: <?=e(implode(', ',array_filter([$r['additional_store'],$r['additional_store_2']])))?></small><?php endif;?><a class="secondary small" href="index.php?page=staff_stats&amp;employee_id=<?=$r['id']?>">Статистика</a> <span class="status <?=$r['is_active']?'done':''?>"><?=$r['is_active']?'Активен':'Заблокирован'?></span><?php if(staff_can_manage($user,$r['role'])):?><div class="actions"><a class="secondary small" href="index.php?page=staff&amp;edit=<?=$r['id']?>">Изменить</a><form method="post"><?=csrf_field()?><?=hidden('action','staff_toggle')?><?=hidden('id',$r['id'])?><button class="secondary small"><?=$r['is_active']?'Заблокировать':'Активировать'?></button></form></div><?php endif;?></div></article><?php endforeach;?></div></section></div>
