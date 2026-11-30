<?php require_admin($user);?>
<section class="page-heading"><h1>Настройки персонала</h1><p class="muted">Управление доступностью блоков для продавцов. Данные и настройки руководства сохраняются.</p></section>
<section class="panel"><h2>Блоки личного кабинета</h2><?php if(!profile_table($db,'v2_portal_settings')):?><p>Импортируйте SQL 050_news.sql.</p><?php else:?><form method="post" class="form-stack"><?=csrf_field()?><?=hidden('action','personnel_settings')?>
<?php foreach(personnel_blocks() as $key=>$label):$enabled=personnel_block($db,['role'=>'employee'],$key);?><label class="check-line"><input type="checkbox" name="staff_<?=e($key)?>" value="1" <?=$enabled?'checked':''?>> <?=e($label)?></label><?php endforeach;?>
<div class="actions"><button class="primary">Сохранить настройки</button></div></form><?php endif;?></section>
