<?php
require __DIR__.'/bootstrap.php';
$page=$_GET['page']??'dashboard';
if($page==='logout'){if(user()){audit($pdo,'logout','session');}$_SESSION=[];if(ini_get('session.use_cookies')){$p=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$p['path']??'/',$p['domain']??'',$p['secure']??false,$p['httponly']??true);}session_destroy();header('Location: index.php?page=login');exit;}

$storeName=setting($pdo,'store_name','VANTEX Demo Store');
$currency=setting($pdo,'currency','KES');
$taxRateDefault=(float)setting($pdo,'tax_rate','16');
$receiptFooter=setting($pdo,'receipt_footer','Thank you for shopping with us.');

if($page==='login'){
 $error='';
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $ip=substr($_SERVER['REMOTE_ADDR']??'',0,45);
  $limit=$pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action='login_failed' AND ip_address=? AND created_at >= (NOW() - INTERVAL 15 MINUTE)");
  $limit->execute([$ip]);
  if((int)$limit->fetchColumn()>=8){http_response_code(429);$error='Too many sign-in attempts. Wait 15 minutes and try again.';}
  else {
   $q=$pdo->prepare('SELECT id,full_name,username,password_hash,role,active FROM users WHERE username=? LIMIT 1');
   $q->execute([trim($_POST['username']??'')]);$u=$q->fetch();
   if($u && (int)$u['active']===1 && password_verify((string)($_POST['password']??''), $u['password_hash'])){
    session_regenerate_id(true); $_SESSION['pos_csrf']=bin2hex(random_bytes(32)); $_SESSION['pos_created_at']=time(); $_SESSION['pos_last_activity']=time();
    $_SESSION['pos_user']=['id'=>(int)$u['id'],'name'=>$u['full_name'],'username'=>$u['username'],'role'=>$u['role']];
    $pdo->prepare('UPDATE users SET last_login=NOW() WHERE id=?')->execute([$u['id']]); audit($pdo,'login','session'); go('dashboard');
   }
   audit($pdo,'login_failed','session',null,['username_attempt'=>substr(trim($_POST['username']??''),0,60)]);
   $error='Invalid username or password.';
  }
 }
 ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in | <?=h(POS_NAME)?></title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/app.css"></head>
<body class="auth-shell"><main class="auth-wrap">
  <section class="auth-brand">
    <div class="logo-lockup"><div class="logo-mark">V</div><div><div class="logo-name">VANTEX</div><div class="logo-sub">POINT OF SALE</div></div></div>
    <p class="eyebrow">RETAIL OPERATIONS PLATFORM</p>
    <h1>Sell smarter.<br>Run your store with confidence.</h1>
    <p class="auth-copy">A modern POS and inventory workspace for sales, stock, receipts and business visibility.</p>
    <div class="auth-points"><div><span class="dot"></span>Fast checkout & receipt records</div><div><span class="dot"></span>Live inventory movement tracking</div><div><span class="dot"></span>Secure staff access controls</div></div>
  </section>
  <section class="auth-card">
    <p class="eyebrow">SECURE SIGN IN</p><h2>Welcome back</h2><p class="muted">Sign in to your VANTEX workspace.</p>
    <?php if($error):?><div class="alert danger"><?=h($error)?></div><?php endif?>
    <form method="post" class="stack"><input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <label>Username<input name="username" required autocomplete="username" placeholder="Enter username"></label>
      <label>Password<input type="password" name="password" required autocomplete="current-password" placeholder="Enter password"></label>
      <button class="btn primary full" type="submit">Sign in</button>
    </form>
    <p class="tiny">Protected workspace. Unauthorized access is prohibited.</p>
  </section>
</main></body></html><?php exit; }

require_login();
$me=user(); $role=$me['role'];
$allowed=['dashboard','pos','products','sales','receipt','customers','suppliers','purchases','reports','expenses','settings','users'];
if(!in_array($page,$allowed,true)) $page='dashboard';
$notice=$_SESSION['pos_flash']??null; unset($_SESSION['pos_flash']);
$error=''; 
function can_manage(): bool { return in_array(user()['role']??'', ['admin','manager'], true); }
function can_admin(): bool { return (user()['role']??'')==='admin'; }

$hasCustomers=table_exists($pdo,'customers');
$hasExpenses=table_exists($pdo,'expenses');
$hasSaleCustomer=column_exists($pdo,'sales','customer_id');
$hasPaymentRef=column_exists($pdo,'sales','payment_reference');
$hasSaleNotes=column_exists($pdo,'sales','notes');

