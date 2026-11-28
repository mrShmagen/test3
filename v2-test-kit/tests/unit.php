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
echo "PASS: shuffle, answer mapping, progress, feedback, completion, escaping, password verification.\n";
