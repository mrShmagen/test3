<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/personnel.php';
require_once __DIR__.'/app/finance.php';
require_once __DIR__.'/app/operations.php';
require_once __DIR__.'/app/dashboard.php';
require_once __DIR__.'/app/profile.php';
require_once __DIR__.'/app/ui.php';
require_once __DIR__.'/app/news.php';
require_once __DIR__.'/app/settings.php';
$page=is_string($_GET['page']??null)?$_GET['page']:'home';
$user=current_user($db);
if(session_status()!==PHP_SESSION_ACTIVE){header('Location: index.php?expired=1',true,303);exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();$action=post_string('action');
    if($action==='login'){
        if($user)redirect();
        $password=is_string($_POST['password']??null)?$_POST['password']:'';
        if(login($db,post_string('phone'),$password))redirect();
        flash('Не удалось войти. Проверьте данные или повторите попытку позже.','error');redirect('login');
    }
    if(!$user){header('Location: index.php?expired=1',true,303);exit;}
    if($action==='logout'){logout($db);redirect('login');}
    try{
        if($action==='personnel_settings'){personnel_settings_save($db,$user);flash('Настройки сохранены.');redirect('settings');}
        if(in_array($action,['news_save','news_toggle','news_delete','news_settings'],true)){news_save($db,$user,$action);flash('Настройки сохранены.');redirect('news');}
        if(in_array($action,['photo_save','photo_remove'],true)){profile_photo_save($db,$user,$action==='photo_remove');flash('Фото обновлено.');redirect((int)post_string('id')===(int)$user['id']?'home':'staff');}
        if($action==='plan_save'){profile_plan_save($db,$user);flash('План сохранён.');header('Location: index.php?page=staff_stats&employee_id='.(int)post_string('id').'&month='.rawurlencode(post_string('month')),true,303);exit;}
        $ops=['late_save'=>'lateness','late_delete'=>'lateness','late_rule_save'=>'lateness','late_rule_delete'=>'lateness','expiry_save'=>'expiry','expiry_delete'=>'expiry','expiry_batch'=>'expiry','expiry_quick'=>'expiry','pet_save'=>'pet','pet_delete'=>'pet','pet_sent'=>'pet'];
        if(isset($ops[$action])){
            if(!ops_ready($db))throw new DomainException('Установите SQL рабочего модуля.');
            match($action){
                'late_save'=>ops_late_save($db,$user),'late_delete'=>ops_late_delete($db,$user),
                'late_rule_save'=>ops_rule_save($db,$user),'late_rule_delete'=>ops_rule_delete($db,$user),
                'expiry_save'=>ops_expiry_save($db,$user),'expiry_delete'=>ops_expiry_delete($db,$user),'expiry_batch'=>ops_expiry_batch($db,$user),'expiry_quick'=>ops_expiry_quick($db,$user),
                'pet_save'=>ops_pet_save($db,$user),default=>ops_pet_action($db,$user,$action)
            };
            flash('Изменения сохранены.');redirect($ops[$action]);
        }
        if(in_array($action,['report_save','report_delete','finance_check'],true)){
            if(!finance_ready($db))throw new DomainException('Сначала установите SQL финансового модуля.');
            if($action==='report_save'){
                $draft=report_save($db,$user);
                if($draft){$_SESSION['report_draft']=$draft;redirect('reports');}
                flash('Отчёт сохранён.');redirect('reports');
            }
            if($action==='report_delete'){report_delete($db,$user);flash('Отчёт удалён.');redirect('reports');}
            finance_check($db,$user);flash('Отметка сохранена.');redirect('incassations');
        }
        if($action==='staff_save'){staff_save($db,$user);flash('Сотрудник сохранён.');redirect('staff');}
        if($action==='staff_toggle'){staff_toggle($db,$user,(int)post_string('id'));flash('Статус сотрудника изменён.');redirect('staff');}
        if(in_array($action,['answer','next'],true)){
            if($user['role']!=='employee'||!personnel_block($db,$user,'quiz')){http_response_code(403);exit('Доступ запрещён.');}
            $item=filter_var($_POST['item_id']??null,FILTER_VALIDATE_INT);$choice=filter_var($_POST['choice']??null,FILTER_VALIDATE_INT);
            quiz_action($db,(int)$user['id'],(int)$item,$action,$choice===false?null:$choice);redirect('quiz');
        }
        if($action==='save_question'||$action==='toggle_question'){
            finance_require_manager($user);$id=(int)post_string('id');
            if($action==='save_question'){save_question($db,(int)$user['id'],$_POST,$id);flash('Вопрос сохранён.');}
            else{
                $db->beginTransaction();
                try{q($db,'UPDATE v2_questions SET active=IF(active=1,0,1) WHERE id=?',[$id]);audit($db,(int)$user['id'],'question_toggled',['id'=>$id]);$db->commit();}
                catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
                flash('Статус изменён.');
            }
            redirect('questions');
        }
        http_response_code(400);exit('Неизвестная операция.');
    }catch(DomainException $ex){flash($ex->getMessage(),'error');if($action==='personnel_settings')redirect('settings');if(str_starts_with($action,'news_'))redirect('news');if(in_array($action,['photo_save','photo_remove','plan_save'],true))redirect(finance_manager($user)?'staff':'home');if(isset($ops[$action]))redirect($ops[$action]);if(str_starts_with($action,'report_'))redirect('reports');if($action==='finance_check')redirect('incassations');redirect(str_starts_with($action,'staff_')?'staff':(str_starts_with($action,'store_')?'stores':(in_array($action,['answer','next'],true)?'quiz':'questions')));}
}
if($user&&$page==='export_reports')dashboard_export($db,$user);
if(!$user)$page='login';elseif($page==='login')redirect();
if($user&&in_array($page,['settings','incassations'],true))require_admin($user);
if($user&&in_array($page,['questions','training'],true))finance_require_manager($user);
if($user&&in_array($page,['staff','staff_stats'],true))require_management($user);
if($user&&$page==='quiz'&&($user['role']!=='employee'||!personnel_block($db,$user,'quiz'))){http_response_code(403);exit('Доступ запрещён.');}
if(!in_array($page,['home','login','quiz','questions','training','staff','reports','analytics','report_errors','incassations','lateness','bonus','expiry','pet','staff_stats','news','settings'],true))$page='home';
if($user&&in_array($page,['analytics','report_errors','incassations','lateness','news'],true))finance_require_manager($user);
$flash=take_flash();$photos=$user?profile_photo_ids($db):[];
$nav=['home'=>'Дашборд'];if($user){$nav['reports']='Ежедневный отчёт';$nav['bonus']='Премия';$nav['expiry']='Сроки годности';$nav['pet']='Заказы ПЭТ';if(finance_manager($user)){$nav['news']='Новости и события';$nav['analytics']='Аналитика';$nav['lateness']='Опоздания';$nav['report_errors']='Ошибки отчётов';if(finance_can_incassation($user))$nav['incassations']='Инкассации';}}if($user&&staff_rank($user['role'])>=2)$nav['staff']='Сотрудники';if($user&&$user['role']==='employee'&&personnel_block($db,$user,'quiz'))$nav['quiz']='Утренний тест';if($user&&finance_manager($user)){$nav['questions']='Банк вопросов';$nav['training']='Прохождение тестов';}if($user&&$user['role']==='admin')$nav['settings']='Настройки персонала';
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light dark"><script src="assets/theme.js?v=1"></script><title>Пивляндия · <?=e($nav[$page]??'Вход')?></title><link rel="stylesheet" href="assets/site.css?v=13"><script defer src="assets/site.js?v=13"></script></head>
<body <?php if($user):?>data-auth="1"<?php endif;?>>
<?php if(!$user):?>
<main class="login-layout"><div class="login-card panel"><div class="brand"><span class="brand-mark">П</span><div>ПИВЛЯНДИЯ<small>Команда</small></div></div><div class="eyebrow">Внутренний портал</div><h1>Добро пожаловать</h1><p class="muted">Войдите под своей учётной записью.</p>
<?php if(isset($_GET['expired'])):?><div class="notice error" role="alert">Сессия завершена. Возможно, выполнен вход на другом устройстве.</div><?php endif;?>
<?php if($flash):?><div class="notice <?=e($flash[1])?>" role="alert"><?=e($flash[0])?></div><?php endif;?>
<form method="post" class="form-stack"><?=csrf_field()?><?=hidden('action','login')?><label>Номер телефона<input name="phone" type="tel" inputmode="tel" autocomplete="username" required maxlength="30" placeholder="+7 (___) ___-__-__"></label><label>Пароль<input name="password" type="password" autocomplete="current-password" required maxlength="4096" placeholder="Ваш пароль"></label><button class="primary" type="submit">Войти</button></form></div><div class="login-aside"><span>ПИВЛЯНДИЯ / КОМАНДА</span><h2>Работаем<br>вместе.</h2><p>Единое рабочее пространство сотрудников сети.</p><div class="aside-line"></div></div></main>
<?php else:?>
<div class="layout"><aside class="sidebar"><div class="brand"><span class="brand-mark">П</span><div>ПИВЛЯНДИЯ<small>Команда</small></div></div><div class="sidebar-profile"><?=profile_avatar($user,$photos)?><strong><?=e($user['last_name'].' '.$user['first_name'])?></strong><small><?=e(role_title($user['role']).' · '.$user['store'])?></small></div><nav aria-label="Разделы"><?php $navGroups=['Рабочее пространство'=>['home','reports','analytics','incassations','report_errors'],'Магазины и команда'=>['staff','lateness','bonus','expiry','pet'],'Обучение'=>['quiz','questions','training'],'Администрирование'=>['news','settings']];foreach($navGroups as $group=>$keys):if(!array_intersect($keys,array_keys($nav)))continue;?><div class="nav-group"><?=e($group)?></div><?php foreach($keys as $key):if(!isset($nav[$key]))continue;$name=$nav[$key];?><a href="index.php?page=<?=e($key)?>" <?=$key===$page?'aria-current="page"':''?>><?=ui_icon($key)?><span><?=e($name)?></span></a><?php endforeach;endforeach;?></nav><div class="sidebar-foot">Пивляндия · Рабочий портал<br><span>Версия 3.0</span></div></aside>
<div class="workspace"><header class="topbar"><div><div class="eyebrow">Рабочее пространство</div><strong><?=e($nav[$page]??'Главная')?></strong></div><div class="account"><button type="button" class="theme-switch" data-theme-toggle aria-label="Переключить тему" title="Переключить тему"><span data-theme-symbol>☾</span></button><?=profile_avatar($user,$photos)?><span class="account-name"><?=e($user['first_name'].' '.$user['last_name'])?><small><?=e(role_title($user['role']))?></small></span><form method="post"><?=csrf_field()?><?=hidden('action','logout')?><button class="secondary small">Выйти</button></form></div></header>
<?php $showNews=$page==='home'&&news_enabled($db)&&personnel_block($db,$user,'news');?><div class="workspace-body <?=$showNews?'has-news':''?>"><main class="content"><?php if($flash):?><div class="notice <?=e($flash[1])?>" role="status"><?=e($flash[0])?></div><?php endif;?>
<?php if($page==='home'):require __DIR__."/app/views/dashboard.php";?>

