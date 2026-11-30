<?php
declare(strict_types=1);
function dashboard_stats(PDO $db,int $id,string $month):array{
 [$start,$end]=finance_period($month);$prev=(new DateTimeImmutable($start))->modify('-1 month')->format('Y-m-d');
 $r=q($db,'SELECT COALESCE(SUM(revenue),0) AS revenue, COUNT(*) AS reports, COUNT(DISTINCT report_date) AS days FROM reportsnew WHERE employee_id=? AND report_date>=? AND report_date<?',[$id,$start,$end])->fetch();
 $previous=(int)q($db,'SELECT COALESCE(SUM(revenue),0) FROM reportsnew WHERE employee_id=? AND report_date>=? AND report_date<?',[$id,$prev,$start])->fetchColumn();
 $ranking=q($db,"SELECT e.id,COALESCE(SUM(r.revenue),0) AS revenue,COUNT(r.id) AS reports FROM employees e LEFT JOIN reportsnew r ON r.employee_id=e.id AND r.report_date>=? AND r.report_date<? WHERE e.is_active=1 AND e.role='employee' GROUP BY e.id ORDER BY revenue DESC,e.id",[$start,$end])->fetchAll();
 $rank=null;$top=0;foreach($ranking as $row){$top=max($top,(int)$row['revenue']);if((int)$row['id']===$id&&(int)$row['reports']>0)$rank=1+count(array_filter($ranking,fn($p)=>(int)$p['revenue']>(int)$row['revenue']));}
 $rev=(int)$r['revenue'];$target=1000000;$rating=null;$planned=null;
 $table=(int)q($db,"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='employee_dashboard_data'")->fetchColumn();
 if($table){$d=q($db,'SELECT sales_target,rating,total_working_days FROM employee_dashboard_data WHERE employee_id=? AND month=? AND year=?',[$id,(int)substr($month,5,2),(int)substr($month,0,4)])->fetch();if($d){$target=max(0,(float)$d['sales_target']);$rating=$d['rating'];$planned=(int)$d['total_working_days'];}}
 if(profile_table($db,'v2_sales_plans')){$plan=q($db,'SELECT sales_target,working_days,rating FROM v2_sales_plans WHERE employee_id=? AND plan_month=?',[$id,$start])->fetch();if($plan){$target=(int)$plan['sales_target'];$rating=$plan['rating'];$planned=$plan['working_days']===null?null:(int)$plan['working_days'];}}
 return ['revenue'=>$rev,'previous'=>$previous,'change'=>$previous>0?round(($rev-$previous)/$previous*100,1):null,'reports'=>(int)$r['reports'],'days'=>(int)$r['days'],'rank'=>$rank,'total'=>count($ranking),'top'=>$top,'target'=>$target,'rating'=>$rating,'planned'=>$planned];
}
function dashboard_store_latest(PDO $db):array{
 $today=local_day();$yesterday=(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
 return q($db,"SELECT s.id,s.name, SUM(CASE WHEN r.report_date=? THEN r.revenue ELSE NULL END) AS today_revenue,SUM(CASE WHEN r.report_date=? THEN r.revenue ELSE NULL END) AS yesterday_revenue FROM stores s LEFT JOIN reportsnew r ON r.store=s.id AND r.report_date IN (?,?) WHERE s.is_active=1 AND s.name<>'Офис' AND s.id<>7777 GROUP BY s.id,s.name ORDER BY s.name",[$today,$yesterday,$today,$yesterday])->fetchAll();
}
function dashboard_csv_cell(mixed $v):string{$s=(string)$v;return preg_match('/^[\s]*[=+\-@]/u',$s)||preg_match('/^[\t\r\n]/',$s)?"'".$s:$s;}
function dashboard_export(PDO $db,array $u):never{
 finance_require_manager($u);if(!finance_ready($db)){http_response_code(503);exit('Установите финансовый модуль.');}
 $month=finance_month();$store=(int)($_GET['store']??0);$rows=finance_rows($db,$u,$month,$store);
 $employee=(int)($_GET['employee_id']??0);if($employee)$rows=array_values(array_filter($rows,fn($r)=>(int)$r['employee_id']===$employee));
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="reports-'.$month.'.csv"');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");$fields=report_fields();unset($fields['store'],$fields['report_date'],$fields['employee_id']);if(!finance_can_incassation($u))unset($fields['encashment']);
 fputcsv($out,['Дата','Магазин','Сотрудник',...array_values($fields)],';','"','');
 foreach($rows as $r){$v=[$r['report_date'],$r['store_name'],$r['last_name'].' '.$r['first_name']];foreach($fields as $key=>$label)$v[]=$r[$key]??'';fputcsv($out,array_map('dashboard_csv_cell',$v),';','"','');}fclose($out);exit;
}
