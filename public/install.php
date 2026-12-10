<?php
declare(strict_types=1);
$root=is_dir(__DIR__.'/app')?__DIR__:dirname(__DIR__);
require $root.'/app/bootstrap.php';
require $root.'/app/migrations.php';
$error=null;
try {
 $hasUsers=(bool)db()->query("SHOW TABLES LIKE 'users'")->fetchColumn();
 if($hasUsers&&(int)one('SELECT COUNT(*) n FROM users')['n']>0){http_response_code(403);exit('O NinfaVTT já possui administrador. Para atualizar a estrutura, acesse migrate.php com uma conta administradora.');}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $setup=(string)($config['INSTALL_TOKEN']??'');
  if(strlen($setup)<16)$setup=(string)($config['DB_PASS']??'');
  if(strlen($setup)<12||!hash_equals($setup,(string)($_POST['setup_token']??'')))throw new RuntimeException('Código de instalação incorreto. Use INSTALL_TOKEN ou, se não configurado, a senha do banco.');
  $name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$pass=(string)($_POST['password']??'');
  if(mb_strlen($name)<2||mb_strlen($name)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<12)throw new RuntimeException('Informe nome, e-mail e senha de pelo menos 12 caracteres.');
  ninfa_migrate();
  if((int)one('SELECT COUNT(*) n FROM users')['n']!==0)throw new RuntimeException('Uma conta já foi criada.');
  q('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)',[$name,$email,password_hash($pass,PASSWORD_DEFAULT),'admin']);
  redirect('index.php?page=login');
 }
}catch(Throwable $ex){$error=$ex->getMessage();}
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalar NinfaVTT</title><link rel="stylesheet" href="<?=e(url('assets/style.css'))?>"><main class="center"><div class="panel"><h1>Instalar NinfaVTT</h1><p>Na primeira instalação, o sistema criará as tabelas MySQL automaticamente e registrará a primeira administradora.</p><?php if($error):?><p class="error"><?=e($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label>Código de instalação<input type="password" name="setup_token" required autocomplete="off" placeholder="INSTALL_TOKEN ou senha do banco de dados"></label><label>Nome<input name="name" required maxlength="100"></label><label>E-mail<input name="email" type="email" required></label><label>Senha de acesso (mín. 12 caracteres)<input name="password" type="password" minlength="12" required></label><button>Instalar e criar administradora</button></form></div></main></html>