<?php if($user['role']==='employee'&&personnel_block($db,$user,'quiz')):$done=q($db,'SELECT completed_at FROM v2_quiz_attempts WHERE employee_id=? AND quiz_date=?',[$user['id'],local_day()])->fetch();?><section class="panel feature"><div><div class="eyebrow">Ежедневное обучение</div><h2><?=!empty($done['completed_at'])?'Сегодняшний тест пройден':'Пять минут для новых знаний'?></h2><p class="muted">Учимся на ответах, без штрафов и влияния на премию.</p></div><a class="primary" href="index.php?page=quiz"><?=!empty($done['completed_at'])?'Посмотреть результат':'Перейти к тесту'?></a></section><?php endif;?>
<?php if(finance_manager($user)):?><div class="cards"><a class="panel link-card" href="index.php?page=questions"><div class="eyebrow">Обучение</div><h2>Банк вопросов</h2><p>Добавление, редактирование и отключение вопросов.</p></a><a class="panel link-card" href="index.php?page=training"><div class="eyebrow">Обучение</div><h2>Прохождение тестов</h2><p>Контроль факта обучения сотрудников.</p></a></div><?php endif;?>

<?php if(profile_table($db,'v2_staff_photos')):?><details class="panel"><summary class="photo-summary">Моё фото</summary><form method="post" enctype="multipart/form-data" class="form-stack"><?=csrf_field()?><?=hidden('action','photo_save')?><?=hidden('id',$user['id'])?><label>Выбрать фотографию<input type="file" name="photo" accept="image/jpeg,image/png" required></label><button class="primary">Загрузить фото</button></form><?php if(isset($photos[$user['id']])):?><form method="post" class="actions"><?=csrf_field()?><?=hidden('action','photo_remove')?><?=hidden('id',$user['id'])?><button class="secondary small" data-confirm="Удалить фотографию?">Удалить фото</button></form><?php endif;?></details><?php endif;?>
<section class="panel"><h2>Рабочие разделы</h2><div class="module-grid"><?php foreach($nav as $key=>$name):if($key==='home')continue;?><a class="module" href="index.php?page=<?=e($key)?>"><?=e($name)?><small>Открыть раздел →</small></a><?php endforeach;?></div></section>
<?php elseif(in_array($page,['lateness','bonus','expiry','pet'],true)):require __DIR__.'/app/views/operations.php';?>
<?php elseif(in_array($page,['reports','analytics','report_errors','incassations'],true)):require __DIR__.'/app/views/finance.php';?>
<?php elseif($page==='settings'):require __DIR__.'/app/views/settings.php';?>
<?php elseif($page==='news'):require __DIR__.'/app/views/news_admin.php';?>
<?php elseif($page==='staff_stats'):require __DIR__.'/app/views/dashboard.php';?>
<?php elseif($page==='staff'):require __DIR__.'/app/views/staff.php';?>

