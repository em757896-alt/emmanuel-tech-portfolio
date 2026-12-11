<?php
require __DIR__.'/bootstrap.php';
=(int)->query('SELECT COUNT(*) FROM users')->fetchColumn();
if(>0){http_response_code(403);exit('Setup is already complete. Remove setup.php from the server.');}
='';
if(['REQUEST_METHOD']==='POST'){
 verify_csrf();
 =trim(['name']??''); =trim(['username']??''); =(string)(['password']??'');
 if(===''||===''||strlen()<12){='Enter your name, username and a password of at least 12 characters.';}
 else{
  =->prepare("INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,'admin')");
  ->execute([,,password_hash(,PASSWORD_DEFAULT)]);
  audit(,'initial_admin_created','user',(int)->lastInsertId());
  header('Location: index.php?page=login');exit;
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup | <?=h(POS_NAME)?></title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/app.css"></head><body class="auth-shell"><main class="auth-wrap"><section class="auth-brand"><div class="logo-lockup"><div class="logo-mark">V</div><div><div class="logo-name">VANTEX</div><div class="logo-sub">POINT OF SALE</div></div></div><p class="eyebrow">INITIAL SETUP</p><h1>Set up your workspace.</h1><p class="auth-copy">Create the first administrator account for your VANTEX POS installation.</p></section><section class="auth-card"><p class="eyebrow">ADMIN ACCOUNT</p><h2>Create administrator</h2><p class="muted">This can only be used once.</p><?php if():?><div class="alert danger"><?=h()?></div><?php endif?><form method="post" class="stack"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><label>Full name<input name="name" required maxlength="120"></label><label>Username<input name="username" required maxlength="60"></label><label>Password (12+ characters)<input type="password" name="password" minlength="12" required autocomplete="new-password"></label><button class="btn primary full" type="submit">Create administrator</button></form><p class="tiny">Delete setup.php after successful setup.</p></section></main></body></html>
