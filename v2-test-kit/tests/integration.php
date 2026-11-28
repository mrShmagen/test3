<?php
declare(strict_types=1);
// Only a disposable fixture database, never a production copy.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!in_array('--fixture-only',$argv,true)){fwrite(STDERR,"Usage: php tests/integration.php --fixture-only\n");exit(1);}
require __DIR__.'/../app/bootstrap.php';
function verify_it(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
verify_it((int)q($db,'SELECT COUNT(*) FROM v2_fixture_marker WHERE id=1')->fetchColumn()===1,'Fixture marker missing');
verify_it((int)q($db,'SELECT COUNT(*) FROM employees')->fetchColumn()===4,'Not a clean fixture');
$users=q($db,'SELECT id,phone,role FROM employees ORDER BY phone')->fetchAll();
foreach($users as $i=>$user){
    verify_it($user['phone']==='0000000000'.($i+1),'Unexpected fixture phone');
}
verify_it((int)q($db,'SELECT COUNT(*) FROM v2_credentials')->fetchColumn()===4,'Run credential importer first');
verify_it((int)q($db,'SELECT COUNT(*) FROM v2_quiz_attempts')->fetchColumn()===0,'Use fresh fixture DB for integration test');
verify_it((int)q($db,'SELECT COUNT(*) FROM v2_questions WHERE active=1')->fetchColumn()>=7,'Import sample questions first');
ini_set('session.use_cookies','0'); session_start();
foreach($users as $i=>$user){
    $password='Demo-only-'.($i+1).'!';
    verify_it(login($db,$user['phone'],$password),'First login failed: '.$user['role']);
    $old=$_SESSION;
    verify_it(current_user($db)!==null,'First session invalid');
    verify_it(login($db,$user['phone'],$password),'Second login failed');
    $new=$_SESSION;
    verify_it($old['auth_token']!==$new['auth_token'],'Token not rotated');
    verify_it(current_user($db)!==null,'New session invalid');
    $_SESSION=$old; logout($db);
    session_start(); $_SESSION=$new;
    verify_it(current_user($db)!==null,'Old logout revoked new session');
    $_SESSION=$old;
    verify_it(current_user($db)===null,'Old token accepted');
    session_start(); $_SESSION=$new;
    verify_it(current_user($db)!==null,'New token rejected');
    logout($db); session_start();
}
$id=(int)$users[0]['id']; $attempt=daily_attempt($db,$id,7); verify_it($attempt!==null,'No daily attempt');
verify_it((int)daily_attempt($db,$id,7)['id']===(int)$attempt['id'],'Duplicate attempt');
$items=quiz_items($db,(int)$attempt['id']); verify_it(count($items)===7,'Wrong question count');
foreach($items as $i=>$item){
    $choice=$i===0?((int)$item['correct_index']+1)%4:(int)$item['correct_index'];
    quiz_action($db,$id,(int)$item['id'],'answer',$choice);
    $next=quiz_progress(quiz_items($db,(int)$attempt['id']))['next'];
    verify_it((int)$next['id']===(int)$item['id'] && (int)$next['selected_index']===$choice,'Feedback not persisted');
    quiz_action($db,$id,(int)$item['id'],'next',null);
}
$progress=quiz_progress(quiz_items($db,(int)$attempt['id']));
verify_it($progress['next']===null && $progress['correct']===6,'Incorrect final result');
verify_it(q($db,'SELECT completed_at FROM v2_quiz_attempts WHERE id=?',[$attempt['id']])->fetchColumn()!==null,'Completion not stored');
echo "PASS: four roles, token replacement, stale logout, daily attempt, feedback, completion.\n";