try {
  if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf(); $action=$_POST['action']??'';

    if($action==='settings_save'){
      require_role(['admin','manager']);
      $store=trim($_POST['store_name']??'VANTEX Demo Store'); $curr=strtoupper(trim($_POST['currency']??'KES'));
      $tax=max(0,min(100,(float)($_POST['tax_rate']??0))); $footer=trim($_POST['receipt_footer']??'');
      if($store==='') throw new RuntimeException('Store name is required.');
      foreach(['store_name'=>$store,'currency'=>$curr?:'KES','tax_rate'=>(string)$tax,'receipt_footer'=>$footer,'store_phone'=>trim($_POST['store_phone']??''),'store_email'=>trim($_POST['store_email']??''),'store_address'=>trim($_POST['store_address']??'')] as $k=>$v) set_setting($pdo,$k,$v);
      audit($pdo,'settings_updated','store_settings',null,['store_name'=>$store]); flash('success','Settings saved.'); go('settings');
    }

    if($action==='category_save'){
      require_role(['admin','manager']); $name=trim($_POST['name']??''); if($name==='') throw new RuntimeException('Category name is required.');
      $pdo->prepare('INSERT IGNORE INTO categories(name) VALUES(?)')->execute([$name]); audit($pdo,'category_saved','category'); flash('success','Category saved.'); go('products');
    }

    if($action==='product_save'){
      require_role(['admin','manager']);
      $id=(int)($_POST['id']??0); $name=trim($_POST['name']??''); $sku=trim($_POST['sku']??''); $barcode=trim($_POST['barcode']??'');
      $price=(float)($_POST['selling_price']??0); $cost=(float)($_POST['cost_price']??0); $qty=(int)($_POST['quantity']??0); $reorder=(int)($_POST['reorder_level']??5); $cat=(int)($_POST['category_id']??0); $unit=trim($_POST['unit']??'pcs')?:'pcs';
      if($name===''||$sku===''||$price<0||$cost<0||$qty<0||$reorder<0) throw new RuntimeException('Check product details and numeric values.');
      if($id){
        $pdo->beginTransaction(); $lock=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $lock->execute([$id]); $oldQty=$lock->fetchColumn(); if($oldQty===false) throw new RuntimeException('Product not found.');
        $pdo->prepare('UPDATE products SET name=?,sku=?,barcode=?,category_id=?,cost_price=?,selling_price=?,quantity=?,reorder_level=?,unit=? WHERE id=?')->execute([$name,$sku,$barcode?:null,$cat?:null,$cost,$price,$qty,$reorder,$unit,$id]);
        $delta=$qty-(int)$oldQty; if($delta!==0){$pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'adjustment',?,?,?)")->execute([$id,$me['id'],$delta,$qty,'Quantity changed while editing product']);}
        audit($pdo,'product_updated','product',$id,['stock_change'=>$delta]); $pdo->commit(); flash('success','Product updated.');
      } else {
        $pdo->prepare('INSERT INTO products(name,sku,barcode,category_id,cost_price,selling_price,quantity,reorder_level,unit) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$name,$sku,$barcode?:null,$cat?:null,$cost,$price,$qty,$reorder,$unit]);
        $id=(int)$pdo->lastInsertId(); if($qty>0){$pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'opening',?,?,?)")->execute([$id,$me['id'],$qty,$qty,'Opening stock']);}
        audit($pdo,'product_created','product',$id); flash('success','Product created.');
      }
      go('products');
    }

    if($action==='stock_adjust'){
      require_role(['admin','manager']); $pid=(int)($_POST['product_id']??0); $delta=(int)($_POST['quantity_change']??0); $note=trim($_POST['notes']??'');
      if($pid<1||$delta===0) throw new RuntimeException('Select a product and enter a non-zero quantity change.');
      $pdo->beginTransaction(); $q=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $q->execute([$pid]); $row=$q->fetch(); if(!$row) throw new RuntimeException('Product not found.');
      $new=(int)$row['quantity']+$delta; if($new<0) throw new RuntimeException('Adjustment would make stock negative.');
      $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$new,$pid]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,notes) VALUES(?,?,'adjustment',?,?,?)")->execute([$pid,$me['id'],$delta,$new,$note]);
      audit($pdo,'stock_adjusted','product',$pid,['change'=>$delta,'after'=>$new]); $pdo->commit(); flash('success','Stock adjusted.'); go('products');
    }

    if($action==='supplier_save'){
      require_role(['admin','manager']); $name=trim($_POST['name']??''); if($name==='') throw new RuntimeException('Supplier name is required.');
      $pdo->prepare('INSERT INTO suppliers(name,contact_name,phone,email,address) VALUES(?,?,?,?,?)')->execute([$name,trim($_POST['contact_name']??''),trim($_POST['phone']??''),trim($_POST['email']??''),trim($_POST['address']??'')]);
      audit($pdo,'supplier_created','supplier',(int)$pdo->lastInsertId()); flash('success','Supplier added.'); go('suppliers');
    }

    if($action==='purchase_receive'){
      require_role(['admin','manager']); $supplier=(int)($_POST['supplier_id']??0); $pid=(int)($_POST['product_id']??0); $qty=(int)($_POST['quantity']??0); $cost=(float)($_POST['unit_cost']??0); $ref=trim($_POST['reference_no']??''); $notes=trim($_POST['notes']??'');
      if($pid<1||$qty<1||$cost<0) throw new RuntimeException('Choose a product and enter valid quantity/cost.');
      if($ref==='') $ref='PO-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
      $pdo->beginTransaction(); $q=$pdo->prepare('SELECT id,quantity FROM products WHERE id=? AND active=1 FOR UPDATE'); $q->execute([$pid]); $p=$q->fetch(); if(!$p) throw new RuntimeException('Selected product is unavailable.');
      $subtotal=round($qty*$cost,2); $pdo->prepare("INSERT INTO purchases(supplier_id,reference_no,status,subtotal,notes,created_by) VALUES(?,?,'received',?,?,?)")->execute([$supplier?:null,$ref,$subtotal,$notes,$me['id']]);
      $purchaseId=(int)$pdo->lastInsertId(); $pdo->prepare('INSERT INTO purchase_items(purchase_id,product_id,quantity,unit_cost,line_total) VALUES(?,?,?,?,?)')->execute([$purchaseId,$pid,$qty,$cost,$subtotal]);
      $new=(int)$p['quantity']+$qty; $pdo->prepare('UPDATE products SET quantity=?,cost_price=? WHERE id=?')->execute([$new,$cost,$pid]);
      $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference,notes) VALUES(?,?,'purchase',?,?,?,?)")->execute([$pid,$me['id'],$qty,$new,$ref,$notes]);
      audit($pdo,'purchase_received','purchase',$purchaseId,['reference'=>$ref,'product_id'=>$pid,'quantity'=>$qty]); $pdo->commit(); flash('success','Purchase received and stock updated.'); go('purchases');
    }

    if($action==='customer_save'){
      require_role(['admin','manager','cashier']); if(!$hasCustomers) throw new RuntimeException('Customers table not found. Run migration_vantex_upgrade.sql first.');
      $name=trim($_POST['name']??''); if($name==='') throw new RuntimeException('Customer name is required.');
      $pdo->prepare('INSERT INTO customers(name,phone,email,notes) VALUES(?,?,?,?)')->execute([$name,trim($_POST['phone']??''),trim($_POST['email']??''),trim($_POST['notes']??'')]);
      audit($pdo,'customer_created','customer',(int)$pdo->lastInsertId()); flash('success','Customer saved.'); go('customers');
    }

    if($action==='expense_save'){
      require_role(['admin','manager']); if(!$hasExpenses) throw new RuntimeException('Expenses table not found. Run migration_vantex_upgrade.sql first.');
      $title=trim($_POST['title']??''); $amount=(float)($_POST['amount']??0); $date=$_POST['expense_date']??date('Y-m-d');
      if($title===''||$amount<=0) throw new RuntimeException('Expense title and amount are required.');
      $pdo->prepare('INSERT INTO expenses(title,category,amount,expense_date,notes,created_by) VALUES(?,?,?,?,?,?)')->execute([$title,trim($_POST['category']??'General'),$amount,$date,trim($_POST['notes']??''),$me['id']]);
      audit($pdo,'expense_created','expense',(int)$pdo->lastInsertId()); flash('success','Expense recorded.'); go('expenses');
    }

    if($action==='checkout'){
      require_role(['admin','manager','cashier']);
      $items=json_decode((string)($_POST['cart']??'[]'),true); if(!is_array($items)||!count($items)||count($items)>120) throw new RuntimeException('Cart is empty or invalid.');
      $discount=max(0,(float)($_POST['discount']??0)); $paid=max(0,(float)($_POST['amount_paid']??0));
      $method=in_array($_POST['payment_method']??'cash',['cash','card','mobile_money','bank_transfer','other'],true)?$_POST['payment_method']:'cash';
      $paymentRef=trim($_POST['payment_reference']??''); $customerId=(int)($_POST['customer_id']??0); $note=trim($_POST['sale_note']??'');
      $pdo->beginTransaction(); $lines=[]; $subtotal=0.0;
      foreach($items as $it){ $pid=(int)($it['id']??0); $qty=(int)($it['qty']??0); if($pid<1||$qty<1) throw new RuntimeException('Invalid cart item.');
        $q=$pdo->prepare('SELECT id,name,sku,cost_price,selling_price,quantity FROM products WHERE id=? AND active=1 FOR UPDATE'); $q->execute([$pid]); $p=$q->fetch();
        if(!$p) throw new RuntimeException('A selected product was not found.'); if((int)$p['quantity']<$qty) throw new RuntimeException('Insufficient stock for '.$p['name'].'.');
        $line=round(((float)$p['selling_price'])*$qty,2); $subtotal=round($subtotal+$line,2); $lines[]=['p'=>$p,'qty'=>$qty,'line'=>$line]; }
      if($discount>$subtotal) throw new RuntimeException('Discount cannot exceed subtotal.');
      $taxRate=(float)setting($pdo,'tax_rate',(string)$taxRateDefault); $tax=round(($subtotal-$discount)*($taxRate/100),2); $total=round($subtotal-$discount+$tax,2);
      if($paid+0.0001 < $total) throw new RuntimeException('Amount paid is less than total due.'); $change=round($paid-$total,2);
      $receipt='VX-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
      $cols=['receipt_no','cashier_id','subtotal','discount','tax','total','amount_paid','change_due','payment_method','status']; $vals=[$receipt,$me['id'],$subtotal,$discount,$tax,$total,$paid,$change,$method,'completed'];
      if($hasSaleCustomer){$cols[]='customer_id'; $vals[]=$customerId?:null;} if($hasPaymentRef){$cols[]='payment_reference'; $vals[]=$paymentRef?:null;} if($hasSaleNotes){$cols[]='notes'; $vals[]=$note?:null;}
      $ph=implode(',',array_fill(0,count($cols),'?')); $pdo->prepare('INSERT INTO sales('.implode(',',$cols).') VALUES('.$ph.')')->execute($vals); $saleId=(int)$pdo->lastInsertId();
      foreach($lines as $line){ $p=$line['p']; $qty=$line['qty']; $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,product_name,sku,quantity,unit_price,unit_cost,line_total) VALUES(?,?,?,?,?,?,?,?)')->execute([$saleId,$p['id'],$p['name'],$p['sku'],$qty,$p['selling_price'],$p['cost_price'],$line['line']]);
        $after=(int)$p['quantity']-$qty; $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$after,$p['id']]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference) VALUES(?,?,'sale',?,?,?)")->execute([$p['id'],$me['id'],-$qty,$after,$receipt]); }
      audit($pdo,'sale_completed','sale',$saleId,['receipt'=>$receipt,'total'=>$total,'method'=>$method]); $pdo->commit(); $_SESSION['last_receipt']=$saleId; flash('success','Sale completed. Receipt '.$receipt.'.'); go('receipt',['id'=>$saleId]);
    }

    if($action==='sale_void'){
      require_role(['admin','manager']); $saleId=(int)($_POST['sale_id']??0); $reason=trim($_POST['reason']??''); if($saleId<1||$reason==='') throw new RuntimeException('A sale and reason are required.');
      $pdo->beginTransaction(); $q=$pdo->prepare("SELECT id,receipt_no,status FROM sales WHERE id=? FOR UPDATE"); $q->execute([$saleId]); $sale=$q->fetch(); if(!$sale||$sale['status']!=='completed') throw new RuntimeException('Only a completed sale can be voided once.');
      $items=$pdo->prepare('SELECT product_id,quantity FROM sale_items WHERE sale_id=?'); $items->execute([$saleId]);
      foreach($items->fetchAll() as $item){ $lock=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE'); $lock->execute([$item['product_id']]); $current=$lock->fetchColumn(); if($current===false) throw new RuntimeException('A product from this sale no longer exists.'); $new=(int)$current+(int)$item['quantity']; $pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$new,$item['product_id']]); $pdo->prepare("INSERT INTO stock_movements(product_id,user_id,movement_type,quantity_change,quantity_after,reference,notes) VALUES(?,?,'return',?,?,?,?)")->execute([$item['product_id'],$me['id'],$item['quantity'],$new,$sale['receipt_no'],'Voided sale: '.$reason]); }
      $pdo->prepare("UPDATE sales SET status='voided' WHERE id=?")->execute([$saleId]); audit($pdo,'sale_voided','sale',$saleId,['receipt'=>$sale['receipt_no'],'reason'=>$reason]); $pdo->commit(); flash('success','Sale voided and stock restored.'); go('sales');
    }

    if($action==='user_save'){
      require_role(['admin']); $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $password=(string)($_POST['password']??''); $r=$_POST['role']??'cashier';
      if($name===''||$username==='') throw new RuntimeException('Name and username are required.'); if(!in_array($r,['admin','manager','cashier'],true)) throw new RuntimeException('Invalid role.'); if(strlen($password)<12) throw new RuntimeException('Password must be at least 12 characters.');
      $pdo->prepare('INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,?)')->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT),$r]); audit($pdo,'user_created','user',(int)$pdo->lastInsertId(),['role'=>$r]); flash('success','User account created.'); go('users');
    }
    if($action==='user_toggle'){
      require_role(['admin']); $target=(int)($_POST['user_id']??0); if($target<1||$target===(int)$me['id']) throw new RuntimeException('You cannot deactivate your own account.');
      $q=$pdo->prepare('SELECT id,role,active FROM users WHERE id=?'); $q->execute([$target]); $targetUser=$q->fetch(); if(!$targetUser) throw new RuntimeException('User not found.');
      $newActive=(int)$targetUser['active']===1?0:1; if($newActive===0 && $targetUser['role']==='admin'){ $admins=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn(); if($admins<=1) throw new RuntimeException('The last active administrator cannot be deactivated.'); }
      $pdo->prepare('UPDATE users SET active=? WHERE id=?')->execute([$newActive,$target]); audit($pdo,$newActive?'user_activated':'user_deactivated','user',$target); flash('success',$newActive?'User activated.':'User deactivated.'); go('users');
    }
  }
} catch(Throwable $e){ if($pdo->inTransaction()) $pdo->rollBack(); error_log('[VANTEX POS] '.$e->getMessage()); $error=($e instanceof PDOException)?'Could not complete that action. Please check the data and try again.':$e->getMessage(); }

