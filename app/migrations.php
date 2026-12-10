<?php
declare(strict_types=1);
/** Apply idempotent schema files; no DROP/TRUNCATE. Run only after an authenticated setup/admin action. */
function ninfa_migrate(): array {
 $paths=[dirname(__DIR__).'/database/schema.sql',dirname(__DIR__).'/database/schema-v2.sql'];
 $counts=[];
 foreach($paths as $path){
  if(!is_file($path))throw new RuntimeException('Schema não encontrado: '.basename($path));
  $sql=file_get_contents($path);
  if($sql===false)throw new RuntimeException('Falha ao ler migração.');
  $sql=preg_replace('/^\s*--[^\r\n]*/m','',$sql);
  $count=0;
  foreach(explode(';',$sql) as $stmt){
   $stmt=trim($stmt);if($stmt==='')continue;
   if(!preg_match('/^CREATE TABLE IF NOT EXISTS\b/i',$stmt))throw new RuntimeException('Operação não autorizada em migração: '.basename($path));
   db()->exec($stmt);$count++;
  }
  $counts[basename($path)]=$count;
 }
 return $counts;
}
