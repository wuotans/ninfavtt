<?php
require (is_dir(__DIR__.'/app') ? __DIR__ : dirname(__DIR__)).'/app/bootstrap.php';
try {
 $exists=(int)one('SELECT COUNT(*) total FROM users')['total'];
 if($exists>0){http_response_code(403);exit('A instalação já foi concluída. Remova install.php do servidor.');}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();$name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$pass=(string)($_POST['password']??'');
  if(strlen($name)<2||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<12)throw new RuntimeException('Informe nome, e-mail válido e senha com pelo menos 12 caracteres.');
  q('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)',[$name,$email,password_hash($pass,PASSWORD_DEFAULT),'admin']);
  redirect('index.php?page=login');
 }
}catch(Throwable $ex){$error=$ex->getMessage();}
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalar NinfaVTT</title><link rel="stylesheet" href="assets/style.css"><main class="center"><div class="panel"><h1>Instalar NinfaVTT</h1><p>Crie a primeira conta de administradora/mestra.</p><?php if(isset($error)):?><p class="error"><?=e($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label>Nome<input name="name" required></label><label>E-mail<input name="email" type="email" required></label><label>Senha (mín. 12 caracteres)<input name="password" type="password" minlength="12" required></label><button>Criar conta</button></form></div></main></html>
