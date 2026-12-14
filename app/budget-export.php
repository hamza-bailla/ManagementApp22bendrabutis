<?php
declare(strict_types=1);
requireAdmin();
require_once __DIR__.'/budget-helpers.php';
$pdo=db();
$type=(string)($_GET['type']??'');
$year=(int)($_GET['year']??date('Y'));
if(!in_array($type,['budget_invoices','budget_summary'],true)||$year<2000||$year>2100){http_response_code(400);exit('Invalid budget export request.');}
$q=$pdo->prepare('SELECT id,budget_year,allocated_amount FROM annual_budgets WHERE budget_year=?');$q->execute([$year]);$budget=$q->fetch();
$csvCell=static function($v): string {$v=(string)($v??'');return preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;};
header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="22-bendra-butis-budget-'.$year.($type==='budget_invoices'?'-invoices':'-summary').'.csv"');header('Cache-Control: private, no-store, no-cache, must-revalidate');
$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");$row=static function(array $items)use($out,$csvCell):void{fputcsv($out,array_map($csvCell,$items),',','"','');};
if($type==='budget_summary'){
  $row(['Annual budget summary','Year','Currency','Allocated','Paid','Outstanding','Committed','Available after payments','Uncommitted']);
  if(!$budget){$row(['No annual budget exists for '.$year]);}else{
    $q=$pdo->prepare('SELECT COALESCE(SUM(i.total_amount),0) committed,COALESCE(SUM(p.paid_amount),0) paid FROM invoices i LEFT JOIN (SELECT invoice_id,SUM(amount) paid_amount FROM invoice_payments GROUP BY invoice_id) p ON p.invoice_id=i.id WHERE i.budget_id=? AND i.deleted_at IS NULL');$q->execute([$budget['id']]);$s=$q->fetch();$allocated=budgetCentsFromDb($budget['allocated_amount']);$paid=budgetCentsFromDb($s['paid']);$committed=budgetCentsFromDb($s['committed']);$row(['Annual budget',$year,'EUR',budgetDecimal($allocated),budgetDecimal($paid),budgetDecimal(max(0,$committed-$paid)),budgetDecimal($committed),budgetDecimal($allocated-$paid),budgetDecimal($allocated-$committed)]);
  }
}else{
  $row(['Year','Category','Invoice name','Invoice number','Supplier','Invoice date','Amount EUR','Paid EUR','Outstanding EUR','Status','Notes']);
  if($budget){$q=$pdo->prepare('SELECT c.name category,i.name,i.invoice_number,i.supplier,i.invoice_date,i.total_amount,i.description,COALESCE(p.paid_amount,0) paid_amount FROM invoices i JOIN expense_categories c ON c.id=i.category_id LEFT JOIN (SELECT invoice_id,SUM(amount) paid_amount FROM invoice_payments GROUP BY invoice_id) p ON p.invoice_id=i.id WHERE i.budget_id=? AND i.deleted_at IS NULL ORDER BY i.invoice_date,i.id');$q->execute([$budget['id']]);foreach($q as $r){$total=budgetCentsFromDb($r['total_amount']);$paid=budgetCentsFromDb($r['paid_amount']);$row([$year,$r['category'],$r['name'],$r['invoice_number'],$r['supplier'],$r['invoice_date'],budgetDecimal($total),budgetDecimal($paid),budgetDecimal(max(0,$total-$paid)),budgetPaymentStatus($total,$paid),$r['description']]);}}
}
fclose($out);