$range=$_GET['range']??'today'; $customFrom=$_GET['from']??date('Y-m-d'); $customTo=$_GET['to']??date('Y-m-d'); $today=date('Y-m-d');
switch($range){ case 'yesterday': $from=date('Y-m-d',strtotime('-1 day')); $to=$from; $rangeLabel='Yesterday'; break; case '7d': $from=date('Y-m-d',strtotime('-6 days')); $to=$today; $rangeLabel='Last 7 days'; break; case '30d': $from=date('Y-m-d',strtotime('-29 days')); $to=$today; $rangeLabel='Last 30 days'; break; case 'month': $from=date('Y-m-01'); $to=$today; $rangeLabel='This month'; break; case 'custom': $from=$customFrom; $to=$customTo; $rangeLabel='Custom range'; break; default: $range='today'; $from=$today; $to=$today; $rangeLabel='Today'; }
$fromDt=$from.' 00:00:00'; $toDt=$to.' 23:59:59';

$stats=$pdo->query("SELECT COUNT(*) products,COALESCE(SUM(quantity),0) units,COALESCE(SUM(quantity*cost_price),0) stock_value,COALESCE(SUM(CASE WHEN quantity<=reorder_level THEN 1 ELSE 0 END),0) low_stock FROM products WHERE active=1")->fetch();
$summaryStmt=$pdo->prepare("SELECT COUNT(*) transactions,COALESCE(SUM(total),0) revenue,COALESCE(SUM(subtotal),0) gross_sales,COALESCE(SUM(discount),0) discounts,COALESCE(SUM(tax),0) tax_total,COALESCE(AVG(total),0) avg_order FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ?"); $summaryStmt->execute([$fromDt,$toDt]); $summary=$summaryStmt->fetch();
$profitStmt=$pdo->prepare("SELECT COALESCE(SUM(si.quantity*(si.unit_price-si.unit_cost)),0) gross_profit,COALESCE(SUM(si.quantity*si.unit_cost),0) cogs FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ?"); $profitStmt->execute([$fromDt,$toDt]); $profit=$profitStmt->fetch();
$summary['gross_profit']=$profit['gross_profit']??0; $summary['net_sales']=max(0,((float)$summary['gross_sales']-(float)$summary['discounts'])); $summary['margin']=((float)$summary['revenue']>0)?round(((float)$summary['gross_profit']/(float)$summary['revenue'])*100,1):0.0;
$chartStmt=$pdo->prepare("SELECT DATE(created_at) d, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d"); $chartStmt->execute([$fromDt,$toDt]); $chartRows=$chartStmt->fetchAll();
$map=[]; foreach($chartRows as $r){$map[$r['d']]=(float)$r['total'];} $chartLabels=[]; $chartValues=[]; $periodStart=new DateTime($from); $periodEnd=new DateTime($to); $periodEnd->modify('+1 day'); for($d=clone $periodStart;$d<$periodEnd;$d->modify('+1 day')){$k=$d->format('Y-m-d'); $chartLabels[]=$d->format('d M'); $chartValues[]=$map[$k]??0;} if(count($chartLabels)>31){$chartLabels=array_column($chartRows,'d'); $chartValues=array_map(fn($r)=>(float)$r['total'],$chartRows);}
$payStmt=$pdo->prepare("SELECT payment_method, COUNT(*) c, COALESCE(SUM(total),0) total FROM sales WHERE status='completed' AND created_at BETWEEN ? AND ? GROUP BY payment_method ORDER BY total DESC"); $payStmt->execute([$fromDt,$toDt]); $payRows=$payStmt->fetchAll();
$topStmt=$pdo->prepare("SELECT si.product_name, SUM(si.quantity) qty, SUM(si.line_total) total FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.status='completed' AND s.created_at BETWEEN ? AND ? GROUP BY si.product_id, si.product_name, si.sku ORDER BY qty DESC LIMIT 5"); $topStmt->execute([$fromDt,$toDt]); $topProducts=$topStmt->fetchAll();

