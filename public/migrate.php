<?php
declare(strict_types=1);
$root=is_dir(__DIR__.'/app')?__DIR__:dirname(__DIR__);
require $root.'/app/bootstrap.php';
require $root.'/app/migrations.php';
require_login();
$u=user();if(($u['role']??'')!=='admin'){http_response_code(403);exit('Somente administrador.');}
$status=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{check_csrf();$stats=ninfa_migrate();$status='Estrutura atualizada: '.implode(', ',array_map(fn($k,$v)=>$k.' ('.$v.' comandos)',array_keys($stats),array_values($stats)));}
 catch(Throwable $ex){$status='Falha: '.$ex->getMessage();http_response_code(500);}
}
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Atualizar NinfaVTT</title><link rel="stylesheet" href="<?=e(url('assets/style.css'))?>"><main class="center"><div class="panel"><h1>Atualização de banco</h1><p>Cria tabelas ausentes sem apagar dados existentes. Faça backup antes de alterações de produção.</p><?php if($status):?><p><?=e($status)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button>Aplicar migrações</button></form><p><a href="<?=e(url('index.php'))?>">Voltar ao NinfaVTT</a></p></div></main></html>