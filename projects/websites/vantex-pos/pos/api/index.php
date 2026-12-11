<?php
require_once __DIR__.'/_common.php';
$method=$_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$in = json_input();
function need_method($m){ if($_SERVER['REQUEST_METHOD']!==$m) fail('Method not allowed.',405); }

switch($action){
  case 'me':
    $u=user();
    $store=['name'=>setting($pdo,'store_name','VANTEX Demo Store'),'currency'=>setting($pdo,'currency','KES'),'tax_rate'=>(float)setting($pdo,'tax_rate','16'),'receipt_footer'=>setting($pdo,'receipt_footer','Thank you for shopping with us.'),'store_phone'=>setting($pdo,'store_phone',''),'store_email'=>setting($pdo,'store_email',''),'store_address'=>setting($pdo,'store_address','')];
    $schema = table_exists($pdo,'users') && table_exists($pdo,'products') && table_exists($pdo,'sales');
    ok(['authenticated'=>!!$u,'user'=>$u,'store'=>$store,'schema_ready'=>$schema,'app'=>['name'=>POS_NAME,'tagline'=>POS_TAGLINE]]);
    break;

  case 'login':
    need_method('POST'); body_csrf();
    if(!table_exists($pdo,'users')) fail('Database tables are missing. Import pos/schema.sql in phpMyAdmin first.',503,['code'=>'schema_missing']);
    $username=strv($in['username']??'',60); $password=(string)($in['password']??'');
    $ip=substr($_SERVER['REMOTE_ADDR']??'',0,45); $limitOk=true;
    if(table_exists($pdo,'audit_logs')){ $limit=$pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action='login_failed' AND ip_address=? AND created_at >= (NOW() - INTERVAL 15 MINUTE)"); $limit->execute([$ip]); $limitOk=((int)$limit->fetchColumn()<8); }
    if(!$limitOk) fail('Too many sign-in attempts. Wait 15 minutes and try again.',429);
    $q=$pdo->prepare('SELECT id,full_name,username,password_hash,role,active FROM users WHERE username=? LIMIT 1'); $q->execute([$username]); $u=$q->fetch();
    if($u && (int)$u['active']===1 && password_verify($password, $u['password_hash'])){
      session_regenerate_id(true); $_SESSION['pos_csrf']=bin2hex(random_bytes(32)); $_SESSION['pos_created_at']=time(); $_SESSION['pos_last_activity']=time();
      $_SESSION['pos_user']=['id'=>(int)$u['id'],'name'=>$u['full_name'],'username'=>$u['username'],'role'=>$u['role']];
      try{$pdo->prepare('UPDATE users SET last_login=NOW() WHERE id=?')->execute([$u['id']]);}catch(Throwable $e){}
      audit($pdo,'login','session'); ok(['user'=>$_SESSION['pos_user']]);
    }
    audit($pdo,'login_failed','session',null,['username_attempt'=>substr($username,0,60)]); fail('Invalid username or password.',401);
    break;

  case 'logout':
    need_method('POST'); body_csrf(); if(user()) audit($pdo,'logout','session'); $_SESSION=[]; if(ini_get('session.use_cookies')){$p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path']??'/',$p['domain']??'',$p['secure']??false,$p['httponly']??true);} session_destroy(); ok(); break;

  case 'dashboard':
    require_auth(); ensure_schema($pdo);
    $range=$_GET['range']??'today'; $customFrom=$_GET['from']??date('Y-m-d'); $customTo=$_GET['to']??date('Y-m-d'); $today=date('Y-m-d');
    switch($range){ case 'yesterday': $from=date('Y-m-d',strtotime('-1 day')); $to=$from; $rangeLabel='Yesterday'; break; case '7d': $from=date('Y-m-d',strtotime('-6 days')); $to=$today; $rangeLabel='Last 7 days'; break; case '30d': $from=date('Y-m-d',strtotime('-29 days')); $to=$today; $rangeLabel='Last 30 days'; break; case 'month': $from=date('Y-m-01'); $to=$today; $rangeLabel='This month'; break; case 'custom': $from=$customFrom?:$today; $to=$customTo?:$today; $rangeLabel='Custom range'; break; default: $range='today'; $from=$today; $to=$today; $rangeLabel='Today'; }
    $fromDt=$from.' 00:00:00'; $toDt=$to.' 23:59:59';
    $stats=$pdo->query("SELECT COUNT(*) products,COALESCE(SUM(quantity),0) units,COALESCE(SUM(quantity*cost_price),0) stock_value,COALESCE(SUM(CASE WHEN quantity<=reorder_level THEN 1 ELSE 0 END),0) low_stock FROM products WHERE active=1")->fetch();
    $summaryStmt=$pdo->prepare("SELECT COUNT(*) transactions,COALESCE(SUM(total),0) revenue,COALESCE(SUM(subtotal),0) gross_sales,COALESCE(SUM(discount),0) discounts,COALESCE(SUM(tax),0) tax_total,COALESCE(AVG(total),0) avg_order FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ?"); $summaryStmt->execute([$fromDt,$toDt]); $summary=$summaryStmt->fetch();
    $profitStmt=$pdo->prepare("SELECT COALESCE(SUM(si.quantity*(si.unit_price-si.unit_cost)),0) gross_profit,COALESCE(SUM(si.quantity*si.unit_cost),0) cogs FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ?"); $profitStmt->execute([$fromDt,$toDt]); $profit=$profitStmt->fetch()?:[];
    $summary['gross_profit']=$profit['gross_profit']??0; $summary['net_sales']=max(0,((float)$summary['gross_sales']-(float)$summary['discounts'])); $summary['margin']=((float)$summary['revenue']>0)?round(((float)$summary['gross_profit']/(float)$summary['revenue'])*100,1):0.0;
    $chartStmt=$pdo->prepare("SELECT DATE(created_at) d, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d"); $chartStmt->execute([$fromDt,$toDt]); $chartRows=$chartStmt->fetchAll();
    $map=[]; foreach($chartRows as $r){$map[$r['d']]=(float)$r['total'];} $chartLabels=[];$chartValues=[];$ps=new DateTime($from);$pe=new DateTime($to);$pe->modify('+1 day'); for($d=clone $ps;$d<$pe;$d->modify('+1 day')){$k=$d->format('Y-m-d'); $chartLabels[]=$d->format('d M'); $chartValues[]=$map[$k]??0;} if(count($chartLabels)>31){$chartLabels=array_column($chartRows,'d'); $chartValues=array_map(fn($r)=>(float)$r['total'],$chartRows);} 
    $payStmt=$pdo->prepare("SELECT payment_method, COUNT(*) c, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY payment_method ORDER BY total DESC"); $payStmt->execute([$fromDt,$toDt]); $payRows=$payStmt->fetchAll();
    $topStmt=$pdo->prepare("SELECT si.product_name, SUM(si.quantity) qty, SUM(si.line_total) total FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ? GROUP BY si.product_id, si.product_name, si.sku ORDER BY qty DESC LIMIT 5"); $topStmt->execute([$fromDt,$toDt]); $topProducts=$topStmt->fetchAll();
    $recent=$pdo->query("SELECT s.id,s.receipt_no,s.total,s.payment_method,s.status,s.created_at,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id ORDER BY s.id DESC LIMIT 8")->fetchAll();
    $low=$pdo->query('SELECT id,name,sku,quantity,reorder_level FROM products WHERE active=1 AND quantity<=reorder_level ORDER BY quantity ASC,name ASC LIMIT 8')->fetchAll();
    ok(['range'=>$range,'from'=>$from,'to'=>$to,'range_label'=>$rangeLabel,'stats'=>$stats,'summary'=>$summary,'chart'=>['labels'=>$chartLabels,'values'=>$chartValues],'payments'=>$payRows,'top_products'=>$topProducts,'recent_sales'=>$recent,'low_stock'=>$low,'currency'=>setting($pdo,'currency','KES')]);
    break;

  case 'products':
    require_auth(); ensure_schema($pdo);
    if($method==='GET'){
      $qv=strv($_GET['q']??'',80);
      if($qv!==''){$stmt=$pdo->prepare("SELECT p.*,c.name category FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.active=1 AND (p.name LIKE ? OR p.sku LIKE ? OR IFNULL(p.barcode,'') LIKE ?) ORDER BY p.name LIMIT 300"); $like="%$qv%"; $stmt->execute([$like,$like,$like]); $rows=$stmt->fetchAll();}
      else { $rows=$pdo->query("SELECT p.*,c.name category FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.active=1 ORDER BY p.name LIMIT 500")->fetchAll(); }
      $cats=$pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll(); ok(['products'=>$rows,'categories'=>$cats]);
    }
    if($method==='POST'){
      $u=require_api_role(['admin','manager']); body_csrf();
      $name=strv($in['name']??'',160); $sku=strv($in['sku']??'',60); $barcode=strv($in['barcode']??'',80); $cat=(int)($in['category_id']??0); $price=(float)($in['selling_price']??0); $cost=(float)($in['cost_price']??0); $qty=(int)($in['quantity']??0); $reorder=(int)($in['reorder_level']??5); $unit=strv($in['unit']??'pcs',20)?:'pcs';
      if($name===''||$sku===''||$price<0||$cost<0||$qty<0||$reorder<0) fail('Check product details and numeric values.');
      $pdo->prepare('INSERT INTO products(name,sku,barcode,category_id,cost_price,selling_price,quantity,reorder_level,unit) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$name,$sku,$barcode?:null,$cat?:null,$cost,$price,$qty,$reorder,$unit]);
      $id=(int)$pdo->lastInsertId(); if($qty>0){$pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'opening',?,?,?)")->execute([$id,$u['id'],$qty,$qty,'Opening stock']);}
      audit($pdo,'product_created','product',$id); ok(['id'=>$id]);
    }
    if($method==='PUT'){
      $u=require_api_role(['admin','manager']); body_csrf(); $id=(int)($in['id']??0); $name=strv($in['name']??'',160); $sku=strv($in['sku']??'',60); $barcode=strv($in['barcode']??'',80); $cat=(int)($in['category_id']??0); $price=(float)($in['selling_price']??0); $cost=(float)($in['cost_price']??0); $qty=(int)($in['quantity']??0); $reorder=(int)($in['reorder_level']??5); $unit=strv($in['unit']??'pcs',20)?:'pcs';
      if($id<1||$name===''||$sku===''||$price<0||$cost<0||$qty<0||$reorder<0) fail('Check product details and numeric values.');
      $pdo->beginTransaction(); $lock=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $lock->execute([$id]); $oldQty=$lock->fetchColumn(); if($oldQty===false){$pdo->rollBack(); fail('Product not found.',404);} 
      $pdo->prepare('UPDATE products SET name=?,sku=?,barcode=?,category_id=?,cost_price=?,selling_price=?,quantity=?,reorder_level=?,unit=? WHERE id=?')->execute([$name,$sku,$barcode?:null,$cat?:null,$cost,$price,$qty,$reorder,$unit,$id]);
      $delta=$qty-(int)$oldQty; if($delta!==0){$pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'adjustment',?,?,?)")->execute([$id,$u['id'],$delta,$qty,'Quantity changed while editing product']);}
      audit($pdo,'product_updated','product',$id,['stock_change'=>$delta]); $pdo->commit(); ok();
    }
    fail('Method not allowed.',405);
    break;

  case 'category_save':
    $u=require_api_role(['admin','manager']); need_method('POST'); body_csrf(); $name=strv($in['name']??'',100); if($name==='') fail('Category name is required.'); $pdo->prepare('INSERT IGNORE INTO categories(name) VALUES(?)')->execute([$name]); audit($pdo,'category_saved','category'); ok(); break;

  case 'stock_adjust':
    $u=require_api_role(['admin','manager']); need_method('POST'); body_csrf(); ensure_schema($pdo);
    $pid=(int)($in['product_id']??0); $delta=(int)($in['quantity_change']??0); $note=strv($in['notes']??'',255);
    if($pid<1||$delta===0) fail('Select a product and enter a non-zero quantity change.');
    $pdo->beginTransaction(); $q=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $q->execute([$pid]); $row=$q->fetch(); if(!$row){$pdo->rollBack(); fail('Product not found.',404);} 
    $new=(int)$row['quantity']+$delta; if($new<0){$pdo->rollBack(); fail('Adjustment would make stock negative.');}
    $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$new,$pid]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'adjustment',?,?,?)")->execute([$pid,$u['id'],$delta,$new,$note]);
    audit($pdo,'stock_adjusted','product',$pid,['change'=>$delta,'after'=>$new]); $pdo->commit(); ok(['quantity'=>$new]); break;

  case 'pos_context':
    require_auth(); ensure_schema($pdo);
    $products=$pdo->query("SELECT p.id,p.name,p.sku,p.barcode,p.selling_price,p.quantity,p.reorder_level,p.unit,c.name category FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.active=1 ORDER BY p.name")->fetchAll();
    $categories=$pdo->query("SELECT id,name FROM categories ORDER BY name")->fetchAll();
    $customers=[]; if(table_exists($pdo,'customers')) $customers=$pdo->query("SELECT id,name,phone FROM customers ORDER BY name LIMIT 500")->fetchAll();
    $store=['name'=>setting($pdo,'store_name','VANTEX Demo Store'),'currency'=>setting($pdo,'currency','KES'),'tax_rate'=>(float)setting($pdo,'tax_rate','16')];
    ok(['products'=>$products,'categories'=>$categories,'customers'=>$customers,'store'=>$store]); break;

  case 'checkout':
    $u=require_api_role(['admin','manager','cashier']); need_method('POST'); body_csrf(); ensure_schema($pdo);
    $items=$in['cart'] ?? []; if(!is_array($items)||!count($items)||count($items)>120) fail('Cart is empty or invalid.');
    $discount=max(0,(float)($in['discount']??0)); $paid=max(0,(float)($in['amount_paid']??0));
    $methodPay=in_array($in['payment_method']??'cash',['cash','card','mobile_money','bank_transfer','other'],true)?$in['payment_method']:'cash';
    $paymentRef=strv($in['payment_reference']??'',100); $customerId=(int)($in['customer_id']??0); $note=strv($in['sale_note']??'',255);
    $hasSaleCustomer=column_exists($pdo,'sales','customer_id'); $hasPaymentRef=column_exists($pdo,'sales','payment_reference'); $hasSaleNotes=column_exists($pdo,'sales','notes');
    $pdo->beginTransaction(); $lines=[]; $subtotal=0.0;
    foreach($items as $it){ $pid=(int)($it['id']??0); $qty=(int)($it['qty']??0); if($pid<1||$qty<1){$pdo->rollBack(); fail('Invalid cart item.');}
      $q=$pdo->prepare('SELECT id,name,sku,cost_price,selling_price,quantity FROM products WHERE id=? AND active=1 FOR UPDATE'); $q->execute([$pid]); $p=$q->fetch();
      if(!$p){$pdo->rollBack(); fail('A selected product was not found.');}
      if((int)$p['quantity']<$qty){$pdo->rollBack(); fail('Insufficient stock for '.$p['name'].'.');}
      $line=round(((float)$p['selling_price'])*$qty,2); $subtotal=round($subtotal+$line,2); $lines[]=['p'=>$p,'qty'=>$qty,'line'=>$line]; }
    if($discount>$subtotal){$pdo->rollBack(); fail('Discount cannot exceed subtotal.');}
    $taxRate=(float)setting($pdo,'tax_rate','16'); $tax=round(($subtotal-$discount)*($taxRate/100),2); $total=round($subtotal-$discount+$tax,2);
    if($paid+0.0001 < $total){$pdo->rollBack(); fail('Amount paid is less than total due.');}
    $change=round($paid-$total,2); $receipt='VX-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    $cols=['receipt_no','cashier_id','subtotal','discount','tax','total','amount_paid','change_due','payment_method','status']; $vals=[$receipt,$u['id'],$subtotal,$discount,$tax,$total,$paid,$change,$methodPay,'completed'];
    if($hasSaleCustomer){$cols[]='customer_id'; $vals[]=$customerId?:null;} if($hasPaymentRef){$cols[]='payment_reference'; $vals[]=$paymentRef?:null;} if($hasSaleNotes){$cols[]='notes'; $vals[]=$note?:null;}
    $ph=implode(',',array_fill(0,count($cols),'?')); $pdo->prepare('INSERT INTO sales('.implode(',',$cols).') VALUES('.$ph.')')->execute($vals); $saleId=(int)$pdo->lastInsertId();
    foreach($lines as $line){ $p=$line['p']; $qty=$line['qty']; $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,product_name,sku,quantity,unit_price,unit_cost,line_total) VALUES(?,?,?,?,?,?,?,?)')->execute([$saleId,$p['id'],$p['name'],$p['sku'],$qty,$p['selling_price'],$p['cost_price'],$line['line']]);
      $after=(int)$p['quantity']-$qty; $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$after,$p['id']]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference) VALUES(?,?,'sale',?,?,?)")->execute([$p['id'],$u['id'],-$qty,$after,$receipt]); }
    audit($pdo,'sale_completed','sale',$saleId,['receipt'=>$receipt,'total'=>$total,'method'=>$methodPay]); $pdo->commit();
    ok(['sale_id'=>$saleId,'receipt_no'=>$receipt,'total'=>$total,'change_due'=>$change]);
    break;

  case 'sales':
    require_auth(); ensure_schema($pdo);
    $qv=strv($_GET['q']??'',60); $limit=min(200,max(1,(int)($_GET['limit']??100)));
    if($qv!==''){$stmt=$pdo->prepare("SELECT s.id,s.receipt_no,s.total,s.amount_paid,s.payment_method,s.status,s.created_at,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.receipt_no LIKE ? OR u.full_name LIKE ? ORDER BY s.id DESC LIMIT $limit"); $like="%$qv%"; $stmt->execute([$like,$like]); $rows=$stmt->fetchAll();}
    else {$rows=$pdo->query("SELECT s.id,s.receipt_no,s.total,s.amount_paid,s.payment_method,s.status,s.created_at,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id ORDER BY s.id DESC LIMIT $limit")->fetchAll();}
    ok(['sales'=>$rows]); break;

  case 'receipt':
    require_auth(); ensure_schema($pdo); $id=(int)($_GET['id']??0); if($id<1) fail('Receipt not found.',404);
    $q=$pdo->prepare('SELECT s.*,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.id=?'); $q->execute([$id]); $sale=$q->fetch(); if(!$sale) fail('Receipt not found.',404);
    $iq=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=? ORDER BY id'); $iq->execute([$id]); $items=$iq->fetchAll();
    $customer=null; if(column_exists($pdo,'sales','customer_id') && !empty($sale['customer_id']) && table_exists($pdo,'customers')){ $cq=$pdo->prepare('SELECT * FROM customers WHERE id=?'); $cq->execute([$sale['customer_id']]); $customer=$cq->fetch()?:null; }
    ok(['sale'=>$sale,'items'=>$items,'customer'=>$customer,'store'=>['name'=>setting($pdo,'store_name','VANTEX Demo Store'),'currency'=>setting($pdo,'currency','KES'),'phone'=>setting($pdo,'store_phone',''),'email'=>setting($pdo,'store_email',''),'address'=>setting($pdo,'store_address',''),'footer'=>setting($pdo,'receipt_footer','Thank you for shopping with us.')] ]); break;

  case 'sale_void':
    $u=require_api_role(['admin','manager']); need_method('POST'); body_csrf(); ensure_schema($pdo);
    $saleId=(int)($in['sale_id']??0); $reason=strv($in['reason']??'',255); if($saleId<1||$reason==='') fail('A sale and reason are required.');
    $pdo->beginTransaction(); $q=$pdo->prepare("SELECT id,receipt_no,status FROM sales WHERE id=? FOR UPDATE"); $q->execute([$saleId]); $sale=$q->fetch(); if(!$sale||$sale['status']!=='completed'){ $pdo->rollBack(); fail('Only a completed sale can be voided once.'); }
    $items=$pdo->prepare('SELECT product_id,quantity FROM sale_items WHERE sale_id=?'); $items->execute([$saleId]);
    foreach($items->fetchAll() as $item){ $lock=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $lock->execute([$item['product_id']]); $current=$lock->fetchColumn(); if($current===false){$pdo->rollBack(); fail('A product from this sale no longer exists.');} $new=(int)$current+(int)$item['quantity']; $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$new,$item['product_id']]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference,notes) VALUES(?,?,'return',?,?,?,?)")->execute([$item['product_id'],$u['id'],$item['quantity'],$new,$sale['receipt_no'],'Voided sale: '.$reason]); }
    $pdo->prepare("UPDATE sales SET status='voided' WHERE id=?")->execute([$saleId]); audit($pdo,'sale_voided','sale',$saleId,['receipt'=>$sale['receipt_no'],'reason'=>$reason]); $pdo->commit(); ok(); break;

  case 'customers':
    require_auth(); if(!table_exists($pdo,'customers')) ok(['customers'=>[],'available'=>false]);
    if($method==='GET'){ $rows=$pdo->query('SELECT * FROM customers ORDER BY id DESC LIMIT 300')->fetchAll(); ok(['customers'=>$rows,'available'=>true]); }
    if($method==='POST'){ require_api_role(['admin','manager','cashier']); body_csrf(); $name=strv($in['name']??'',160); if($name==='') fail('Customer name is required.'); $pdo->prepare('INSERT INTO customers(name,phone,email,notes) VALUES(?,?,?,?)')->execute([$name,strv($in['phone']??'',40),strv($in['email']??'',160),strv($in['notes']??'',255)]); audit($pdo,'customer_created','customer',(int)$pdo->lastInsertId()); ok(); }
    fail('Method not allowed.',405); break;

  case 'suppliers':
    require_auth(); ensure_schema($pdo);
    if($method==='GET'){ $rows=table_exists($pdo,'suppliers')?$pdo->query('SELECT * FROM suppliers ORDER BY name')->fetchAll():[]; ok(['suppliers'=>$rows]); }
    if($method==='POST'){ require_api_role(['admin','manager']); body_csrf(); $name=strv($in['name']??'',140); if($name==='') fail('Supplier name is required.'); $pdo->prepare('INSERT INTO suppliers(name,contact_name,phone,email,address) VALUES(?,?,?,?,?)')->execute([$name,strv($in['contact_name']??'',140),strv($in['phone']??'',40),strv($in['email']??'',160),strv($in['address']??'',255)]); audit($pdo,'supplier_created','supplier',(int)$pdo->lastInsertId()); ok(); }
    fail('Method not allowed.',405); break;

  case 'purchases':
    require_auth(); ensure_schema($pdo);
    if($method==='GET'){ $rows=table_exists($pdo,'purchases')?$pdo->query("SELECT p.*,s.name supplier_name,u.full_name created_by_name FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id LEFT JOIN users u ON u.id=p.created_by ORDER BY p.id DESC LIMIT 100")->fetchAll():[]; ok(['purchases'=>$rows]); }
    if($method==='POST'){
      $u=require_api_role(['admin','manager']); body_csrf(); $supplier=(int)($in['supplier_id']??0); $pid=(int)($in['product_id']??0); $qty=(int)($in['quantity']??0); $cost=(float)($in['unit_cost']??0); $ref=strv($in['reference_no']??'',60); $notes=strv($in['notes']??'',255);
      if($pid<1||$qty<1||$cost<0) fail('Choose a product and enter valid quantity/cost.'); if($ref==='') $ref='PO-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
      $pdo->beginTransaction(); $q=$pdo->prepare('SELECT id,quantity FROM products WHERE id=? AND active=1 FOR UPDATE'); $q->execute([$pid]); $p=$q->fetch(); if(!$p){$pdo->rollBack(); fail('Selected product is unavailable.');}
      $subtotal=round($qty*$cost,2); $pdo->prepare("INSERT INTO purchases(supplier_id,reference_no,status,subtotal,notes,created_by) VALUES(?,?,'received',?,?,?)")->execute([$supplier?:null,$ref,$subtotal,$notes,$u['id']]);
      $purchaseId=(int)$pdo->lastInsertId(); $pdo->prepare('INSERT INTO purchase_items(purchase_id,product_id,quantity,unit_cost,line_total) VALUES(?,?,?,?,?)')->execute([$purchaseId,$pid,$qty,$cost,$subtotal]);
      $new=(int)$p['quantity']+$qty; $pdo->prepare('UPDATE products SET quantity=?,cost_price=? WHERE id=?')->execute([$new,$cost,$pid]);
      $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference,notes) VALUES(?,?,'purchase',?,?,?,?)")->execute([$pid,$u['id'],$qty,$new,$ref,$notes]);
      audit($pdo,'purchase_received','purchase',$purchaseId,['reference'=>$ref,'product_id'=>$pid,'quantity'=>$qty]); $pdo->commit(); ok(['reference'=>$ref]); }
    fail('Method not allowed.',405); break;

  case 'expenses':
    require_auth(); $hasExpenses=table_exists($pdo,'expenses');
    if($method==='GET'){ if(!$hasExpenses) ok(['expenses'=>[],'total'=>0,'available'=>false]); $from=$_GET['from']??date('Y-m-01'); $to=$_GET['to']??date('Y-m-d'); $ex=$pdo->prepare('SELECT e.*,u.full_name created_by_name FROM expenses e LEFT JOIN users u ON u.id=e.created_by WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC LIMIT 200'); $ex->execute([$from,$to]); $rows=$ex->fetchAll(); $et=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?'); $et->execute([$from,$to]); ok(['expenses'=>$rows,'total'=>(float)$et->fetchColumn(),'available'=>true]); }
    if($method==='POST'){ $u=require_api_role(['admin','manager']); body_csrf(); if(!$hasExpenses) fail('Expenses table not found. Run migration_vantex_upgrade.sql first.',503); $title=strv($in['title']??'',160); $amount=(float)($in['amount']??0); $date=$in['expense_date']??date('Y-m-d'); if($title===''||$amount<=0) fail('Expense title and amount are required.'); $pdo->prepare('INSERT INTO expenses(title,category,amount,expense_date,notes,created_by) VALUES(?,?,?,?,?,?)')->execute([$title,strv($in['category']??'General',100),$amount,$date,strv($in['notes']??'',255),$u['id']]); audit($pdo,'expense_created','expense',(int)$pdo->lastInsertId()); ok(); }
    fail('Method not allowed.',405); break;

  case 'reports':
    require_auth(); ensure_schema($pdo);
    $from=$_GET['from']??date('Y-m-01'); $to=$_GET['to']??date('Y-m-d'); $fromDt=$from.' 00:00:00'; $toDt=$to.' 23:59:59';
    $summaryStmt=$pdo->prepare("SELECT COUNT(*) transactions,COALESCE(SUM(total),0) revenue,COALESCE(SUM(subtotal),0) gross_sales,COALESCE(SUM(discount),0) discounts,COALESCE(SUM(tax),0) tax_total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ?"); $summaryStmt->execute([$fromDt,$toDt]); $summary=$summaryStmt->fetch();
    $profitStmt=$pdo->prepare("SELECT COALESCE(SUM(si.quantity*(si.unit_price-si.unit_cost)),0) gross_profit FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ?"); $profitStmt->execute([$fromDt,$toDt]); $summary['gross_profit']=(float)$profitStmt->fetchColumn();
    $byDay=$pdo->prepare("SELECT DATE(created_at) day, COUNT(*) transactions, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day DESC"); $byDay->execute([$fromDt,$toDt]);
    $top=$pdo->prepare("SELECT si.product_name, SUM(si.quantity) qty, SUM(si.line_total) total FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ? GROUP BY si.product_id,si.product_name,si.sku ORDER BY total DESC LIMIT 10"); $top->execute([$fromDt,$toDt]);
    $pay=$pdo->prepare("SELECT payment_method, COUNT(*) count, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY payment_method ORDER BY total DESC"); $pay->execute([$fromDt,$toDt]);
    ok(['from'=>$from,'to'=>$to,'summary'=>$summary,'by_day'=>$byDay->fetchAll(),'top_products'=>$top->fetchAll(),'payments'=>$pay->fetchAll(),'currency'=>setting($pdo,'currency','KES')]); break;

  case 'settings':
    $u=require_auth();
    if($method==='GET'){ ok(['settings'=>['store_name'=>setting($pdo,'store_name','VANTEX Demo Store'),'currency'=>setting($pdo,'currency','KES'),'tax_rate'=>setting($pdo,'tax_rate','16'),'store_phone'=>setting($pdo,'store_phone',''),'store_email'=>setting($pdo,'store_email',''),'store_address'=>setting($pdo,'store_address',''),'receipt_footer'=>setting($pdo,'receipt_footer','Thank you for shopping with us.')],'schema'=>['customers'=>table_exists($pdo,'customers'),'expenses'=>table_exists($pdo,'expenses'),'sales_customer'=>column_exists($pdo,'sales','customer_id'),'payment_reference'=>column_exists($pdo,'sales','payment_reference'),'sale_notes'=>column_exists($pdo,'sales','notes')]]); }
    if($method==='POST'){ require_api_role(['admin','manager']); body_csrf(); $store=strv($in['store_name']??'VANTEX Demo Store',120); $curr=strtoupper(strv($in['currency']??'KES',10)); $tax=max(0,min(100,(float)($in['tax_rate']??0))); $footer=strv($in['receipt_footer']??'',255); if($store==='') fail('Store name is required.'); foreach(['store_name'=>$store,'currency'=>$curr?:'KES','tax_rate'=>(string)$tax,'receipt_footer'=>$footer,'store_phone'=>strv($in['store_phone']??'',40),'store_email'=>strv($in['store_email']??'',160),'store_address'=>strv($in['store_address']??'',255)] as $k=>$v) set_setting($pdo,$k,$v); audit($pdo,'settings_updated','store_settings',null,['store_name'=>$store]); ok(); }
    fail('Method not allowed.',405); break;

  case 'users':
    $u=require_api_role(['admin']); ensure_schema($pdo);
    if($method==='GET'){ $rows=$pdo->query('SELECT id,full_name,username,role,active,last_login,created_at FROM users ORDER BY role,full_name')->fetchAll(); ok(['users'=>$rows]); }
    if($method==='POST'){ body_csrf(); $name=strv($in['full_name']??'',120); $username=strv($in['username']??'',60); $password=(string)($in['password']??''); $role=in_array($in['role']??'cashier',['admin','manager','cashier'],true)?$in['role']:'cashier'; if($name===''||$username==='') fail('Name and username are required.'); if(strlen($password)<12) fail('Password must be at least 12 characters.'); $pdo->prepare('INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,?)')->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT),$role]); audit($pdo,'user_created','user',(int)$pdo->lastInsertId(),['role'=>$role]); ok(); }
    fail('Method not allowed.',405); break;

  case 'user_toggle':
    $u=require_api_role(['admin']); need_method('POST'); body_csrf(); $target=(int)($in['user_id']??0); if($target<1||$target===(int)$u['id']) fail('You cannot deactivate your own account.');
    $q=$pdo->prepare('SELECT id,role,active FROM users WHERE id=?'); $q->execute([$target]); $targetUser=$q->fetch(); if(!$targetUser) fail('User not found.',404);
    $newActive=(int)$targetUser['active']===1?0:1; if($newActive===0 && $targetUser['role']==='admin'){ $admins=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn(); if($admins<=1) fail('The last active administrator cannot be deactivated.'); }
    $pdo->prepare('UPDATE users SET active=? WHERE id=?')->execute([$newActive,$target]); audit($pdo,$newActive?'user_activated':'user_deactivated','user',$target); ok(['active'=>$newActive]); break;

  default:
    fail('Not found.',404);
}
