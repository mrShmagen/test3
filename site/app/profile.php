<?php
declare(strict_types=1);
function profile_table(PDO $db,string $name):bool{return (bool)q($db,'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$name])->fetchColumn();}
function profile_photo_ids(PDO $db):array{if(!profile_table($db,'v2_staff_photos'))return [];return array_fill_keys(array_map('intval',q($db,'SELECT employee_id FROM v2_staff_photos')->fetchAll(PDO::FETCH_COLUMN)),true);}
function profile_avatar(array $p,array $photos):string{
 $id=(int)$p['id'];$initials=preg_replace('/^(.).*$/us','$1',$p['first_name']).preg_replace('/^(.).*$/us','$1',$p['last_name']);
 return isset($photos[$id])?'<img class="staff-avatar avatar-photo" src="photo.php?id='.$id.'" alt="" loading="lazy">':'<div class="staff-avatar">'.e($initials).'</div>';
}
function profile_target(PDO $db,array $u,int $id):array{
 $p=q($db,'SELECT id,role,is_active FROM employees WHERE id=?',[$id])->fetch();
 if(!$p||((int)$u['id']!==$id&&!staff_can_manage($u,$p['role'])))throw new DomainException('Недостаточно прав.');
 return $p;
}
function profile_photo_save(PDO $db,array $u,bool $remove=false):void{
 if(!profile_table($db,'v2_staff_photos'))throw new DomainException('Импортируйте SQL обновления.');
 $id=ops_int('id',1);profile_target($db,$u,$id);
 $data=null;
 if(!$remove){
  $file=$_FILES['photo']??null;
  if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>5*1024*1024)throw new DomainException('Выберите JPG или PNG размером до 5 МБ.');
  $info=@getimagesize($file['tmp_name']);
  if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>16000000)throw new DomainException('Недопустимый формат или размер изображения.');
  if(!function_exists('imagecreatefromstring'))throw new DomainException('На хостинге необходимо включить расширение PHP GD.');
  $src=@imagecreatefromstring(file_get_contents($file['tmp_name']));if(!$src)throw new DomainException('Не удалось прочитать изображение.');
  $size=min($info[0],$info[1]);$dst=imagecreatetruecolor(400,400);imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));
  imagecopyresampled($dst,$src,0,0,(int)(($info[0]-$size)/2),(int)(($info[1]-$size)/2),400,400,$size,$size);
  ob_start();imagejpeg($dst,null,88);$data=ob_get_clean();imagedestroy($src);imagedestroy($dst);
  if(!$data)throw new DomainException('Ошибка обработки фото.');
 }
 ops_tx($db,function()use($db,$u,$id,$remove,$data){
  profile_target($db,$u,$id);
  if($remove)q($db,'DELETE FROM v2_staff_photos WHERE employee_id=?',[$id]);
  else q($db,'INSERT INTO v2_staff_photos(employee_id,image_data) VALUES(?,?) ON DUPLICATE KEY UPDATE image_data=VALUES(image_data)',[$id,$data]);
  audit($db,(int)$u['id'],$remove?'photo_removed':'photo_saved',['employee_id'=>$id]);
 });
}
function profile_plan_save(PDO $db,array $u):void{
 finance_require_manager($u);if(!profile_table($db,'v2_sales_plans'))throw new DomainException('Импортируйте SQL обновления.');
 $id=ops_int('id',1);$p=q($db,'SELECT id,role FROM employees WHERE id=?',[$id])->fetch();
 if(!$p||!staff_can_manage($u,$p['role']))throw new DomainException('Недостаточно прав.');
 $month=post_string('month');if(!preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/',$month)||!finance_date($month.'-01'))throw new DomainException('Некорректный месяц.');
 $target=ops_int('sales_target');$days=post_string('working_days');$rating=post_string('rating');
 if($days!==''&&(!preg_match('/\A[0-9]{1,2}\z/',$days)||(int)$days<1||(int)$days>(int)(new DateTimeImmutable($month.'-01'))->format('t')))throw new DomainException('Некорректное количество рабочих дней.');
 if($rating!==''&&(!preg_match('/\A[0-5](?:\.[0-9])?\z/',$rating)||(float)$rating>5))throw new DomainException('Оценка должна быть от 0 до 5.');
 ops_tx($db,function()use($db,$u,$id,$month,$target,$days,$rating){
  q($db,'INSERT INTO v2_sales_plans(employee_id,plan_month,sales_target,working_days,rating,changed_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE sales_target=VALUES(sales_target),working_days=VALUES(working_days),rating=VALUES(rating),changed_by=VALUES(changed_by)',[$id,$month.'-01',$target,$days===''?null:(int)$days,$rating===''?null:$rating,$u['id']]);
  audit($db,(int)$u['id'],'sales_plan_saved',['employee_id'=>$id,'month'=>$month,'target'=>$target]);
 });
}
