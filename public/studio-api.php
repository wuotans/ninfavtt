<?php
declare(strict_types=1);
$root=is_dir(__DIR__.'/app')?__DIR__:dirname(__DIR__);
require $root.'/app/bootstrap.php';
if (!uid()) json_out(['error'=>'Autenticação necessária'],401);
$cid=(int)($_REQUEST['campaign_id']??0);
$c=campaign($cid);
if (!$c) json_out(['error'=>'Campanha não autorizada'],403);
$isGm=(int)$c['gm_id']===uid();
function only_gm(bool $isGm): void {if(!$isGm)throw new RuntimeException('Somente a mestra pode realizar esta ação.');}
function field_int(string $key,int $min,int $max,int $default=0): int {return max($min,min($max,(int)($_POST[$key]??$default)));}
function field_text(string $key,int $length=160): string {return mb_substr(trim((string)($_POST[$key]??'')),0,$length);}
function belongs_scene(int $id,int $cid): array {$s=one('SELECT * FROM campaign_scenes WHERE id=? AND campaign_id=?',[$id,$cid]);if(!$s)throw new RuntimeException('Cena inexistente.');return $s;}
function belongs_char(int $id,int $cid,bool $isGm): array {
 $ch=one('SELECT * FROM characters WHERE id=? AND campaign_id=?',[$id,$cid]);
 if(!$ch||(!$isGm&&(int)$ch['user_id']!==uid()))throw new RuntimeException('Personagem não autorizado.');
 return $ch;
}
function game_event(int $cid,string $type,string $message): void {
 q('INSERT INTO campaign_events(campaign_id,actor_id,event_type,message) VALUES(?,?,?,?)',[$cid,uid(),$type,$message]);
}
function game_revision(int $cid): void {q('UPDATE campaigns SET revision=revision+1 WHERE id=?',[$cid]);}
function state_init(int $cid): void {q('INSERT IGNORE INTO campaign_state(campaign_id) VALUES(?)',[$cid]);}
function rule_init(int $characterId): void {q('INSERT IGNORE INTO character_rules(character_id) VALUES(?)',[$characterId]);}
function validate_xy(mixed $x,mixed $y): array {
 if(!is_numeric($x)||!is_numeric($y))throw new RuntimeException('Coordenadas inválidas.');
 return [round(max(0,min(1,(float)$x)),4),round(max(0,min(1,(float)$y)),4)];
}
function campaign_state_payload(array $c,bool $isGm): array {
 state_init((int)$c['id']);
 $meta=one('SELECT * FROM campaign_state WHERE campaign_id=?',[$c['id']]);
 $scenes=all('SELECT id,name,image_path,grid_size FROM campaign_scenes WHERE campaign_id=? ORDER BY id DESC',[$c['id']]);
 $sid=(int)($meta['active_scene_id']??0);
 $scene=$sid?one('SELECT * FROM campaign_scenes WHERE id=? AND campaign_id=?',[$sid,$c['id']]):null;
 if(!$scene&&$scenes){$scene=one('SELECT * FROM campaign_scenes WHERE id=?',[$scenes[0]['id']]);}
 $objects=$scene?all('SELECT id,kind,label,payload_json,visible_to_players FROM scene_objects WHERE scene_id=?'.($isGm?'':' AND visible_to_players=1').' ORDER BY id',[$scene['id']]):[];
 foreach($objects as &$object){$object['payload']=json_decode($object['payload_json'],true)??[];unset($object['payload_json']);}unset($object);
 $foeSql='SELECT id,name,tier,difficulty,hp,hp_max,stress,major_threshold,severe_threshold,x,y,visible_to_players,scene_id FROM adversaries WHERE campaign_id=?';
 if($scene)$foeSql.=' AND (scene_id=? OR scene_id IS NULL)';
 else $foeSql.=' AND scene_id IS NULL';
 if(!$isGm)$foeSql.=' AND visible_to_players=1';
 $foes=all($foeSql,$scene?[$c['id'],$scene['id']]:[$c['id']]);
 $chars=all('SELECT c.id,c.user_id,c.name,c.class_name,c.hp,c.hp_max,c.stress,c.stress_max,c.hope,c.armor,c.x,c.y,r.major_threshold,r.severe_threshold,r.armor_max,r.armor_marked,r.death_status FROM characters c LEFT JOIN character_rules r ON r.character_id=c.id WHERE c.campaign_id=?',[$c['id']]);
 $pending=all('SELECT t.*,a.name initiator_name,a.user_id initiator_user_id,b.name partner_name FROM tag_team_rolls t JOIN characters a ON a.id=t.initiator_id JOIN characters b ON b.id=t.partner_id WHERE t.campaign_id=? AND t.chosen IS NULL'.($isGm?'':' AND (a.user_id=? OR b.user_id=?)').' ORDER BY t.id DESC LIMIT 8',$isGm?[$c['id']]:[$c['id'],uid(),uid()]);
 $clocks=all('SELECT id,title,progress,target,is_public FROM countdowns WHERE campaign_id=?'.($isGm?'':' AND is_public=1').' ORDER BY id',[$c['id']]);
 $sceneData=$scene?['id'=>(int)$scene['id'],'name'=>$scene['name'],'map'=>$scene['image_path']?url($scene['image_path']):null,'fog'=>json_decode((string)$scene['fog_json'],true)??[],'grid_size'=>(int)$scene['grid_size']]:null;
 return ['scene'=>$sceneData,'scenes'=>$scenes,'objects'=>$objects,'adversaries'=>$foes,'characters'=>$chars,'clocks'=>$clocks,'fear'=>(int)$meta['fear'],'spotlight'=>$meta['spotlight'],'session_no'=>(int)$meta['session_no'],'rest_index'=>(int)$meta['rest_index'],'rest_kind'=>$meta['rest_kind'],'tag_team_pending'=>$pending,'is_gm'=>$isGm];
}
$act=(string)($_REQUEST['action']??'state');
if($_SERVER['REQUEST_METHOD']==='GET'){
 if($act!=='state')json_out(['error'=>'Método não permitido'],405);
 try{json_out(campaign_state_payload($c,$isGm));}catch(Throwable $ex){json_out(['error'=>'Importe a migração database/schema-v2.sql antes de usar o estúdio.'],503);}
}
if($_SERVER['REQUEST_METHOD']!=='POST')json_out(['error'=>'Método não permitido'],405);
try{
 check_csrf();
 state_init($cid);
 if($act==='scene_create'){
  only_gm($isGm);
  $name=field_text('name',180);if(!$name)throw new RuntimeException('Informe o nome da cena.');
  $img=upload_image('image');if(!$img)throw new RuntimeException('Selecione uma imagem de mapa.');
  q('INSERT INTO campaign_scenes(campaign_id,name,image_path) VALUES(?,?,?)',[$cid,$name,$img]);
  $id=(int)db()->lastInsertId();q('UPDATE campaign_state SET active_scene_id=? WHERE campaign_id=?',[$id,$cid]);
  game_event($cid,'scene','Cena aberta: '.$name);game_revision($cid);json_out(['ok'=>true,'scene_id'=>$id]);
 }
 if($act==='scene_from_asset'){
  only_gm($isGm);
  $entry=one('SELECT id,title,image_path FROM entries WHERE id=? AND world_id=? AND image_path IS NOT NULL',[(int)($_POST['entry_id']??0),$c['world_id']]);
  if(!$entry)throw new RuntimeException('Imagem não encontrada na biblioteca do mundo.');
  $name=field_text('name',180);if(!$name)$name=$entry['title'];
  q('INSERT INTO campaign_scenes(campaign_id,name,image_path) VALUES(?,?,?)',[$cid,$name,$entry['image_path']]);
  $id=(int)db()->lastInsertId();
  q('UPDATE campaign_state SET active_scene_id=? WHERE campaign_id=?',[$id,$cid]);
  game_event($cid,'scene','Cena preparada com arte da biblioteca: '.$name);
  game_revision($cid);json_out(['ok'=>true,'scene_id'=>$id]);
 }
 if($act==='scene_switch'){
  only_gm($isGm);$s=belongs_scene((int)($_POST['scene_id']??0),$cid);
  q('UPDATE campaign_state SET active_scene_id=? WHERE campaign_id=?',[$s['id'],$cid]);
  game_event($cid,'scene','A mestra abriu a cena '.$s['name']);game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='fog'){
  only_gm($isGm);$scene=belongs_scene((int)($_POST['scene_id']??0),$cid);
  $cells=json_decode((string)($_POST['cells']??''),true);
  if(!is_array($cells)||count($cells)!==384)throw new RuntimeException('Máscara de neblina inválida.');
  foreach($cells as $i=>$v){if(!in_array($v,[0,1],true))throw new RuntimeException('Células inválidas.');}
  q('UPDATE campaign_scenes SET fog_json=? WHERE id=?',[json_encode(array_values($cells)),$scene['id']]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='object_create'){
  only_gm($isGm);$scene=belongs_scene((int)($_POST['scene_id']??0),$cid);
  $kind=field_text('kind',30);if(!in_array($kind,['marker','wall','light','drawing','shape'],true))throw new RuntimeException('Ferramenta inválida.');
  $data=json_decode((string)($_POST['payload']??''),true);
  if(!is_array($data))throw new RuntimeException('Dados inválidos.');
  if(in_array($kind,['marker','light'],true)){[$data['x'],$data['y']]=validate_xy($data['x']??null,$data['y']??null);}
  else {
   $p=$data['points']??null;if(!is_array($p)||count($p)<2||count($p)>64)throw new RuntimeException('Traço inválido.');
   $data['points']=array_map(static fn($xy)=>validate_xy($xy[0]??null,$xy[1]??null),$p);
  }
  $data['color']=preg_match('/^#[a-fA-F0-9]{6}$/',(string)($data['color']??''))?$data['color']:'#f1cf88';
  $data['radius']=max(0.03,min(.6,(float)($data['radius']??.16)));
  $label=field_text('label',180);
  q('INSERT INTO scene_objects(scene_id,kind,label,payload_json,visible_to_players) VALUES(?,?,?,?,?)',[$scene['id'],$kind,$label,json_encode($data),field_int('visible',0,1,1)]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='object_delete'){
  only_gm($isGm);
  q('DELETE o FROM scene_objects o INNER JOIN campaign_scenes s ON s.id=o.scene_id WHERE o.id=? AND s.campaign_id=?',[(int)($_POST['object_id']??0),$cid]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='token_move'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  [$x,$y]=validate_xy($_POST['x']??null,$_POST['y']??null);
  q('UPDATE characters SET x=?,y=? WHERE id=?',[$x,$y,$ch['id']]);game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='darkness'){
  only_gm($isGm);$s=belongs_scene((int)($_POST['scene_id']??0),$cid);
  $on=field_int('enabled',0,1,0);
  $existing=one("SELECT id FROM scene_objects WHERE scene_id=? AND kind='shape' AND label='scene-darkness' LIMIT 1",[$s['id']]);
  if($existing)q('UPDATE scene_objects SET payload_json=?,visible_to_players=1 WHERE id=?',[json_encode(['on'=>$on]),$existing['id']]);
  else q("INSERT INTO scene_objects(scene_id,kind,label,payload_json,visible_to_players) VALUES(?,'shape','scene-darkness',?,1)",[$s['id'],json_encode(['on'=>$on])]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='scene_delete'){
  only_gm($isGm);$s=belongs_scene((int)($_POST['scene_id']??0),$cid);
  q('UPDATE campaign_state SET active_scene_id=NULL WHERE campaign_id=? AND active_scene_id=?',[$cid,$s['id']]);
  q('DELETE FROM campaign_scenes WHERE id=?',[$s['id']]);game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='fear_spotlight'){
  only_gm($isGm);
  $delta=field_int('fear_delta',-20,20,0);$name=field_text('spotlight',150);
  q('UPDATE campaign_state SET fear=GREATEST(0,LEAST(99,fear+?)),spotlight=? WHERE campaign_id=?',[$delta,$name,$cid]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='new_session'){
  only_gm($isGm);
  q('UPDATE campaign_state SET session_no=session_no+1 WHERE campaign_id=?',[$cid]);
  q('DELETE FROM tag_team_rolls WHERE campaign_id=? AND chosen IS NULL',[$cid]);
  q('UPDATE character_rules r INNER JOIN characters c ON c.id=r.character_id SET r.tag_team_used=0 WHERE c.campaign_id=?',[$cid]);
  game_event($cid,'session','Nova sessão iniciada.');game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='character_rules'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);rule_init((int)$ch['id']);
  $major=field_int('major',1,150,8);$severe=field_int('severe',$major+1,300,14);
  $max=field_int('armor_max',0,30,0);$marked=field_int('armor_marked',0,$max,0);
  $exp=field_text('experiences',2000);$conditions=field_text('conditions',2000);
  q('UPDATE character_rules SET major_threshold=?,severe_threshold=?,armor_max=?,armor_marked=?,experiences_json=?,conditions_json=? WHERE character_id=?',[$major,$severe,$max,$marked,$exp,$conditions,$ch['id']]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='damage'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);rule_init((int)$ch['id']);
  $r=one('SELECT * FROM character_rules WHERE character_id=?',[$ch['id']]);
  $amount=field_int('amount',0,10000);
  $armor=field_int('use_armor',0,1);
  $massive=field_int('massive',0,1,0)===1;
  $severity=$massive&&$amount>=2*(int)$r['severe_threshold']?4:($amount>=(int)$r['severe_threshold']?3:($amount>=(int)$r['major_threshold']?2:1));
  $reduced=false;
  if($armor&&(int)$r['armor_marked']<(int)$r['armor_max']){
   $severity=max(0,$severity-1);$reduced=true;
   q('UPDATE character_rules SET armor_marked=armor_marked+1 WHERE character_id=?',[$ch['id']]);
  }
  q('UPDATE characters SET hp=LEAST(hp_max,hp+?) WHERE id=?',[$severity,$ch['id']]);
  game_event($cid,'damage',$ch['name'].' recebeu '.$amount.' de dano: '.$severity.' HP marcado'.($reduced?' (armadura utilizada)':'').'.');
  game_revision($cid);json_out(['ok'=>true,'marked'=>$severity,'armor_used'=>$reduced]);
 }
 if($act==='adversary_damage'){
  only_gm($isGm);$id=(int)($_POST['adversary_id']??0);
  $foe=one('SELECT * FROM adversaries WHERE id=? AND campaign_id=?',[$id,$cid]);if(!$foe)throw new RuntimeException('Inimigo inválido.');
  $amount=field_int('amount',0,10000);
  $severity=$amount>=(int)$foe['severe_threshold']?3:($amount>=(int)$foe['major_threshold']?2:1);
  q('UPDATE adversaries SET hp=LEAST(hp_max,hp+?) WHERE id=?',[$severity,$id]);
  game_event($cid,'damage',$foe['name'].' recebeu '.$amount.' de dano e marcou '.$severity.' HP.');
  game_revision($cid);json_out(['ok'=>true,'marked'=>$severity]);
 }
 if($act==='damage_roll'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  $notation=strtolower(preg_replace('/\\s+/','',field_text('notation',32)));
  if(!preg_match('/^(\\d{1,2})d(4|6|8|10|12|20)([+-]\\d{1,3})?$/',$notation,$matches))throw new RuntimeException('Use um formato como 2d8+3, com até 20 dados.');
  $number=(int)$matches[1];$sides=(int)$matches[2];
  if($number<1||$number>20)throw new RuntimeException('Limite de 1 a 20 dados.');
  $modifier=max(-100,min(100,(int)($matches[3]??0)));$critical=field_int('critical',0,1,0)===1;
  $results=[];for($i=0;$i<$number;$i++)$results[]=random_int(1,$sides);
  $bonus=$critical?$number*$sides:0;
  $damage=max(0,array_sum($results)+$modifier+$bonus);
  game_event($cid,'damage_roll',$ch['name'].' rolou '.$notation.($critical?' crítico':'').': ['.implode(', ',$results).']'.($bonus?' + crítico '.$bonus:'').' = '.$damage.' de dano.');
  game_revision($cid);json_out(['ok'=>true,'damage'=>$damage,'dice'=>$results,'critical_bonus'=>$bonus]);
 }
 if($act==='resources'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  foreach(['hp'=>'hp_max','stress'=>'stress_max','hope'=>null] as $column=>$maxCol){
   if(!array_key_exists($column,$_POST))continue;
   $limit=$maxCol?(int)$ch[$maxCol]:max(0,6-(int)(one('SELECT hope_slots_lost FROM character_rules WHERE character_id=?',[$ch['id']])['hope_slots_lost']??0));
   q("UPDATE characters SET $column=? WHERE id=?",[field_int($column,0,$limit),$ch['id']]);
  }
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='adversary_create'){
  only_gm($isGm);$name=field_text('name',160);if(!$name)throw new RuntimeException('Nome obrigatório.');
  $sid=(int)($_POST['scene_id']??0);if($sid)belongs_scene($sid,$cid);
  $img=upload_image('image');
  q('INSERT INTO adversaries(campaign_id,scene_id,name,tier,difficulty,hp_max,major_threshold,severe_threshold,notes,image_path,visible_to_players) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[
   $cid,$sid?:null,$name,field_int('tier',1,4,1),field_int('difficulty',1,40,12),field_int('hp_max',1,100,4),field_int('major',1,200,8),field_int('severe',2,300,14),field_text('notes',5000),$img,field_int('visible',0,1,0)]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='adversary_update'){
  only_gm($isGm);$id=(int)($_POST['adversary_id']??0);
  $foe=one('SELECT * FROM adversaries WHERE id=? AND campaign_id=?',[$id,$cid]);if(!$foe)throw new RuntimeException('Inimigo não encontrado.');
  [$x,$y]=validate_xy($_POST['x']??$foe['x'],$_POST['y']??$foe['y']);
  q('UPDATE adversaries SET hp=?,stress=?,visible_to_players=?,x=?,y=? WHERE id=?',[
   field_int('hp',0,(int)$foe['hp_max'],(int)$foe['hp']),field_int('stress',0,99,(int)$foe['stress']),field_int('visible',0,1,(int)$foe['visible_to_players']),$x,$y,$id]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='clock_create'){
  only_gm($isGm);$name=field_text('title',180);if(!$name)throw new RuntimeException('Informe um título.');
  q('INSERT INTO countdowns(campaign_id,title,target,is_public) VALUES(?,?,?,?)',[$cid,$name,field_int('target',1,100,6),field_int('public',0,1,1)]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='clock_tick'){
  only_gm($isGm);$id=(int)($_POST['clock_id']??0);
  q('UPDATE countdowns SET progress=GREATEST(0,LEAST(target,progress+?)) WHERE id=? AND campaign_id=?',[field_int('delta',-10,10,1),$id,$cid]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='card_create'){
  only_gm($isGm);$name=field_text('name',160);if(!$name)throw new RuntimeException('Nome obrigatório.');
  q('INSERT INTO domain_cards(world_id,name,domain_name,level_no,type_name,description,hope_cost,stress_cost,image_path) VALUES(?,?,?,?,?,?,?,?,?)',[
   $c['world_id'],$name,field_text('domain',100),field_int('level',1,10,1),field_text('type',60),field_text('description',6000),
   field_int('hope_cost',0,6),field_int('stress_cost',0,6),upload_image('image')]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='card_zone'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  $card=(int)($_POST['card_id']??0);
  if(!one('SELECT id FROM domain_cards WHERE id=? AND world_id=?',[$card,$c['world_id']]))throw new RuntimeException('Carta não pertence ao mundo.');
  $zone=field_text('zone',20);
  if($zone==='remove')q('DELETE FROM character_cards WHERE character_id=? AND card_id=?',[$ch['id'],$card]);
  else{
   if(!in_array($zone,['loadout','vault'],true))throw new RuntimeException('Zona inválida.');
   $current=(int)one('SELECT COUNT(*) n FROM character_cards WHERE character_id=? AND zone=? AND card_id<>?',[$ch['id'],'loadout',$card])['n'];
   if($zone==='loadout'&&$current>=5)throw new RuntimeException('Loadout limitado a cinco cartas.');
   q('INSERT INTO character_cards(character_id,card_id,zone) VALUES(?,?,?) ON DUPLICATE KEY UPDATE zone=VALUES(zone)',[$ch['id'],$card,$zone]);
  }
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='card_use'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  $card=one('SELECT d.* FROM domain_cards d INNER JOIN character_cards cc ON cc.card_id=d.id WHERE cc.character_id=? AND cc.zone=? AND d.id=?',[$ch['id'],'loadout',(int)($_POST['card_id']??0)]);
  if(!$card)throw new RuntimeException('A carta deve estar no Loadout.');
  if($ch['hope']<$card['hope_cost']||$ch['stress']+$card['stress_cost']>$ch['stress_max'])throw new RuntimeException('Recursos insuficientes.');
  q('UPDATE characters SET hope=hope-?,stress=stress+? WHERE id=?',[$card['hope_cost'],$card['stress_cost'],$ch['id']]);
  game_event($cid,'card',$ch['name'].' usou '.$card['name'].'.');
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='inventory_add'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);$name=field_text('name',160);if(!$name)throw new RuntimeException('Informe o item.');
  q('INSERT INTO character_inventory(character_id,item_name,quantity,note) VALUES(?,?,?,?)',[$ch['id'],$name,field_int('quantity',1,999,1),field_text('note',1500)]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='inventory_update'){
  $item=one('SELECT i.*,ch.user_id FROM character_inventory i JOIN characters ch ON ch.id=i.character_id WHERE i.id=? AND ch.campaign_id=?',[(int)($_POST['item_id']??0),$cid]);
  if(!$item||(!$isGm&&(int)$item['user_id']!==uid()))throw new RuntimeException('Item não autorizado.');
  $quantity=field_int('quantity',0,999);
  if($quantity===0)q('DELETE FROM character_inventory WHERE id=?',[$item['id']]);
  else q('UPDATE character_inventory SET quantity=? WHERE id=?',[$quantity,$item['id']]);
  game_revision($cid);json_out(['ok'=>true]);
 }
 if($act==='rest_start'){
  only_gm($isGm);
  $kind=field_text('kind',12);if(!in_array($kind,['short','long'],true))throw new RuntimeException('Tipo de descanso inválido.');
  $meta=one('SELECT * FROM campaign_state WHERE campaign_id=?',[$cid]);
  if($kind==='short'&&(int)$meta['short_rest_streak']>=3)throw new RuntimeException('Após três descansos curtos, o próximo deve ser longo.');
  $pcs=(int)one('SELECT COUNT(*) n FROM characters WHERE campaign_id=?',[$cid])['n'];
  $fear=random_int(1,4)+($kind==='long'?$pcs:0);
  q('UPDATE campaign_state SET rest_index=rest_index+1,rest_kind=?,short_rest_streak=?,fear=LEAST(99,fear+?) WHERE campaign_id=?',[
    $kind,$kind==='short'?(int)$meta['short_rest_streak']+1:0,$fear,$cid]);
  game_event($cid,'rest','A mestra iniciou descanso '.($kind==='short'?'curto':'longo').'. Fear +'.$fear.'. Cada personagem pode escolher até duas ações.');
  game_revision($cid);json_out(['ok'=>true,'fear'=>$fear]);
 }
 if($act==='downtime'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  $meta=one('SELECT rest_index,rest_kind FROM campaign_state WHERE campaign_id=?',[$cid]);
  $kind=(string)$meta['rest_kind'];$rest=(int)$meta['rest_index'];
  if($rest===0||!in_array($kind,['short','long'],true))throw new RuntimeException('A mestra precisa iniciar um descanso.');
  $move=field_text('move',30);
  if(!in_array($move,['wounds','stress','armor','prepare','project'],true)||($move==='project'&&$kind!=='long'))throw new RuntimeException('Ação de descanso inválida.');
  $tier=(int)$ch['level_no']<=2?1:((int)$ch['level_no']<=4?2:((int)$ch['level_no']<=7?3:4));
  $amount=($move==='prepare'||$move==='project')?1:($kind==='long'?1000:random_int(1,4)+$tier);
  rule_init((int)$ch['id']);
  $reservation=q('UPDATE character_rules SET rest_moves=IF(rest_index=?,rest_moves+1,1),rest_index=? WHERE character_id=? AND (rest_index<>? OR rest_moves<2)',[$rest,$rest,$ch['id'],$rest]);
  if(!$reservation->rowCount())throw new RuntimeException('Este personagem já realizou duas ações neste descanso.');
  if($move==='wounds')q('UPDATE characters SET hp=GREATEST(0,hp-?) WHERE id=?',[$amount,$ch['id']]);
  elseif($move==='stress')q('UPDATE characters SET stress=GREATEST(0,stress-?) WHERE id=?',[$amount,$ch['id']]);
  elseif($move==='armor')q('UPDATE character_rules SET armor_marked=GREATEST(0,armor_marked-?) WHERE character_id=?',[$amount,$ch['id']]);
  elseif($move==='prepare')q('UPDATE characters SET hope=LEAST(6-COALESCE((SELECT hope_slots_lost FROM character_rules WHERE character_id=?),0),hope+1) WHERE id=?',[$ch['id'],$ch['id']]);
  if($kind==='long')q("UPDATE character_rules SET death_status='alive' WHERE character_id=? AND death_status='unconscious'",[$ch['id']]);
  game_event($cid,'downtime',$ch['name'].' realizou '.$move.' em descanso '.$kind.' ('.($amount===1000?'completo':$amount).').');
  game_revision($cid);json_out(['ok'=>true,'amount'=>$amount]);
 }
 if($act==='tag_team'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  $partner=(int)($_POST['partner_id']??0);
  if($partner===(int)$ch['id']||!one('SELECT id FROM characters WHERE id=? AND campaign_id=?',[$partner,$cid]))throw new RuntimeException('Escolha outro personagem.');
  $difficulty=field_int('difficulty',1,40,12);$m1=field_int('modifier',-20,20);$m2=field_int('partner_modifier',-20,20);
  rule_init((int)$ch['id']);$rule=one('SELECT * FROM character_rules WHERE character_id=?',[$ch['id']]);
  if((int)$rule['tag_team_used']||(int)$ch['hope']<3)throw new RuntimeException('Tag Team indisponível nesta sessão ou Hope insuficiente.');
  db()->beginTransaction();
  try{
   $updated=q('UPDATE characters SET hope=hope-3 WHERE id=? AND hope>=3',[$ch['id']]);
   $limited=q('UPDATE character_rules SET tag_team_used=1 WHERE character_id=? AND tag_team_used=0',[$ch['id']]);
   if(!$updated->rowCount()||!$limited->rowCount())throw new RuntimeException('Tag Team não está mais disponível.');
   $h1=random_int(1,12);$f1=random_int(1,12);$h2=random_int(1,12);$f2=random_int(1,12);
   q('INSERT INTO tag_team_rolls(campaign_id,initiator_id,partner_id,leader_hope,leader_fear,leader_modifier,partner_hope,partner_fear,partner_modifier,difficulty) VALUES(?,?,?,?,?,?,?,?,?,?)',[
    $cid,$ch['id'],$partner,$h1,$f1,$m1,$h2,$f2,$m2,$difficulty]);
   $rollId=(int)db()->lastInsertId();db()->commit();
  }catch(Throwable $ex){db()->rollBack();throw $ex;}
  game_event($cid,'tag_team',$ch['name'].' começou Tag Team. Os dois resultados estão disponíveis para escolha.');
  game_revision($cid);
  json_out(['ok'=>true,'roll_id'=>$rollId,'leader'=>['hope'=>$h1,'fear'=>$f1,'total'=>$h1+$f1+$m1],'partner'=>['hope'=>$h2,'fear'=>$f2,'total'=>$h2+$f2+$m2]]);
 }
 if($act==='tag_team_resolve'){
  $id=(int)($_POST['roll_id']??0);$choice=field_text('choice',12);
  if(!in_array($choice,['leader','partner'],true))throw new RuntimeException('Resultado inválido.');
  $roll=one('SELECT t.*,ch.user_id FROM tag_team_rolls t JOIN characters ch ON ch.id=t.initiator_id WHERE t.id=? AND t.campaign_id=?',[$id,$cid]);
  if(!$roll||$roll['chosen']!==null||(!$isGm&&(int)$roll['user_id']!==uid()))throw new RuntimeException('Tag Team já resolvido ou indisponível.');
  db()->beginTransaction();
  try{
   $changed=q('UPDATE tag_team_rolls SET chosen=? WHERE id=? AND chosen IS NULL',[$choice,$id]);
   if(!$changed->rowCount())throw new RuntimeException('Tag Team já resolvido.');
   $h=(int)$roll[$choice.'_hope'];$f=(int)$roll[$choice.'_fear'];
   $total=$h+$f+(int)$roll[$choice.'_modifier'];$crit=$h===$f;
   $fearGain=$f>$h?2:0;
   if($h>$f||$crit){
    q('UPDATE characters SET hope=LEAST(6-COALESCE((SELECT hope_slots_lost FROM character_rules WHERE character_id=characters.id),0),hope+1)'.($crit?',stress=GREATEST(0,stress-1)':'').' WHERE id IN (?,?)',[$roll['initiator_id'],$roll['partner_id']]);
   }
   if($fearGain)q('UPDATE campaign_state SET fear=LEAST(99,fear+?) WHERE campaign_id=?',[$fearGain,$cid]);
   $outcome=$crit?'Sucesso crítico':($total>=(int)$roll['difficulty']?'Sucesso':'Falha').' com '.($h>$f?'Hope':'Fear');
   q('INSERT INTO rolls(campaign_id,user_id,character_id,action_name,hope_die,fear_die,modifier,difficulty,total,outcome) SELECT ?,ch.user_id,ch.id,?,?,?,?,?,?,? FROM characters ch WHERE ch.id IN (?,?)',[
     $cid,'Tag Team',$h,$f,(int)$roll[$choice.'_modifier'],(int)$roll['difficulty'],$total,$outcome,$roll['initiator_id'],$roll['partner_id']]);
   db()->commit();
  }catch(Throwable $ex){db()->rollBack();throw $ex;}
  game_event($cid,'tag_team','Tag Team resolvido: '.$outcome.' ('.$total.' vs '.$roll['difficulty'].').');
  game_revision($cid);json_out(['ok'=>true,'total'=>$total,'outcome'=>$outcome,'fear_gain'=>$fearGain]);
 }
 if($act==='death_move'){
  $ch=belongs_char((int)($_POST['character_id']??0),$cid,$isGm);
  if((int)$ch['hp']<(int)$ch['hp_max'])throw new RuntimeException('Death Move disponível apenas com o último HP marcado.');
  $choice=field_text('choice',30);if(!in_array($choice,['blaze','avoid','risk'],true))throw new RuntimeException('Escolha inválida.');
  rule_init((int)$ch['id']);
  $rule=one('SELECT * FROM character_rules WHERE character_id=?',[$ch['id']]);
  if($rule['death_status']!=='alive')throw new RuntimeException('Death Move já resolvido ou personagem inconsciente.');
  $message='';
  if($choice==='blaze'){
   q("UPDATE character_rules SET death_status='blaze' WHERE character_id=?",[$ch['id']]);
   $message='Blaze of Glory: pode fazer uma ação final com sucesso crítico aprovado pela mestra; depois morre.';
  }elseif($choice==='avoid'){
   $die=random_int(1,12);$scar=$die<=(int)$ch['level_no'];
   q("UPDATE character_rules SET death_status='unconscious',hope_slots_lost=LEAST(6,hope_slots_lost+?) WHERE character_id=?",[$scar?1:0,$ch['id']]);
   $newLost=(int)$rule['hope_slots_lost']+($scar?1:0);
   q('UPDATE characters SET hope=LEAST(hope,?) WHERE id=?',[max(0,6-$newLost),$ch['id']]);
   if($newLost>=6)q("UPDATE character_rules SET death_status='dead' WHERE character_id=?",[$ch['id']]);
   $message='Avoid Death: d12 Hope '.$die.'. '.($scar?'Cicatriz permanente: -1 espaço de Hope.':'Sem cicatriz.').' Estado: '.($newLost>=6?'morte':'inconsciente').'.';
  }else{
   $h=random_int(1,12);$f=random_int(1,12);
   if($f>$h){
    q("UPDATE character_rules SET death_status='dead' WHERE character_id=?",[$ch['id']]);
    $message='Risk It All: Hope '.$h.' / Fear '.$f.' — personagem morreu.';
   }elseif($f===$h){
    q("UPDATE character_rules SET death_status='alive' WHERE character_id=?",[$ch['id']]);
    q('UPDATE characters SET hp=0,stress=0 WHERE id=?',[$ch['id']]);
    $message='Risk It All: duplo '.$h.'! Sucesso crítico; recupera todos os HP e Stress.';
   }else{
    $hpHeal=isset($_POST['heal_hp']) && $_POST['heal_hp']!==''?field_int('heal_hp',0,$h):min((int)$ch['hp'],$h);
    $stressHeal=$h-$hpHeal;
    q("UPDATE character_rules SET death_status='alive' WHERE character_id=?",[$ch['id']]);
    q('UPDATE characters SET hp=GREATEST(0,hp-?),stress=GREATEST(0,stress-?) WHERE id=?',[$hpHeal,$stressHeal,$ch['id']]);
    $message='Risk It All: Hope '.$h.' / Fear '.$f.' — sobreviveu, recuperou '.$hpHeal.' HP e '.$stressHeal.' Stress.';
   }
  }
  game_event($cid,'death',$ch['name'].': '.$message);game_revision($cid);json_out(['ok'=>true,'outcome'=>$message]);
 }
 if($act==='death_finalize'){
  only_gm($isGm);$ch=belongs_char((int)($_POST['character_id']??0),$cid,true);
  rule_init((int)$ch['id']);$status=field_text('status',20);
  if(!in_array($status,['alive','dead','unconscious'],true))throw new RuntimeException('Estado inválido.');
  q('UPDATE character_rules SET death_status=? WHERE character_id=?',[$status,$ch['id']]);
  game_event($cid,'death','A mestra atualizou o estado de '.$ch['name'].' para '.$status.'.');game_revision($cid);json_out(['ok'=>true]);
 }
 throw new RuntimeException('Ação desconhecida.');
}catch(Throwable $ex){json_out(['error'=>$ex instanceof RuntimeException?$ex->getMessage():'Erro ao processar ação.'],400);}