$products=$pdo->query('SELECT p.*,c.name category FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.active=1 ORDER BY p.name')->fetchAll();
$categories=$pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll();
$suppliers=$pdo->query('SELECT * FROM suppliers ORDER BY name')->fetchAll();
$low=$pdo->query('SELECT name,sku,quantity,reorder_level FROM products WHERE active=1 AND quantity<=reorder_level ORDER BY quantity ASC,name ASC LIMIT 8')->fetchAll();
$recent=$pdo->query("SELECT s.*,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id ORDER BY s.id DESC LIMIT 50")->fetchAll();
$customers=[]; $customerCount=0; if($hasCustomers){$customers=$pdo->query('SELECT * FROM customers ORDER BY id DESC LIMIT 100')->fetchAll(); $customerCount=(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();}
$expenses=[]; $expenseTotal=0.0; if($hasExpenses){$ex=$pdo->prepare('SELECT e.*,u.full_name created_by_name FROM expenses e LEFT JOIN users u ON u.id=e.created_by WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC LIMIT 100'); $ex->execute([$from,$to]); $expenses=$ex->fetchAll(); $et=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?'); $et->execute([$from,$to]); $expenseTotal=(float)$et->fetchColumn();}
$editProduct=null; if($page==='products' && isset($_GET['edit'])){$eq=$pdo->prepare('SELECT * FROM products WHERE id=? AND active=1'); $eq->execute([(int)$_GET['edit']]); $editProduct=$eq->fetch()?:null;}
$receiptSale=null; $receiptItems=[]; $receiptCustomer=null; if($page==='receipt'){$receiptId=(int)($_GET['id']??($_SESSION['last_receipt']??0)); $rq=$pdo->prepare('SELECT s.*,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id WHERE s.id=?'); $rq->execute([$receiptId]); $receiptSale=$rq->fetch(); if($receiptSale){$iq=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=? ORDER BY id'); $iq->execute([$receiptId]); $receiptItems=$iq->fetchAll(); if($hasCustomers && $hasSaleCustomer && !empty($receiptSale['customer_id'])){$cq=$pdo->prepare('SELECT * FROM customers WHERE id=?'); $cq->execute([$receiptSale['customer_id']]); $receiptCustomer=$cq->fetch()?:null;}}}
$allSales=$pdo->query("SELECT s.*,u.full_name cashier FROM sales s LEFT JOIN users u ON u.id=s.cashier_id ORDER BY s.id DESC LIMIT 100")->fetchAll();
$team=[]; if(can_admin()) $team=$pdo->query('SELECT id,full_name,username,role,active,last_login,created_at FROM users ORDER BY role,full_name')->fetchAll();

$nav=[['dashboard','Overview','home'],['pos','Point of Sale','cart'],['products','Products','box'],['sales','Sales','receipt'],['customers','Customers','users'],['suppliers','Suppliers','truck'],['purchases','Purchases','inbox'],['reports','Reports','chart'],['expenses','Expenses','wallet'],['settings','Settings','settings']];
if(can_admin()) $nav[]=['users','Team','shield'];
$titles=[]; foreach($nav as $n) $titles[$n[0]]=$n[1]; $titles['receipt']='Receipt'; $title=$titles[$page]??'VANTEX POS';
function icon($name){$icons=[
'home'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>',
'cart'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/><path d="M3 4h2l2.1 10.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 2-1.6L20 7H7"/></svg>',
'box'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m3 7 9-4 9 4-9 4-9-4Z"/><path d="m3 7 9 4 9-4"/><path d="M3 7v10l9 4 9-4V7"/></svg>',
'receipt'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3h10v18l-2-1-3 1-3-1-2 1V3Z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
'users'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
'truck'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7h11v8H3zM14 10h4l3 3v2h-7v-5Z"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="17.5" cy="18" r="1.5"/></svg>',
'inbox'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5 7l1.5-3h11L19 7l3 5v5a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-5l3-5Z"/></svg>',
'chart'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3v18h18"/><path d="m7 16 4-6 4 3 5-8"/></svg>',
'wallet'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12V8a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-1"/><path d="M16 12h6v4h-6a2 2 0 1 1 0-4Z"/></svg>',
'settings'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/><path d="M19.4 15a1 1 0 0 0 .2 1.8l.1.1a2 2 0 0 1-2.8 2.8l-.1-.1a1 1 0 0 0-1.8.2 1 1 0 0 0-.2.6V21a2 2 0 0 1-4 0v-.1a1 1 0 0 0-1.8-.2 1 1 0 0 0-1.8-.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1 1 0 0 0-.2-1.8 1 1 0 0 0-.6-.2H3a2 2 0 0 1 0-4h.1a1 1 0 0 0 .2-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1 1 0 0 0 1.8-.2 1 1 0 0 0 .2-.6V3a2 2 0 0 1 4 0v.1a1 1 0 0 0 1.8.2 1 1 0 0 0 1.8.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1 1 0 0 0 .2 1.8 1 1 0 0 0 .6.2H21a2 2 0 0 1 0 4h-.1a1 1 0 0 0-.5.2Z"/></svg>',
'shield'=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3 20 6v6c0 5-3.5 7.5-8 9-4.5-1.5-8-4-8-9V6l8-3Z"/><path d="m9 12 2 2 4-5"/></svg>',
]; return $icons[$name]??'';}

function page_url(string $p, array $extra=[]): string { return 'index.php?'.http_build_query(['page'=>$p]+$extra); }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?=h($title)?> | <?=h(POS_NAME)?></title>
  <meta name="theme-color" content="#0a6f5a">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="brand"><div class="logo-mark">V</div><div class="brand-text"><strong>VANTEX</strong><span>Point of Sale</span></div></div>
    <div class="nav-group"><div class="nav-label">WORKSPACE</div><nav class="nav">
      <?php foreach($nav as $n): if($n[0]==='users' && !can_admin()) continue; ?>
        <a class="nav-link <?=$page===$n[0]?'active':''?>" href="<?=h(page_url($n[0]))?>"><span class="nav-ic"><?=icon($n[2])?></span><span><?=h($n[1])?></span></a>
      <?php endforeach; ?>
    </nav></div>
    <div class="sidebar-foot"><div class="store-mini"><div class="store-mini-name"><?=h($storeName)?></div><div class="muted tiny"><?=h($currency)?> • <?=h(ucfirst($role))?></div></div></div>
  </aside>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left"><button class="mobile-nav-toggle" id="mobileNavToggle" type="button" aria-label="Open menu"><span></span><span></span></button><div><div class="page-kicker"><?=h(POS_NAME)?></div><div class="page-title-sm"><?=h($title)?></div></div></div>
      <div class="topbar-right"><div class="topbar-date"><?=h(date('D, d M Y'))?></div><div class="user-chip"><div class="avatar"><?=h(strtoupper(substr($me['name'],0,1)))?></div><div class="user-meta"><strong><?=h($me['name'])?></strong><span><?=h(ucfirst($role))?></span></div><a class="btn ghost small" href="index.php?page=logout">Sign out</a></div></div>
    </header>
    <main class="content">
      <?php if($notice):?><div class="alert success"><?=h($notice['message'])?></div><?php endif; ?>
      <?php if($error):?><div class="alert danger"><?=h($error)?></div><?php endif; ?>

<?php if($page==='dashboard'): ?>
      <div class="page-head"><div><p class="eyebrow">BUSINESS OVERVIEW</p><h1>Good <?=h(date('H')<12?'morning':(date('H')<17?'afternoon':'evening'))?>, <?=h(explode(' ',$me['name'])[0])?>.</h1><p class="muted">Track sales, inventory and store performance at a glance.</p></div>
        <div class="page-actions"><form method="get" class="filters"><input type="hidden" name="page" value="dashboard"><select name="range" onchange="this.form.submit()"><option value="today" <?=$range==='today'?'selected':''?>>Today</option><option value="yesterday" <?=$range==='yesterday'?'selected':''?>>Yesterday</option><option value="7d" <?=$range==='7d'?'selected':''?>>Last 7 days</option><option value="30d" <?=$range==='30d'?'selected':''?>>Last 30 days</option><option value="month" <?=$range==='month'?'selected':''?>>This month</option><option value="custom" <?=$range==='custom'?'selected':''?>>Custom</option></select><?php if($range==='custom'): ?><input type="date" name="from" value="<?=h($from)?>"><input type="date" name="to" value="<?=h($to)?>"><button class="btn secondary" type="submit">Apply</button><?php endif; ?></form><a class="btn primary" href="index.php?page=pos">New sale</a></div></div>
      <div class="stats-grid">
        <div class="stat-card"><div class="stat-label">Gross sales</div><div class="stat-value"><?=h(money($pdo,$summary['gross_sales']))?></div><div class="stat-note"><?=h($rangeLabel)?></div></div>
        <div class="stat-card"><div class="stat-label">Net sales</div><div class="stat-value"><?=h(money($pdo,$summary['net_sales']))?></div><div class="stat-note">After discounts</div></div>
        <div class="stat-card"><div class="stat-label">Transactions</div><div class="stat-value"><?=number_format((int)$summary['transactions'])?></div><div class="stat-note">Completed sales</div></div>
        <div class="stat-card"><div class="stat-label">Average order</div><div class="stat-value"><?=h(money($pdo,$summary['avg_order']))?></div><div class="stat-note">Per transaction</div></div>
        <div class="stat-card"><div class="stat-label">Gross profit</div><div class="stat-value"><?=h(money($pdo,$summary['gross_profit']))?></div><div class="stat-note"><?=h((string)$summary['margin'])?>% margin</div></div>
        <div class="stat-card"><div class="stat-label">Inventory value</div><div class="stat-value"><?=h(money($pdo,$stats['stock_value']))?></div><div class="stat-note"><?=number_format((int)$stats['units'])?> units in stock</div></div>
      </div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Sales performance</h2><p class="muted">Revenue over selected period</p></div></div><div class="chart-wrap"><canvas id="salesChart" height="120"></canvas></div></section>
        <section class="panel"><div class="panel-head"><div><h2>Payment mix</h2><p class="muted">Completed sales by method</p></div></div><div class="pay-list">
          <?php foreach($payRows as $pr): $pct=((float)$summary['revenue']>0)?round(((float)$pr['total']/(float)$summary['revenue'])*100):0; ?>
            <div class="pay-row"><div class="pay-row-top"><span><?=h(ucwords(str_replace('_',' ',$pr['payment_method'])))?></span><strong><?=h(money($pdo,$pr['total']))?></strong></div><div class="bar"><div style="width:<?=$pct?>%"></div></div><div class="muted tiny"><?=$pr['c']?> transactions • <?=$pct?>%</div></div>
          <?php endforeach; if(!$payRows): ?><div class="empty">No completed sales in this period.</div><?php endif; ?>
        </div></section>
      </div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Recent transactions</h2><p class="muted">Latest sales activity</p></div><a class="link" href="index.php?page=sales">View all</a></div><div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Cashier</th><th>Method</th><th>Total</th><th>Status</th></tr></thead><tbody>
          <?php foreach(array_slice($recent,0,8) as $s): ?><tr><td><a class="link" href="index.php?page=receipt&id=<?=$s['id']?>"><?=h($s['receipt_no'])?></a></td><td><?=h($s['cashier']??'—')?></td><td><?=h(ucwords(str_replace('_',' ',$s['payment_method'])))?></td><td><?=h(money($pdo,$s['total']))?></td><td><span class="pill <?=$s['status']==='completed'?'ok':'muted-pill'?>"><?=h(ucfirst($s['status']))?></span></td></tr><?php endforeach; if(!$recent): ?><tr><td colspan="5" class="empty">No sales yet.</td></tr><?php endif; ?>
        </tbody></table></div></section>
        <section class="panel"><div class="panel-head"><div><h2>Stock attention</h2><p class="muted">Products at or below reorder level</p></div><span class="pill warn"><?=count($low)?> items</span></div><div class="list">
          <?php foreach($low as $p): ?><div class="list-row"><div><strong><?=h($p['name'])?></strong><div class="muted tiny"><?=h($p['sku'])?> • Reorder at <?=$p['reorder_level']?></div></div><div class="right"><span class="pill danger"><?=$p['quantity']?> left</span></div></div><?php endforeach; if(!$low): ?><div class="empty">All stocked items are above reorder level.</div><?php endif; ?>
        </div></section>
      </div>
      <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
      <script>(function(){const el=document.getElementById('salesChart'); if(!el||!window.Chart) return; new Chart(el,{type:'line',data:{labels:<?=json_encode($chartLabels)?>,datasets:[{label:'Revenue',data:<?=json_encode($chartValues)?>,borderColor:'#0a6f5a',backgroundColor:'rgba(10,111,90,.08)',fill:true,tension:.35,pointRadius:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false}},y:{ticks:{callback:v=>'<?=h($currency)?> '+v}}}}});})();</script>
<?php elseif($page==='pos'): ?>
      <div class="page-head"><div><p class="eyebrow">CHECKOUT</p><h1>Point of Sale</h1><p class="muted">Search products, build cart, record payment and issue receipt.</p></div></div>
      <div class="pos-layout">
        <section class="panel">
          <div class="panel-head"><div><h2>Products</h2><p class="muted">Tap a product to add it to cart</p></div><div class="search-wrap"><input id="posSearch" class="input" placeholder="Search name, SKU, barcode"></div></div>
          <div class="product-grid" id="productGrid">
            <?php foreach($products as $p): $oos=((int)$p['quantity']<=0); ?>
              <button type="button" class="product-tile <?=$oos?'oos':''?>" data-id="<?=$p['id']?>" data-name="<?=h($p['name'])?>" data-price="<?=$p['selling_price']?>" data-stock="<?=$p['quantity']?>" data-sku="<?=h($p['sku'])?>" data-search="<?=h(strtolower($p['name'].' '.$p['sku'].' '.($p['barcode']??'')))?>">
                <div class="tile-top"><span class="tile-sku"><?=h($p['sku'])?></span><?php if($oos):?><span class="pill danger">Out of stock</span><?php elseif((int)$p['quantity']<=(int)$p['reorder_level']):?><span class="pill warn">Low</span><?php endif; ?></div>
                <div class="tile-name"><?=h($p['name'])?></div>
                <div class="tile-bottom"><strong><?=h(money($pdo,$p['selling_price']))?></strong><span class="muted tiny"><?=$p['quantity']?> available</span></div>
              </button>
            <?php endforeach; if(!$products): ?><div class="empty">No active products. Add products first.</div><?php endif; ?>
          </div>
        </section>
        <aside class="panel cart-panel">
          <div class="panel-head"><div><h2>Current sale</h2><p class="muted">Review items before completing payment</p></div><button type="button" class="btn ghost small" id="clearCart">Clear</button></div>
          <div id="cartLines" class="cart-lines"><div class="empty">No items added yet.</div></div>
          <div class="cart-form">
            <label>Customer<?php if($hasCustomers): ?><select id="customerId"><option value="">Walk-in customer</option><?php foreach($customers as $c): ?><option value="<?=$c['id']?>"><?=h($c['name'])?><?=($c['phone']?' ('.h($c['phone']).')':'')?></option><?php endforeach; ?></select><?php else: ?><input disabled placeholder="Run migration to enable customers"><?php endif; ?></label>
            <div class="form-row"><label>Discount (<?=$currency?>)<input id="discount" type="number" min="0" step="0.01" value="0"></label><label>Tax rate (%)<input id="taxRate" type="number" min="0" step="0.01" value="<?=h((string)$taxRateDefault)?>" readonly></label></div>
            <label>Payment method<select id="method"><option value="cash">Cash</option><option value="mobile_money">M-Pesa / Mobile money</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option><option value="other">Other</option></select></label>
            <label>Payment reference (optional)<input id="paymentReference" placeholder="M-Pesa code / card ref"></label>
            <label>Amount received (<?=$currency?>)<input id="paid" type="number" min="0" step="0.01" value="0"></label>
            <label>Sale note (optional)<input id="saleNote" maxlength="255" placeholder="Note for this sale"></label>
          </div>
          <div class="totals" id="totals"></div>
          <div id="changePreview" class="change-preview"></div>
          <button type="button" class="btn primary full" id="completeSale">Complete sale</button>
          <p class="tiny muted">Stock is validated server-side in a database transaction.</p>
          <form id="checkoutForm" method="post" class="hidden"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="checkout"><input type="hidden" name="cart" id="cartData"><input type="hidden" name="discount" id="discountData"><input type="hidden" name="amount_paid" id="paidData"><input type="hidden" name="payment_method" id="methodData"><input type="hidden" name="payment_reference" id="payRefData"><input type="hidden" name="customer_id" id="customerData"><input type="hidden" name="sale_note" id="noteData"></form>
        </aside>
      </div>
      <script>
      (function(){const cart=new Map();const fmtN=new Intl.NumberFormat('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2});const cur=<?=json_encode($currency)?>;const taxDef=<?=json_encode((float)$taxRateDefault)?>;const fmt=n=>cur+' '+fmtN.format(Number(n||0));const $=id=>document.getElementById(id);const esc=s=>String(s).replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
      function totals(){const sub=[...cart.values()].reduce((a,x)=>a+x.price*x.qty,0);const discount=Math.min(sub,Math.max(0,Number($('discount').value||0)));const tax=+((sub-discount)*(Number($('taxRate').value||taxDef)/100)).toFixed(2);const total=+(sub-discount+tax).toFixed(2);const paid=Math.max(0,Number($('paid').value||0));return {sub,discount,tax,total,paid,change:+(paid-total).toFixed(2)};}
      function render(){const lines=$('cartLines'); if(!cart.size){lines.innerHTML='<div class="empty">No items added yet.</div>';} else {lines.innerHTML=[...cart.values()].map(x=>`<div class="cart-line"><div class="cart-line-main"><strong>${esc(x.name)}</strong><div class="muted tiny">${esc(x.sku)} • ${fmt(x.price)}</div></div><div class="qty-controls"><button type="button" class="qty-btn" data-act="dec" data-id="${x.id}">−</button><span>${x.qty}</span><button type="button" class="qty-btn" data-act="inc" data-id="${x.id}">+</button></div><div class="cart-line-total">${fmt(x.price*x.qty)}</div></div>`).join('');}
        const t=totals(); $('totals').innerHTML=`<div class="total-row"><span>Subtotal</span><strong>${fmt(t.sub)}</strong></div><div class="total-row"><span>Discount</span><strong>-${fmt(t.discount)}</strong></div><div class="total-row"><span>Tax</span><strong>${fmt(t.tax)}</strong></div><div class="total-row grand"><span>Total</span><strong>${fmt(t.total)}</strong></div>`; $('changePreview').innerHTML=t.paid>=t.total?`<span class="ok-text">Change due: ${fmt(t.change)}</span>`:`<span class="warn-text">Amount due: ${fmt(Math.max(0,t.total-t.paid))}</span>`;}
      function add(tile){const id=Number(tile.dataset.id),stock=Number(tile.dataset.stock),price=Number(tile.dataset.price); if(stock<=0) return; const item=cart.get(id)||{id,name:tile.dataset.name,sku:tile.dataset.sku||'',price,qty:0,stock}; if(item.qty>=item.stock){alert('No more stock available for this item.'); return;} item.qty++; cart.set(id,item); render();}
      $('productGrid').addEventListener('click',e=>{const t=e.target.closest('.product-tile'); if(t) add(t);});
      $('cartLines').addEventListener('click',e=>{const b=e.target.closest('[data-act]'); if(!b) return; const item=cart.get(Number(b.dataset.id)); if(!item) return; if(b.dataset.act==='inc'){ if(item.qty>=item.stock){alert('Stock limit reached.');return;} item.qty++; } else { item.qty--; } if(item.qty<=0) cart.delete(item.id); render();});
      $('discount').addEventListener('input',render); $('paid').addEventListener('input',render);
      $('posSearch').addEventListener('input',e=>{const q=e.target.value.toLowerCase().trim(); document.querySelectorAll('.product-tile').forEach(t=>{t.style.display=!q||t.dataset.search.includes(q)?'':'none';});});
      $('clearCart').addEventListener('click',()=>{cart.clear(); render();});
      $('completeSale').addEventListener('click',()=>{if(!cart.size){alert('Add at least one product.'); return;} const t=totals(); if(t.total<=0){alert('Total must be greater than zero.'); return;} if(t.paid+0.0001<t.total){alert('Amount received is less than total due.'); return;} $('cartData').value=JSON.stringify([...cart.values()].map(x=>({id:x.id,qty:x.qty}))); $('discountData').value=String(t.discount); $('paidData').value=String(t.paid); $('methodData').value=$('method').value; $('payRefData').value=$('paymentReference').value; $('customerData').value=$('customerId')?$('customerId').value:''; $('noteData').value=$('saleNote').value; $('completeSale').disabled=true; $('completeSale').textContent='Processing...'; $('checkoutForm').submit();});
      render();})();
      </script>

<?php elseif($page==='products'): ?>
      <div class="page-head"><div><p class="eyebrow">CATALOGUE</p><h1>Products & Inventory</h1><p class="muted">Manage products, pricing and stock levels.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2><?= $editProduct?'Edit product':'Add product' ?></h2><p class="muted">Product details used in checkout and reports.</p></div><?php if($editProduct): ?><a class="btn ghost small" href="index.php?page=products">Cancel edit</a><?php endif; ?></div>
          <?php if(can_manage()): ?>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="product_save"><input type="hidden" name="id" value="<?=$editProduct?(int)$editProduct['id']:0?>">
            <label>Product name<input name="name" required value="<?=h($editProduct['name']??'')?>"></label>
            <label>SKU<input name="sku" required value="<?=h($editProduct['sku']??'')?>"></label>
            <label>Barcode<input name="barcode" value="<?=h($editProduct['barcode']??'')?>"></label>
            <label>Category<select name="category_id"><option value="">Uncategorised</option><?php foreach($categories as $c): ?><option value="<?=$c['id']?>" <?=isset($editProduct['category_id']) && (int)$editProduct['category_id']===(int)$c['id']?'selected':''?>><?=h($c['name'])?></option><?php endforeach; ?></select></label>
            <label>Cost price (<?=$currency?>)<input type="number" step="0.01" min="0" name="cost_price" value="<?=h((string)($editProduct['cost_price']??'0.00'))?>"></label>
            <label>Selling price (<?=$currency?>)<input type="number" step="0.01" min="0" name="selling_price" required value="<?=h((string)($editProduct['selling_price']??'0.00'))?>"></label>
            <label>Quantity in stock<input type="number" step="1" min="0" name="quantity" value="<?=h((string)($editProduct['quantity']??'0'))?>"></label>
            <label>Reorder level<input type="number" step="1" min="0" name="reorder_level" value="<?=h((string)($editProduct['reorder_level']??'5'))?>"></label>
            <label>Unit<input name="unit" value="<?=h($editProduct['unit']??'pcs')?>" placeholder="pcs, kg, box"></label>
            <div class="form-actions"><button class="btn primary" type="submit"><?= $editProduct?'Update product':'Save product' ?></button></div>
          </form>
          <?php else: ?><div class="empty">You have view-only access to products.</div><?php endif; ?>
        </section>
        <section class="panel"><div class="panel-head"><div><h2>Categories & stock adjust</h2><p class="muted">Keep catalogue organized and stock accurate.</p></div></div>
          <?php if(can_manage()): ?>
          <form method="post" class="stack" style="margin-bottom:18px"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="category_save"><label>New category<input name="name" placeholder="e.g. Beverages" required></label><button class="btn secondary" type="submit">Add category</button></form>
          <hr class="sep">
          <form method="post" class="stack"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="stock_adjust"><label>Product<select name="product_id" required><option value="">Select product</option><?php foreach($products as $p): ?><option value="<?=$p['id']?>"><?=h($p['name'])?> (<?=$p['quantity']?>)</option><?php endforeach; ?></select></label><label>Quantity change<input type="number" name="quantity_change" required placeholder="e.g. 10 or -2"></label><label>Reason<input name="notes" placeholder="Stock count / damage / correction"></label><button class="btn secondary" type="submit">Record adjustment</button></form>
          <?php endif; ?>
        </section>
      </div>
      <section class="panel" style="margin-top:18px"><div class="panel-head"><div><h2>Product list</h2><p class="muted"><?=count($products)?> active products</p></div></div>
        <div class="table-wrap"><table class="table"><thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>
          <?php foreach($products as $p): $lowp=(int)$p['quantity']<=(int)$p['reorder_level']; ?><tr><td><strong><?=h($p['name'])?></strong><div class="muted tiny"><?=h($p['barcode']?:'No barcode')?></div></td><td><?=h($p['sku'])?></td><td><?=h($p['category']??'—')?></td><td><?=h(money($pdo,$p['selling_price']))?></td><td><?=$p['quantity']?> <?=h($p['unit'])?></td><td><span class="pill <?=$lowp?'warn':'ok'?>"><?=$lowp?'Low stock':'In stock'?></span></td><td><?php if(can_manage()): ?><a class="link" href="index.php?page=products&edit=<?=$p['id']?>">Edit</a><?php endif; ?></td></tr><?php endforeach; if(!$products): ?><tr><td colspan="7" class="empty">No products yet.</td></tr><?php endif; ?>
        </tbody></table></div>
      </section>

<?php elseif($page==='sales'): ?>
      <div class="page-head"><div><p class="eyebrow">TRANSACTIONS</p><h1>Sales history</h1><p class="muted">Review completed sales, receipts and voids.</p></div></div>
      <section class="panel"><div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Cashier</th><th>Method</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>
        <?php foreach($allSales as $s): ?><tr>
          <td><a class="link" href="index.php?page=receipt&id=<?=$s['id']?>"><?=h($s['receipt_no'])?></a></td>
          <td><?=h(date('d M Y H:i', strtotime($s['created_at'])))?></td><td><?=h($s['cashier']??'—')?></td><td><?=h(ucwords(str_replace('_',' ',$s['payment_method'])))?></td><td><?=h(money($pdo,$s['total']))?></td>
          <td><span class="pill <?=$s['status']==='completed'?'ok':'muted-pill'?>"><?=h(ucfirst($s['status']))?></span></td>
          <td><?php if($s['status']==='completed' && can_manage()): ?><form method="post" class="inline" onsubmit="return confirm('Void this sale and restore stock?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="sale_void"><input type="hidden" name="sale_id" value="<?=$s['id']?>"><input name="reason" placeholder="Reason" required class="input small"><button class="btn danger small" type="submit">Void</button></form><?php else: ?><span class="muted tiny">—</span><?php endif; ?></td>
        </tr><?php endforeach; if(!$allSales): ?><tr><td colspan="7" class="empty">No sales recorded yet.</td></tr><?php endif; ?>
      </tbody></table></div></section>

<?php elseif($page==='receipt'): ?>
      <div class="page-head no-print"><div><p class="eyebrow">RECEIPT</p><h1>Sale receipt</h1><p class="muted">Printable record of a completed transaction.</p></div><div class="page-actions"><?php if($receiptSale): ?><button class="btn secondary" onclick="window.print()">Print</button><?php endif; ?><a class="btn primary" href="index.php?page=pos">New sale</a></div></div>
      <?php if(!$receiptSale): ?><section class="panel"><div class="empty">Receipt not found.</div></section><?php else: ?>
      <section class="panel receipt">
        <div class="receipt-head"><div><div class="logo-mark sm">V</div><h2><?=h(setting($pdo,'store_name','VANTEX Demo Store'))?></h2><p class="muted"><?=h(setting($pdo,'store_address',''))?></p><p class="muted"><?=h(setting($pdo,'store_phone',''))?> <?=h(setting($pdo,'store_email',''))?></p></div>
          <div class="receipt-meta"><div><span>Receipt</span><strong><?=h($receiptSale['receipt_no'])?></strong></div><div><span>Date</span><strong><?=h(date('d M Y H:i', strtotime($receiptSale['created_at'])))?></strong></div><div><span>Cashier</span><strong><?=h($receiptSale['cashier']??'—')?></strong></div><div><span>Status</span><strong><?=h(ucfirst($receiptSale['status']))?></strong></div></div></div>
        <?php if($receiptCustomer): ?><div class="receipt-customer"><strong>Customer:</strong> <?=h($receiptCustomer['name'])?> <?=h($receiptCustomer['phone']?' • '.$receiptCustomer['phone']:'')?></div><?php endif; ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>
          <?php foreach($receiptItems as $it): ?><tr><td><?=h($it['product_name'])?><div class="muted tiny"><?=h($it['sku'])?></div></td><td><?=$it['quantity']?></td><td><?=h(money($pdo,$it['unit_price']))?></td><td><?=h(money($pdo,$it['line_total']))?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <div class="receipt-totals">
          <div><span>Subtotal</span><strong><?=h(money($pdo,$receiptSale['subtotal']))?></strong></div>
          <div><span>Discount</span><strong>-<?=h(money($pdo,$receiptSale['discount']))?></strong></div>
          <div><span>Tax</span><strong><?=h(money($pdo,$receiptSale['tax']))?></strong></div>
          <div class="grand"><span>Total</span><strong><?=h(money($pdo,$receiptSale['total']))?></strong></div>
          <div><span>Paid (<?=h(ucwords(str_replace('_',' ',$receiptSale['payment_method'])))?>)</span><strong><?=h(money($pdo,$receiptSale['amount_paid']))?></strong></div>
          <div><span>Change</span><strong><?=h(money($pdo,$receiptSale['change_due']))?></strong></div>
          <?php if(!empty($receiptSale['payment_reference'])): ?><div><span>Reference</span><strong><?=h($receiptSale['payment_reference'])?></strong></div><?php endif; ?>
        </div>
        <?php if(!empty($receiptSale['notes'])): ?><p class="muted" style="margin-top:12px"><strong>Note:</strong> <?=h($receiptSale['notes'])?></p><?php endif; ?>
        <div class="receipt-foot"><?=nl2br(h(setting($pdo,'receipt_footer','Thank you for shopping with us.')))?></div>
      </section><?php endif; ?>

<?php elseif($page==='customers'): ?>
      <div class="page-head"><div><p class="eyebrow">CUSTOMERS</p><h1>Customer directory</h1><p class="muted">Save customer details for faster checkout and history.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Add customer</h2></div></div>
          <?php if(!$hasCustomers): ?><div class="alert danger">Customers module needs migration_vantex_upgrade.sql.</div><?php endif; ?>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="customer_save"><label>Full name<input name="name" required></label><label>Phone<input name="phone"></label><label>Email<input name="email" type="email"></label><label>Notes<input name="notes"></label><div class="form-actions"><button class="btn primary" type="submit" <?=$hasCustomers?'':'disabled'?>>Save customer</button></div></form>
        </section>
        <section class="panel"><div class="panel-head"><div><h2>Saved customers</h2><p class="muted"><?=number_format($customerCount)?> customers</p></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th></tr></thead><tbody><?php foreach($customers as $c): ?><tr><td><strong><?=h($c['name'])?></strong></td><td><?=h($c['phone']?:'—')?></td><td><?=h($c['email']?:'—')?></td></tr><?php endforeach; if(!$customers): ?><tr><td colspan="3" class="empty">No customers yet.</td></tr><?php endif; ?></tbody></table></div>
        </section>
      </div>

<?php elseif($page==='suppliers'): ?>
      <div class="page-head"><div><p class="eyebrow">SUPPLIERS</p><h1>Supplier directory</h1><p class="muted">Manage suppliers used for purchase receiving.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Add supplier</h2></div></div>
          <?php if(can_manage()): ?><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="supplier_save"><label>Name<input name="name" required></label><label>Contact person<input name="contact_name"></label><label>Phone<input name="phone"></label><label>Email<input name="email" type="email"></label><label class="full">Address<input name="address"></label><div class="form-actions"><button class="btn primary" type="submit">Save supplier</button></div></form><?php else: ?><div class="empty">Manager/admin access required.</div><?php endif; ?>
        </section>
        <section class="panel"><div class="panel-head"><div><h2>Suppliers</h2></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Contact</th><th>Phone</th></tr></thead><tbody><?php foreach($suppliers as $s): ?><tr><td><strong><?=h($s['name'])?></strong><div class="muted tiny"><?=h($s['address']?:'')?></div></td><td><?=h($s['contact_name']?:'—')?></td><td><?=h($s['phone']?:'—')?></td></tr><?php endforeach; if(!$suppliers): ?><tr><td colspan="3" class="empty">No suppliers yet.</td></tr><?php endif; ?></tbody></table></div>
        </section>
      </div>

<?php elseif($page==='purchases'): ?>
      <div class="page-head"><div><p class="eyebrow">INVENTORY IN</p><h1>Purchases / stock receiving</h1><p class="muted">Receive stock and keep cost history.</p></div></div>
      <section class="panel"><div class="panel-head"><div><h2>Receive purchase</h2></div></div>
        <?php if(can_manage()): ?><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="purchase_receive">
          <label>Supplier<select name="supplier_id"><option value="">Select supplier (optional)</option><?php foreach($suppliers as $s): ?><option value="<?=$s['id']?>"><?=h($s['name'])?></option><?php endforeach; ?></select></label>
          <label>Product<select name="product_id" required><option value="">Select product</option><?php foreach($products as $p): ?><option value="<?=$p['id']?>"><?=h($p['name'])?></option><?php endforeach; ?></select></label>
          <label>Quantity<input type="number" min="1" name="quantity" required></label><label>Unit cost (<?=$currency?>)<input type="number" min="0" step="0.01" name="unit_cost" required></label>
          <label>Reference no<input name="reference_no" placeholder="Optional"></label><label>Notes<input name="notes" placeholder="Optional"></label>
          <div class="form-actions"><button class="btn primary" type="submit">Receive stock</button></div></form>
        <?php else: ?><div class="empty">Manager/admin access required.</div><?php endif; ?>
      </section>

<?php elseif($page==='reports'): ?>
      <div class="page-head"><div><p class="eyebrow">ANALYTICS</p><h1>Reports</h1><p class="muted">Sales and inventory performance based on real records.</p></div>
        <div class="page-actions"><form method="get" class="filters"><input type="hidden" name="page" value="reports"><select name="range" onchange="this.form.submit()"><option value="today" <?=$range==='today'?'selected':''?>>Today</option><option value="yesterday" <?=$range==='yesterday'?'selected':''?>>Yesterday</option><option value="7d" <?=$range==='7d'?'selected':''?>>Last 7 days</option><option value="30d" <?=$range==='30d'?'selected':''?>>Last 30 days</option><option value="month" <?=$range==='month'?'selected':''?>>This month</option><option value="custom" <?=$range==='custom'?'selected':''?>>Custom</option></select><?php if($range==='custom'): ?><input type="date" name="from" value="<?=h($from)?>"><input type="date" name="to" value="<?=h($to)?>"><button class="btn secondary" type="submit">Apply</button><?php endif; ?></form></div></div>
      <div class="stats-grid">
        <div class="stat-card"><div class="stat-label">Net sales</div><div class="stat-value"><?=h(money($pdo,$summary['net_sales']))?></div></div>
        <div class="stat-card"><div class="stat-label">Gross profit</div><div class="stat-value"><?=h(money($pdo,$summary['gross_profit']))?></div></div>
        <div class="stat-card"><div class="stat-label">Discounts</div><div class="stat-value"><?=h(money($pdo,$summary['discounts']))?></div></div>
        <div class="stat-card"><div class="stat-label">Tax collected</div><div class="stat-value"><?=h(money($pdo,$summary['tax_total']))?></div></div>
      </div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Top products</h2></div></div><div class="table-wrap"><table class="table"><thead><tr><th>Product</th><th>Qty sold</th><th>Revenue</th></tr></thead><tbody><?php foreach($topProducts as $tp): ?><tr><td><?=h($tp['product_name'])?></td><td><?=h($tp['qty'])?></td><td><?=h(money($pdo,$tp['total']))?></td></tr><?php endforeach; if(!$topProducts): ?><tr><td colspan="3" class="empty">No sales data in range.</td></tr><?php endif; ?></tbody></table></div></section>
        <section class="panel"><div class="panel-head"><div><h2>Low stock</h2></div></div><div class="table-wrap"><table class="table"><thead><tr><th>Product</th><th>Stock</th><th>Reorder level</th></tr></thead><tbody><?php foreach($low as $p): ?><tr><td><?=h($p['name'])?></td><td><?=$p['quantity']?></td><td><?=$p['reorder_level']?></td></tr><?php endforeach; if(!$low): ?><tr><td colspan="3" class="empty">No low stock items.</td></tr><?php endif; ?></tbody></table></div></section>
      </div>

<?php elseif($page==='expenses'): ?>
      <div class="page-head"><div><p class="eyebrow">FINANCE</p><h1>Expenses</h1><p class="muted">Track business expenses for better profit visibility.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Record expense</h2></div></div>
          <?php if(!$hasExpenses): ?><div class="alert danger">Expenses module needs migration_vantex_upgrade.sql.</div><?php endif; ?>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="expense_save"><label>Title<input name="title" required></label><label>Category<input name="category" placeholder="Rent, utilities, stock..."></label><label>Amount (<?=$currency?>)<input type="number" min="0.01" step="0.01" name="amount" required></label><label>Date<input type="date" name="expense_date" value="<?=h(date('Y-m-d'))?>"></label><label class="full">Notes<input name="notes"></label><div class="form-actions"><button class="btn primary" type="submit" <?=$hasExpenses?'':'disabled'?>>Save expense</button></div></form>
        </section>
        <section class="panel"><div class="panel-head"><div><h2>Recent expenses</h2><p class="muted">Total (range): <?=h(money($pdo,$expenseTotal))?></p></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Amount</th></tr></thead><tbody><?php foreach($expenses as $ex): ?><tr><td><?=h($ex['expense_date'])?></td><td><?=h($ex['title'])?></td><td><?=h($ex['category']?:'—')?></td><td><?=h(money($pdo,$ex['amount']))?></td></tr><?php endforeach; if(!$expenses): ?><tr><td colspan="4" class="empty">No expenses recorded.</td></tr><?php endif; ?></tbody></table></div>
        </section>
      </div>

<?php elseif($page==='settings'): ?>
      <div class="page-head"><div><p class="eyebrow">SYSTEM</p><h1>Settings</h1><p class="muted">Configure store profile and POS defaults.</p></div></div>
      <section class="panel"><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="settings_save">
        <label>Store name<input name="store_name" value="<?=h(setting($pdo,'store_name','VANTEX Demo Store'))?>" required></label>
        <label>Currency<input name="currency" value="<?=h(setting($pdo,'currency','KES'))?>"></label>
        <label>Default tax rate (%)<input type="number" min="0" max="100" step="0.01" name="tax_rate" value="<?=h(setting($pdo,'tax_rate','16'))?>"></label>
        <label>Store phone<input name="store_phone" value="<?=h(setting($pdo,'store_phone',''))?>"></label>
        <label>Store email<input name="store_email" type="email" value="<?=h(setting($pdo,'store_email',''))?>"></label>
        <label>Store address<input name="store_address" value="<?=h(setting($pdo,'store_address',''))?>"></label>
        <label class="full">Receipt footer<textarea name="receipt_footer" rows="3"><?=h(setting($pdo,'receipt_footer','Thank you for shopping with us.'))?></textarea></label>
        <div class="form-actions"><button class="btn primary" type="submit">Save settings</button></div></form>
        <hr class="sep"><div class="muted tiny"><strong>Integrations (safe stubs):</strong> M-Pesa, card processor, and KRA eTIMS are not connected in this source build. Record references only; configure real integrations server-side with credentials.</div>
      </section>

<?php elseif($page==='users' && can_admin()): ?>
      <div class="page-head"><div><p class="eyebrow">TEAM</p><h1>Staff & access</h1><p class="muted">Manage staff accounts and roles.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Create user</h2></div></div>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="user_save"><label>Full name<input name="full_name" required></label><label>Username<input name="username" required></label><label>Role<select name="role"><option value="cashier">Cashier</option><option value="manager">Manager</option><option value="admin">Administrator</option></select></label><label>Password (min 12 chars)<input name="password" type="password" minlength="12" required></label><div class="form-actions"><button class="btn primary" type="submit">Create user</button></div></form>
        </section>
        <section class="panel"><div class="panel-head"><div><h2>Team members</h2></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($team as $u): ?><tr><td><strong><?=h($u['full_name'])?></strong><div class="muted tiny"><?=h($u['username'])?></div></td><td><?=h(ucfirst($u['role']))?></td><td><span class="pill <?=(int)$u['active']===1?'ok':'muted-pill'?>"><?=(int)$u['active']===1?'Active':'Inactive'?></span></td><td><?php if((int)$u['id']!==(int)$me['id']): ?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="user_toggle"><input type="hidden" name="user_id" value="<?=$u['id']?>"><button class="btn ghost small" type="submit"><?=(int)$u['active']===1?'Deactivate':'Activate'?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        </section>
      </div>
<?php else: ?>
      <section class="panel"><div class="empty">Page not available.</div></section>
<?php endif; ?>


<?php elseif($page==='customers'): ?>
      <div class="page-head"><div><p class="eyebrow">CUSTOMERS</p><h1>Customers</h1><p class="muted">Keep customer details for faster service and better records.</p></div></div>
      <?php if(!$hasCustomers): ?><div class="alert danger">Customers table not found. Run <code>migration_vantex_upgrade.sql</code> on your database, then refresh.</div><?php else: ?>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Add customer</h2><p class="muted">Save a customer record.</p></div></div>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="customer_save">
            <label class="span-2">Full name<input name="name" required></label>
            <label>Phone<input name="phone"></label>
            <label>Email<input name="email" type="email"></label>
            <label class="span-2">Notes<textarea name="notes" rows="3"></textarea></label>
            <div class="span-2 form-actions"><button class="btn primary">Save customer</button></div>
          </form></section>
        <section class="panel"><div class="panel-head"><div><h2>Customer list</h2><p class="muted"><?=number_format($customerCount)?> total customers</p></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th></tr></thead><tbody>
            <?php foreach($customers as $c): ?><tr><td><strong><?=h($c['name'])?></strong><div class="muted tiny"><?=h($c['notes']??'')?></div></td><td><?=h($c['phone']?:'—')?></td><td><?=h($c['email']?:'—')?></td></tr><?php endforeach; if(!$customers): ?><tr><td colspan="3" class="empty">No customers yet.</td></tr><?php endif; ?>
          </tbody></table></div></section>
      </div><?php endif; ?>

<?php elseif($page==='expenses'): ?>
      <div class="page-head"><div><p class="eyebrow">EXPENSES</p><h1>Expenses</h1><p class="muted">Record operating expenses for clearer profit visibility.</p></div><div class="stat-chip">Period total: <strong><?=h(money($pdo,$expenseTotal))?></strong></div></div>
      <?php if(!$hasExpenses): ?><div class="alert danger">Expenses table not found. Run <code>migration_vantex_upgrade.sql</code> on your database, then refresh.</div><?php else: ?>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Record expense</h2><p class="muted">Add an operating cost.</p></div></div>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="expense_save">
            <label class="span-2">Title<input name="title" required placeholder="e.g. Rent, electricity, transport"></label>
            <label>Category<input name="category" placeholder="General"></label>
            <label>Amount<input name="amount" type="number" min="0.01" step="0.01" required></label>
            <label>Date<input name="expense_date" type="date" value="<?=h(date('Y-m-d'))?>" required></label>
            <label>Recorded by<div class="input-static"><?=h($me['name'])?></div></label>
            <label class="span-2">Notes<textarea name="notes" rows="3"></textarea></label>
            <div class="span-2 form-actions"><button class="btn primary">Save expense</button></div>
          </form></section>
        <section class="panel"><div class="panel-head"><div><h2>Recent expenses</h2><p class="muted">Showing selected period (<?=h($from)?> to <?=h($to)?>). Use dashboard date filter.</p></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Amount</th></tr></thead><tbody>
            <?php foreach($expenses as $e): ?><tr><td><?=h($e['expense_date'])?></td><td><strong><?=h($e['title'])?></strong><div class="muted tiny"><?=h($e['notes']??'')?></div></td><td><?=h($e['category']?:'General')?></td><td><?=h(money($pdo,$e['amount']))?></td></tr><?php endforeach; if(!$expenses): ?><tr><td colspan="4" class="empty">No expenses recorded in this period.</td></tr><?php endif; ?>
          </tbody></table></div></section>
      </div><?php endif; ?>

<?php elseif($page==='settings'): ?>
      <div class="page-head"><div><p class="eyebrow">SETTINGS</p><h1>Store settings</h1><p class="muted">Configure store identity, tax and receipt details.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Business profile</h2><p class="muted">Used across receipts and the workspace.</p></div></div>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="settings_save">
            <label class="span-2">Store name<input name="store_name" required value="<?=h(setting($pdo,'store_name',$storeName))?>"></label>
            <label>Currency code<input name="currency" value="<?=h(setting($pdo,'currency',$currency))?>" maxlength="10"></label>
            <label>Tax rate (%)<input name="tax_rate" type="number" min="0" max="100" step="0.01" value="<?=h(setting($pdo,'tax_rate',(string)$taxRateDefault))?>"></label>
            <label>Phone<input name="store_phone" value="<?=h(setting($pdo,'store_phone',''))?>"></label>
            <label>Email<input name="store_email" type="email" value="<?=h(setting($pdo,'store_email',''))?>"></label>
            <label class="span-2">Address<textarea name="store_address" rows="2"><?=h(setting($pdo,'store_address',''))?></textarea></label>
            <label class="span-2">Receipt footer<textarea name="receipt_footer" rows="2"><?=h(setting($pdo,'receipt_footer',$receiptFooter))?></textarea></label>
            <div class="span-2 form-actions"><button class="btn primary">Save settings</button></div>
          </form></section>
        <section class="panel"><div class="panel-head"><div><h2>System status</h2><p class="muted">Upgrade and environment checks.</p></div></div>
          <div class="list">
            <div class="list-row"><div><strong>VANTEX upgrade tables</strong><div class="muted tiny">customers / expenses</div></div><div><?=($hasCustomers&&$hasExpenses)?'<span class="pill ok">Ready</span>':'<span class="pill warn">Migration needed</span>'?></div></div>
            <div class="list-row"><div><strong>Sale extensions</strong><div class="muted tiny">customer, payment reference, notes</div></div><div><?=($hasSaleCustomer&&$hasPaymentRef&&$hasSaleNotes)?'<span class="pill ok">Ready</span>':'<span class="pill warn">Migration needed</span>'?></div></div>
            <div class="list-row"><div><strong>Database config</strong><div class="muted tiny">db.php should never be committed</div></div><div><span class="pill ok">Private</span></div></div>
            <div class="list-row"><div><strong>Admin setup</strong><div class="muted tiny">Delete pos/setup.php after first admin is created</div></div><div><span class="pill warn">Manual check</span></div></div>
          </div>
          <div class="note">Run <code>pos/migration_vantex_upgrade.sql</code> on an existing database. For a fresh install, use <code>pos/schema.sql</code>.</div>
        </section>
      </div>

<?php elseif($page==='users' && can_admin()): ?>
      <div class="page-head"><div><p class="eyebrow">TEAM</p><h1>Team & access</h1><p class="muted">Manage staff accounts and roles.</p></div></div>
      <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h2>Create user</h2><p class="muted">Admin-only account creation.</p></div></div>
          <form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="user_save">
            <label class="span-2">Full name<input name="full_name" required></label>
            <label>Username<input name="username" required></label>
            <label>Role<select name="role"><option value="cashier">Cashier</option><option value="manager">Manager</option><option value="admin">Admin</option></select></label>
            <label class="span-2">Password<input name="password" type="password" required minlength="12" placeholder="At least 12 characters"></label>
            <div class="span-2 form-actions"><button class="btn primary">Create account</button></div>
          </form></section>
        <section class="panel"><div class="panel-head"><div><h2>Accounts</h2><p class="muted">Activate or deactivate access.</p></div></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody>
            <?php foreach($team as $u): ?><tr><td><strong><?=h($u['full_name'])?></strong><div class="muted tiny">Last login: <?=h($u['last_login']?:'Never')?></div></td><td><?=h($u['username'])?></td><td><?=h(ucfirst($u['role']))?></td><td><span class="pill <?=$u['active']?'ok':'muted-pill'?>"><?=$u['active']?'Active':'Inactive'?></span></td><td><?php if((int)$u['id']!==(int)$me['id']): ?><form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="user_toggle"><input type="hidden" name="user_id" value="<?=$u['id']?>"><button class="btn ghost small" type="submit"><?=$u['active']?'Deactivate':'Activate'?></button></form><?php else: ?><span class="muted tiny">You</span><?php endif; ?></td></tr><?php endforeach; ?>
          </tbody></table></div></section>
      </div>

<?php endif; ?>
    </main>
  </div>
</div>
<script>
(function(){const btn=document.getElementById('mobileNavToggle'); if(btn){btn.addEventListener('click',()=>document.body.classList.toggle('nav-open'));}}
)();
</script>
</body>
</html>
    </main>
    <footer class="footer"><span>© <?=date('Y')?> VANTEX POS • Built by Elevate Media Productions</span><span class="muted">v1.0</span></footer>
  </div>
</div>
<script>(function(){const btn=document.getElementById('mobileNavToggle');const sidebar=document.querySelector('.sidebar');if(btn&&sidebar){btn.addEventListener('click',()=>sidebar.classList.toggle('open'));document.addEventListener('click',e=>{if(window.innerWidth<980&&sidebar.classList.contains('open')&&!sidebar.contains(e.target)&&!btn.contains(e.target))sidebar.classList.remove('open');});}})();</script>
</body></html>
