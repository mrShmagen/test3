<?php
declare(strict_types=1);
function shuffled_question(array $row):array{
    $options=[['text'=>$row['correct_answer'],'correct'=>true],['text'=>$row['wrong_1'],'correct'=>false],['text'=>$row['wrong_2'],'correct'=>false],['text'=>$row['wrong_3'],'correct'=>false]];
    shuffle($options);$correct=array_search(true,array_column($options,'correct'),true);return [array_column($options,'text'),$correct];
}
function daily_attempt(PDO $db,int $employee,int $count):?array{
    $date=local_day();$count=max(5,min(10,$count));$db->beginTransaction();
    try{
        q($db,'SELECT id FROM employees WHERE id=? FOR UPDATE',[$employee]);
        $attempt=q($db,'SELECT * FROM v2_quiz_attempts WHERE employee_id=? AND quiz_date=?',[$employee,$date])->fetch();
        if(!$attempt){
            $rows=q($db,'SELECT * FROM v2_questions WHERE active=1 ORDER BY RAND() LIMIT '.$count)->fetchAll();
            if(count($rows)<5){$db->commit();return null;}
            q($db,'INSERT INTO v2_quiz_attempts(employee_id,quiz_date) VALUES(?,?)',[$employee,$date]);$id=(int)$db->lastInsertId();
            foreach($rows as $i=>$row){[$opts,$correct]=shuffled_question($row);q($db,'INSERT INTO v2_quiz_items(attempt_id,question_id,position,question,options_json,correct_index,explanation) VALUES(?,?,?,?,?,?,?)',[$id,$row['id'],$i+1,$row['question'],json_encode($opts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$correct,$row['explanation']]);}
            $attempt=q($db,'SELECT * FROM v2_quiz_attempts WHERE id=?',[$id])->fetch();
        }
        $db->commit();return $attempt;
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
function quiz_items(PDO $db,int $attempt):array{return q($db,'SELECT * FROM v2_quiz_items WHERE attempt_id=? ORDER BY position',[$attempt])->fetchAll();}
function quiz_progress(array $items):array{
    $answered=0;$correct=0;$next=null;
    foreach($items as $item){if($item['selected_index']!==null){$answered++;if((int)$item['selected_index']===(int)$item['correct_index'])$correct++;}if($next===null&&$item['acknowledged_at']===null)$next=$item;}
    return ['answered'=>$answered,'correct'=>$correct,'next'=>$next,'total'=>count($items)];
}
function quiz_action(PDO $db,int $employee,int $itemId,string $action,?int $choice):void{
    $db->beginTransaction();
    try{
        $attempt=q($db,'SELECT id,completed_at FROM v2_quiz_attempts WHERE employee_id=? AND quiz_date=? FOR UPDATE',[$employee,local_day()])->fetch();
        if(!$attempt||$attempt['completed_at']!==null)throw new DomainException('Сегодняшний тест завершён или не начат.');
        $next=quiz_progress(quiz_items($db,(int)$attempt['id']))['next'];
        if(!$next||(int)$next['id']!==$itemId)throw new DomainException('Этот вопрос уже обработан.');
        if($action==='answer'){
            if($choice===null||$choice<0||$choice>3||$next['selected_index']!==null)throw new DomainException('Ответ уже принят или выбран неверный вариант.');
            q($db,'UPDATE v2_quiz_items SET selected_index=?,answered_at=UTC_TIMESTAMP() WHERE id=?',[$choice,$itemId]);
        }elseif($action==='next'){
            if($next['selected_index']===null)throw new DomainException('Сначала выберите ответ.');
            q($db,'UPDATE v2_quiz_items SET acknowledged_at=UTC_TIMESTAMP() WHERE id=?',[$itemId]);
            if(quiz_progress(quiz_items($db,(int)$attempt['id']))['next']===null){q($db,'UPDATE v2_quiz_attempts SET completed_at=UTC_TIMESTAMP() WHERE id=?',[$attempt['id']]);audit($db,$employee,'quiz_completed',['attempt_id'=>(int)$attempt['id']]);}
        }else throw new DomainException('Неизвестное действие.');
        $db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
function save_question(PDO $db,int $admin,array $data,int $id):void{
    $fields=['category','question','correct_answer','wrong_1','wrong_2','wrong_3','explanation'];$values=[];
    foreach($fields as $f){$v=is_string($data[$f]??null)?trim($data[$f]):'';if($f!=='explanation'&&$v==='')throw new DomainException('Заполните вопрос и все четыре варианта.');$limit=match($f){'category'=>100,'question','explanation'=>4000,default=>500};if(preg_match('//u',$v)!==1||preg_match_all('/./us',$v)>$limit)throw new DomainException('Слишком длинное или некорректное поле.');$values[]=$v;}
    if(count(array_unique(array_slice($values,2,4)))!==4)throw new DomainException('Все варианты должны различаться.');
    $db->beginTransaction();try{
        if($id){q($db,'UPDATE v2_questions SET category=?,question=?,correct_answer=?,wrong_1=?,wrong_2=?,wrong_3=?,explanation=? WHERE id=?',[...$values,$id]);}else{q($db,'INSERT INTO v2_questions(category,question,correct_answer,wrong_1,wrong_2,wrong_3,explanation) VALUES(?,?,?,?,?,?,?)',$values);$id=(int)$db->lastInsertId();}
        audit($db,$admin,'question_saved',['id'=>$id]);$db->commit();
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
