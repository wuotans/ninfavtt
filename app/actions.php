<?php
declare(strict_types=1);
function apply_action(): void {
 if($_SERVER['REQUEST_METHOD']!=='POST'||!isset($_POST['action']))return;
 try {
  check_csrf();$act=(string)$_POST['action'];
  if($act==='register'){
   // Cadastro liberado apenas para jogadores; privilégios de mestra são atribuídos pela administração.
   $name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$password=(string)($_POST['password']??'');
   if(strlen($name)<2||strlen($name)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12)throw new RuntimeException('Informe nome, e-mail e uma senha de pelo menos 12 caracteres.');
   q('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
   session_regenerate_id(true);$_SESSION['uid']=(int)db()->lastInsertId();redirect('index.php');
  }
  if($act==='login'){
   $u=one('SELECT * FROM users WHERE email=?',[strtolower(trim((string)($_POST['email']??'')))]);
   if(!$u||!password_verify((string)($_POST['password']??''),$u['password_hash']))throw new RuntimeException('Credenciais inválidas.');
   session_regenerate_id(true);$_SESSION['uid']=(int)$u['id'];redirect('index.php');
  }
  if($act==='logout'){$_SESSION=[];session_destroy();redirect('index.php?page=login');}
  require_login();
  if($act==='world'){
   if(!gm())throw new RuntimeException('Apenas mestras podem criar mundos.');
   $name=trim((string)($_POST['name']??''));if(!$name||mb_strlen($name)>150)throw new RuntimeException('Informe um nome com até 150 caracteres.');
   $img=upload_image('image');
   q('INSERT INTO worlds(owner_id,name,description,image_path) VALUES(?,?,?,?)',[uid(),$name,trim((string)($_POST['description']??'')),$img]);redirect('index.php?page=world&id='.db()->lastInsertId());
  }
  if($act==='entry'){
   $wid=(int)($_POST['world_id']??0);if(!mine_world($wid))throw new RuntimeException('Mundo indisponível.');
   $types=['region','location','lore','npc','item','creature','chapter','quest','faction','scene','note'];
   $type=(string)($_POST['type']??'note');$title=trim((string)($_POST['title']??''));
   if(!in_array($type,$types,true)||$title===''||mb_strlen($title)>180)throw new RuntimeException('Tipo ou título inválido.');
   $parent=(int)($_POST['parent_id']??0);
   if($parent&&!one('SELECT id FROM entries WHERE id=? AND world_id=?',[$parent,$wid]))throw new RuntimeException('Registro pai não pertence a este mundo.');
   $img=upload_image('image');
   q('INSERT INTO entries(world_id,author_id,type,title,body,image_path,visibility,parent_id) VALUES(?,?,?,?,?,?,?,?)',[
    $wid,uid(),$type,$title,trim((string)($_POST['body']??'')),$img,($_POST['visibility']??'gm')==='public'?'public':'gm',$parent?:null]);
   redirect('index.php?page=world&id='.$wid);
  }
  if($act==='world_update'){
   $wid=(int)($_POST['world_id']??0);if(!mine_world($wid))throw new RuntimeException('Mundo não autorizado.');
   $name=trim((string)($_POST['name']??''));if($name===''||mb_strlen($name)>150)throw new RuntimeException('Nome inválido.');
   $cover=upload_image('image');
   if($cover)q('UPDATE worlds SET name=?,description=?,image_path=? WHERE id=?',[$name,mb_substr((string)($_POST['description']??''),0,30000),$cover,$wid]);
   else q('UPDATE worlds SET name=?,description=? WHERE id=?',[$name,mb_substr((string)($_POST['description']??''),0,30000),$wid]);
   redirect('index.php?page=world&id='.$wid);
  }
  if($act==='entry_update'){
   $wid=(int)($_POST['world_id']??0);if(!mine_world($wid))throw new RuntimeException('Mundo não autorizado.');
   $id=(int)($_POST['entry_id']??0);$entry=one('SELECT id FROM entries WHERE id=? AND world_id=?',[$id,$wid]);
   if(!$entry)throw new RuntimeException('Registro não encontrado.');
   $types=['region','location','lore','npc','item','creature','chapter','quest','faction','scene','note'];
   $type=(string)($_POST['type']??'note');$title=trim((string)($_POST['title']??''));
   if(!in_array($type,$types,true)||!$title||mb_strlen($title)>180)throw new RuntimeException('Título ou tipo inválido.');
   $parent=(int)($_POST['parent_id']??0);
   if($parent===$id)throw new RuntimeException('Um registro não pode ser pai de si mesmo.');
   if($parent&&!one('SELECT id FROM entries WHERE id=? AND world_id=?',[$parent,$wid]))throw new RuntimeException('Registro pai inválido.');
   $body=mb_substr((string)($_POST['body']??''),0,60000);
   $vis=($_POST['visibility']??'gm')==='public'?'public':'gm';
   $image=upload_image('image');
   if($image)q('UPDATE entries SET type=?,title=?,body=?,visibility=?,parent_id=?,image_path=? WHERE id=? AND world_id=?',[$type,$title,$body,$vis,$parent?:null,$image,$id,$wid]);
   else q('UPDATE entries SET type=?,title=?,body=?,visibility=?,parent_id=? WHERE id=? AND world_id=?',[$type,$title,$body,$vis,$parent?:null,$id,$wid]);
   redirect('index.php?page=world&id='.$wid);
  }
  if($act==='entry_delete'){
   $wid=(int)($_POST['world_id']??0);if(!mine_world($wid))throw new RuntimeException('Mundo não autorizado.');
   q('DELETE FROM entries WHERE id=? AND world_id=?',[(int)($_POST['entry_id']??0),$wid]);
   redirect('index.php?page=world&id='.$wid);
  }
  if($act==='campaign'){
   $wid=(int)($_POST['world_id']??0);if(!mine_world($wid))throw new RuntimeException('Mundo indisponível.');
   $title=trim((string)($_POST['title']??''));if($title===''||mb_strlen($title)>180)throw new RuntimeException('Título inválido.');
   $code=strtoupper(bin2hex(random_bytes(5)));
   q('INSERT INTO campaigns(world_id,gm_id,title,invite_code) VALUES(?,?,?,?)',[$wid,uid(),$title,$code]);
   $id=(int)db()->lastInsertId();q('INSERT INTO members(campaign_id,user_id) VALUES(?,?)',[$id,uid()]);
   redirect('index.php?page=table&id='.$id);
  }
  if($act==='join'){
   $code=strtoupper(trim((string)($_POST['code']??'')));
   $c=one('SELECT id FROM campaigns WHERE invite_code=?',[$code]);if(!$c)throw new RuntimeException('Convite inválido.');
   q('INSERT IGNORE INTO members(campaign_id,user_id) VALUES(?,?)',[$c['id'],uid()]);
   redirect('index.php?page=table&id='.$c['id']);
  }
  if($act==='character'){
   $id=(int)($_POST['campaign_id']??0);$c=campaign($id);if(!$c)throw new RuntimeException('Campanha indisponível.');
   $name=trim((string)($_POST['name']??''));if(!$name||mb_strlen($name)>150)throw new RuntimeException('Nome inválido.');
   q('INSERT INTO characters(campaign_id,user_id,name,ancestry,class_name) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),ancestry=VALUES(ancestry),class_name=VALUES(class_name)',[
    $id,uid(),$name,mb_substr((string)($_POST['ancestry']??''),0,120),mb_substr((string)($_POST['class_name']??''),0,120)]);
   redirect('index.php?page=table&id='.$id);
  }
  if($act==='character_stats'){
   $id=(int)($_POST['campaign_id']??0);$c=campaign($id);if(!$c)throw new RuntimeException('Campanha indisponível.');
   $ch=one('SELECT * FROM characters WHERE campaign_id=? AND user_id=?',[$id,uid()]);if(!$ch)throw new RuntimeException('Crie seu personagem antes.');
   $fields=['agility','strength','finesse','instinct','presence','knowledge','hp','hp_max','stress','stress_max','hope','evasion','armor','level_no'];
   $values=[];foreach($fields as $f){$values[$f]=max(-5,min(100,(int)($_POST[$f]??$ch[$f])));}
   foreach(['hp','stress','armor'] as $f)$values[$f]=max(0,$values[$f]);
   $hopeCap=6-(int)(one('SELECT hope_slots_lost FROM character_rules WHERE character_id=?',[$ch['id']])['hope_slots_lost']??0);
   $values['hope']=max(0,min($hopeCap,$values['hope']));$values['level_no']=max(1,min(10,$values['level_no']));
   $sets=implode(',',array_map(fn($f)=>"$f=?",$fields));
   q("UPDATE characters SET $sets,notes=? WHERE id=?",array_merge(array_values($values),[mb_substr((string)($_POST['notes']??''),0,20000),$ch['id']]));
   redirect('index.php?page=table&id='.$id);
  }
  if($act==='map'){
   $id=(int)($_POST['campaign_id']??0);$c=campaign($id);if(!$c||$c['gm_id']!=uid())throw new RuntimeException('Acesso restrito à mestra.');
   $img=upload_image('image');if(!$img)throw new RuntimeException('Envie uma imagem de mapa.');
   q('UPDATE campaigns SET current_map=?,revision=revision+1 WHERE id=?',[$img,$id]);redirect('index.php?page=table&id='.$id);
  }
  if($act==='session_notes'){
   $id=(int)($_POST['campaign_id']??0);$c=campaign($id);if(!$c||$c['gm_id']!=uid())throw new RuntimeException('Acesso restrito à mestra.');
   q('UPDATE campaigns SET session_notes=?,revision=revision+1 WHERE id=?',[mb_substr((string)($_POST['notes']??''),0,20000),$id]);redirect('index.php?page=table&id='.$id);
  }
  throw new RuntimeException('Ação desconhecida.');
 }catch(Throwable $ex){$GLOBALS['error']=$ex->getMessage();}
}
