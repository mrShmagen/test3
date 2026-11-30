<?php
declare(strict_types=1);
require __DIR__.'/../../site/app/helpers.php';require __DIR__.'/../../site/app/auth.php';require __DIR__.'/../../site/app/quiz.php';
function expect(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$row=['correct_answer'=>'Верный','wrong_1'=>'А','wrong_2'=>'Б','wrong_3'=>'В'];$positions=[];
for($i=0;$i<200;$i++){[$opts,$correct]=shuffled_question($row);expect(count($opts)===4,'4 options');expect($opts[$correct]==='Верный','correct mapping');expect(count(array_unique($opts))===4,'distinct options');$positions[$correct]=true;}
expect(count($positions)===4,'all positions observed');
$items=[['id'=>1,'selected_index'=>null,'correct_index'=>2,'acknowledged_at'=>null],['id'=>2,'selected_index'=>null,'correct_index'=>0,'acknowledged_at'=>null]];
expect(quiz_progress($items)['next']['id']===1,'first item');$items[0]['selected_index']=1;expect(quiz_progress($items)['next']['id']===1,'feedback stays');expect(quiz_progress($items)['correct']===0,'wrong answer');$items[0]['acknowledged_at']='now';expect(quiz_progress($items)['next']['id']===2,'next item');$items[1]['selected_index']=0;expect(quiz_progress($items)['correct']===1,'correct answer');$items[1]['acknowledged_at']='now';expect(quiz_progress($items)['next']===null,'completed');expect(e('<script>')==='&lt;script&gt;','escape');
$hash=make_password_hash('test-password-123');expect(password_verify('test-password-123',$hash),'password verified');expect(!password_verify('wrong',$hash),'bad password rejected');
expect(normalize_phone('+7 (900) 123-45-67')==='79001234567','international phone');
expect(normalize_phone('8 900 123 45 67')==='79001234567','domestic phone');
expect(normalize_phone('9001234567')==='79001234567','ten digits');
expect(normalize_phone('wrong')==='','invalid phone');
require __DIR__.'/../../site/app/personnel.php';
expect(staff_can_manage(['role'=>'manager'],'employee'),'manager can manage employee');
expect(!staff_can_manage(['role'=>'manager'],'admin'),'manager cannot assign admin');
expect(!staff_can_manage(['role'=>'admin'],'admin'),'cannot change peer admin');
expect(staff_can_manage(['role'=>'deputy'],'manager'),'deputy can manage manager');
expect(staff_date('')===null,'empty hire date');
require __DIR__.'/../../site/app/finance.php';
$r=['cash_start'=>1000,'purchase'=>100,'expense'=>200,'income'=>300,'encashment'=>1000,'revenue'=>5000,'cashless'=>2000,'cash_end'=>3000,'co2_full'=>2,'co2_empty'=>2,'nitrogen_full'=>1,'nitrogen_empty'=>1];
expect(report_expected($r)===3000,'cash formula');expect(report_warnings($r)===[],'correct report');
$r['cash_end']=2999;$r['co2_empty']=0;expect(count(report_warnings($r))===2,'cash and cylinder warnings');
expect(!finance_allowed([['id'=>1]],2),'deny other store');expect(finance_allowed([['id'=>1]],1),'allowed store');
expect(!finance_date('2026-02-31'),'reject invalid date');expect(finance_period('2026-12')===['2026-12-01','2027-01-01'],'year rollover');
require __DIR__.'/../../site/app/operations.php';
$rules=['all'=>['late_rule_time'=>'10:00:00','bonus_rule_time'=>'09:45:00']];
$early=['work_date'=>'2026-11-01','arrival_time'=>'09:44:00','store'=>'test','is_excused'=>0];
$late=['work_date'=>'2026-11-02','arrival_time'=>'10:11:00','store'=>'test','is_excused'=>0];
$excused=array_replace($late,['work_date'=>'2026-11-03','is_excused'=>1]);
$bonus=ops_bonus([$late,$early,$excused],[],[],$rules);
expect($bonus['percent']===0&&$bonus['fine']===200,'bonus chronological, fine and excused');
expect(ops_bonus([$late],[$late,$late,$late],[],$rules)['fine']===400,'double fine');
expect(ops_bonus([$late],[$late,$late,$late],[$late,$late,$late],$rules)['fine']===800,'quadruple fine');
expect(ops_bonus(array_fill(0,30,$early),[],[],$rules)['percent']===150,'bonus cap');
$batch=ops_batch_values(['products'=>[['product_name'=>'Товар','expiry_date'=>'2026-12-01','quantity'=>'2','comment'=>'']]],'Точка');
expect(count($batch)===1&&$batch[0]['quantity']===2,'batch validation');
try{ops_batch_values(['products'=>[['product_name'=>'Товар','expiry_date'=>'2026-02-31','quantity'=>'2']]],'Точка');throw new RuntimeException('invalid expiry accepted');}catch(DomainException $ex){}
expect(finance_error_type('Касса на конец: указано 100')==='cash','error category');
expect(finance_error_type('Нет данных продаж для сверки.')==='no_sales','missing sales category');
expect(finance_can_incassation(['role'=>'admin']),'director incassation');
foreach(['manager','deputy','employee'] as $role)expect(!finance_can_incassation(['role'=>$role]),'private incassation');
expect(finance_can_delete(['role'=>'manager']),'manager delete');expect(!finance_can_delete(['role'=>'employee']),'employee cannot delete');
echo "PASS: shuffle, answer mapping, progress, feedback, completion, escaping, password verification.\n";
