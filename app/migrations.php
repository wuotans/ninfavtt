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
 // Upgrade existing v2 installations without recreating their tables.
 $missing=[
  'campaign_state'=>[
   'rest_index'=>'INT NOT NULL DEFAULT 0',
   'rest_kind'=>"VARCHAR(12) NOT NULL DEFAULT ''",
   'short_rest_streak'=>'INT NOT NULL DEFAULT 0',
  ],
  'character_rules'=>[
   'hope_slots_lost'=>'INT NOT NULL DEFAULT 0',
   'rest_index'=>'INT NOT NULL DEFAULT 0',
   'rest_moves'=>'INT NOT NULL DEFAULT 0',
  ],
 ];
 foreach($missing as $table=>$columns){
  foreach($columns as $column=>$definition){
   $stmt=db()->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1');
   $stmt->execute([$table,$column]);
   if(!$stmt->fetch())db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
  }
 }
 return $counts;
}