<?php elseif($page==='quiz'):$attempt=daily_attempt($db,(int)$user['id'],(int)$config['questions_per_day']);?>
<section class="page-heading"><div class="eyebrow">Ежедневное обучение</div><h1>Утренний тест</h1><p class="muted">Не бойтесь ошибаться — главное запомнить правильный ответ.</p></section>
<?php if(!$attempt):?><section class="panel"><h2>Вопросы ещё готовятся</h2><p>Необходимо не менее пяти активных вопросов.</p></section><?php else:$items=quiz_items($db,(int)$attempt['id']);$progress=quiz_progress($items);$item=$progress['next'];?><section class="panel quiz-card">
<div class="progress-head"><strong>Ответы: <?=$progress['answered']?> из <?=$progress['total']?></strong><span><?=e(date('d.m.Y'))?></span></div><progress value="<?=$progress['answered']?>" max="<?=$progress['total']?>"></progress>
<?php if(!$item):?><div class="completed"><div class="success-icon">✓</div><h2>Тест завершён!</h2><p>Правильных ответов: <?=$progress['correct']?> из <?=$progress['total']?>. Ошибки — часть обучения.</p><a class="primary" href="index.php">На главную</a></div>
<?php else:$opts=json_decode($item['options_json'],true,512,JSON_THROW_ON_ERROR);$answered=$item['selected_index']!==null;$correct=(int)$item['correct_index'];?><h2 class="question"><?=e($item['question'])?></h2><form method="post" class="form-stack"><?=csrf_field()?><?=hidden('action',$answered?'next':'answer')?><?=hidden('item_id',$item['id'])?><fieldset><legend class="sr-only">Варианты ответа</legend><?php foreach($opts as $i=>$opt):?><?php if(!$answered):?><button class="option answer-button" type="submit" name="choice" value="<?=$i?>"><span class="option-symbol" aria-hidden="true"><?=chr(65+$i)?></span><span><?=e($opt)?></span></button><?php else:$class=$i===$correct?'correct':($i===(int)$item['selected_index']?'wrong':'');?><div class="option <?=e($class)?>"><span class="option-symbol"><?=$i===$correct?'✓':($i===(int)$item['selected_index']?'×':'·')?></span><span><?=e($opt)?><?php if($i===$correct):?><small>Правильный ответ</small><?php elseif($i===(int)$item['selected_index']):?><small>Ваш ответ</small><?php endif;?></span></div><?php endif;?><?php endforeach;?></fieldset>
<?php if($answered):?><div class="notice <?=((int)$item['selected_index']===$correct?'ok':'learn')?>" role="status"><strong><?=((int)$item['selected_index']===$correct?'Верно!':'Запомните правильный ответ.')?></strong><?php if($item['explanation']):?><p><?=e($item['explanation'])?></p><?php endif;?></div><button class="primary" type="submit"><?=$progress['answered']===$progress['total']?'Завершить тест':'Следующий вопрос'?></button><?php endif;?></form><?php endif;?></section><?php endif;?>
<?php elseif($page==='questions'):$editId=(int)($_GET['edit']??0);$edit=$editId?q($db,'SELECT * FROM v2_questions WHERE id=?',[$editId])->fetch():null;$questions=q($db,'SELECT id,category,question,active FROM v2_questions ORDER BY active DESC,id DESC')->fetchAll();?>
<section class="page-heading"><div class="eyebrow">Администрирование</div><h1>Банк вопросов</h1><p class="muted">Один правильный ответ, три неправильных. Пояснение помогает запоминать.</p></section><div class="admin-grid"><section class="panel"><h2><?=$edit?'Редактировать вопрос':'Новый вопрос'?></h2><form method="post" class="form-stack"><?=csrf_field()?><?=hidden('action','save_question')?><?=hidden('id',$edit['id']??0)?>
<?php foreach(['category'=>'Категория','question'=>'Вопрос','correct_answer'=>'Правильный ответ','wrong_1'=>'Неправильный ответ 1','wrong_2'=>'Неправильный ответ 2','wrong_3'=>'Неправильный ответ 3','explanation'=>'Пояснение (необязательно)'] as $key=>$label):?><label><?=e($label)?><?php if(in_array($key,['question','explanation'],true)):?><textarea name="<?=e($key)?>" rows="3" maxlength="4000" <?=$key!=='explanation'?'required':''?>><?=e($edit[$key]??'')?></textarea><?php else:?><input name="<?=e($key)?>" value="<?=e($edit[$key]??'')?>" maxlength="<?=$key==='category'?100:500?>" required><?php endif;?></label><?php endforeach;?><button class="primary">Сохранить вопрос</button><?php if($edit):?><a href="index.php?page=questions" class="secondary">Отмена</a><?php endif;?></form></section><section class="panel"><h2>Вопросы · <?=count($questions)?></h2><div class="question-list"><?php foreach($questions as $row):?><article><div class="eyebrow"><?=e($row['category'])?> · <?=$row['active']?'Активен':'Отключён'?></div><p><?=e($row['question'])?></p><div class="actions"><a class="secondary small" href="index.php?page=questions&amp;edit=<?=$row['id']?>">Изменить</a><form method="post"><?=csrf_field()?><?=hidden('action','toggle_question')?><?=hidden('id',$row['id'])?><button class="secondary small"><?=$row['active']?'Отключить':'Включить'?></button></form></div></article><?php endforeach;?></div></section></div>
<?php elseif($page==='training'):$rows=q($db,'SELECT e.id,e.first_name,e.last_name,e.store,a.started_at,a.completed_at FROM employees e LEFT JOIN v2_quiz_attempts a ON a.employee_id=e.id AND a.quiz_date=? WHERE e.is_active=1 AND e.role=? ORDER BY e.store,e.last_name,e.first_name',[local_day(),'employee'])->fetchAll();?>
<section class="page-heading"><div class="eyebrow">Ежедневное обучение</div><h1>Прохождение тестов</h1><p class="muted">Сегодня, <?=e(date('d.m.Y'))?>. Без рейтингов и штрафов.</p></section><section class="panel"><div class="training-list"><?php foreach($rows as $r):?><div class="training-row"><div><strong><?=e($r['last_name'].' '.$r['first_name'])?></strong><small><?=e($r['store'])?></small></div><span class="status <?=$r['completed_at']?'done':''?>"><?=$r['completed_at']?'Пройден':($r['started_at']?'В процессе':'Не начат')?></span></div><?php endforeach;?><?php if(!$rows):?><p>Нет активных продавцов.</p><?php endif;?></div></section>
<?php endif;?></main><?php if($showNews)require __DIR__."/app/views/news_rail.php";?></div></div></div><nav class="mobile-nav" aria-label="Мобильные разделы"><?php $quick=['home'=>'Главная','reports'=>'Отчёты',finance_manager($user)?'analytics':'quiz'=>finance_manager($user)?'Аналитика':'Обучение'];foreach($quick as $key=>$name):if(!isset($nav[$key]))continue;?><a href="index.php?page=<?=e($key)?>" <?=$page===$key?'aria-current="page"':''?>><?=ui_icon($key)?><?=e($name)?></a><?php endforeach;?><button type="button" class="mobile-more" data-mobile-more aria-controls="mobile-menu" aria-expanded="false"><?=ui_icon("menu")?>Меню</button></nav><dialog id="mobile-menu" class="mobile-menu"><div class="mobile-menu-head"><h2>Все разделы</h2><button type="button" class="secondary small" data-mobile-close>Закрыть</button></div><div class="mobile-menu-grid"><?php foreach($nav as $key=>$name):?><a href="index.php?page=<?=e($key)?>" <?=$page===$key?'aria-current="page"':''?>><?=ui_icon($key)?><span><?=e($name)?></span></a><?php endforeach;?></div></dialog>
<?php endif;?></body></html>
