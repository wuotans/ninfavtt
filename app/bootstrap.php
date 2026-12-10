<?php
declare(strict_types=1);
session_start();
$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) { http_response_code(503); exit('Configure config.php fora do diretório público antes de iniciar.'); }
$config = require $configFile;
if (strlen((string)($config['APP_KEY'] ?? '')) < 32 || str_starts_with((string)$config['APP_KEY'], 'SUBSTITUA_')) {
  http_response_code(503); exit('Configure uma APP_KEY segura.');
}
function db(): PDO {
  global $config;
  static $pdo = null;
  if ($pdo === null) {
    $pdo = new PDO('mysql:host='.$config['DB_HOST'].';dbname='.$config['DB_NAME'].';charset=utf8mb4',
      $config['DB_USER'], $config['DB_PASS'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
      ]);
  }
  return $pdo;
}
function q(string $sql, array $params=[]): PDOStatement { $s=db()->prepare($sql);$s->execute($params);return $s; }
function one(string $sql,array $params=[]): ?array {$v=q($sql,$params)->fetch();return $v?:null;}
function all(string $sql,array $params=[]): array {return q($sql,$params)->fetchAll();}
function e(?string $s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $path=''): string {global $config;return rtrim((string)$config['BASE_URL'],'/').'/'.ltrim($path,'/');}
function redirect(string $path): never {header('Location: '.url($path));exit;}
function uid(): int {return (int)($_SESSION['uid']??0);}
function user(): ?array {return uid()?one('SELECT id,name,email,role FROM users WHERE id=?',[uid()]):null;}
function require_login(): void {if(!uid())redirect('index.php?page=login');}
function gm(): bool {$u=user();return $u && in_array($u['role'],['gm','admin'],true);}
function csrf(): string {return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function check_csrf(): void {if(!hash_equals(csrf(),(string)($_POST['csrf']??'')))throw new RuntimeException('Sessão expirada. Atualize a página.');}
function mine_world(int $id): ?array {return one('SELECT * FROM worlds WHERE id=? AND owner_id=?',[$id,uid()]);}
function campaign(int $id): ?array {return one('SELECT c.*,w.name world_name FROM campaigns c JOIN worlds w ON w.id=c.world_id WHERE c.id=? AND (c.gm_id=? OR EXISTS(SELECT 1 FROM members m WHERE m.campaign_id=c.id AND m.user_id=?))',[$id,uid(),uid()]);}
function upload_image(string $field): ?string {
 if(empty($_FILES[$field])||($_FILES[$field]['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
 $f=$_FILES[$field];
 if($f['error']!==UPLOAD_ERR_OK||$f['size']>8*1024*1024)throw new RuntimeException('Imagem inválida ou maior que 8 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'][$mime]??null;
 if(!$ext||!getimagesize($f['tmp_name']))throw new RuntimeException('Formato de imagem não permitido.');
 $name=bin2hex(random_bytes(18)).'.'.$ext;
 $dir=(is_dir(dirname(__DIR__).'/public') ? dirname(__DIR__).'/public/uploads' : dirname(__DIR__).'/uploads');
 if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Não foi possível criar o diretório de uploads.');
 if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Falha no envio.');
 return 'uploads/'.$name;
}
function json_out(mixed $value,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
