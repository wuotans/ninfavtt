<?php
require (is_dir(__DIR__.'/app') ? __DIR__ : dirname(__DIR__)).'/app/bootstrap.php';
if(!uid())json_out(['error'=>'Autenticação necessária'],401);
$cid=(int)($_REQUEST['campaign_id']??0);$c=campaign($cid);if(!$c)json_out(['error'=>'Sem acesso à campanha'],403);
$act=(string)($_REQUEST['action']??'state');
if($_SERVER['REQUEST_METHOD']==='POST'){
 try {
  check_csrf();
  if($act==='move'){
   $ch=one('SELECT id FROM characters WHERE campaign_id=? AND user_id=?',[$cid,uid()]);
   if(!$ch)throw new RuntimeException('Seu personagem não existe.');
   $x=filter_var($_POST['x']??null,FILTER_VALIDATE_FLOAT);$y=filter_var($_POST['y']??null,FILTER_VALIDATE_FLOAT);
   if($x===false||$y===false)throw new RuntimeException('Posição inválida.');
   q('UPDATE characters SET x=?,y=? WHERE id=?',[max(0,min(1,$x)),max(0,min(1,$y)),$ch['id']]);
   q('UPDATE campaigns SET revision=revision+1 WHERE id=?',[$cid]);json_out(['ok'=>true]);
  }
  if($act==='roll'){
   $name=mb_substr(trim((string)($_POST['name']??'Ação')),0,140);
   if($name==='')throw new RuntimeException('Informe sua ação.');
   $modifier=max(-20,min(20,(int)($_POST['modifier']??0)));
   $difficulty=max(1,min(40,(int)($_POST['difficulty']??12)));
   $reaction=($_POST['reaction']??'0')==='1';
   $advantage=(string)($_POST['advantage']??'normal');
   $extra=($advantage==='adv'||$advantage==='dis')?random_int(1,6):0;
   $bonus=$advantage==='adv'?$extra:($advantage==='dis'?-$extra:0);
   $h=random_int(1,12);$f=random_int(1,12);$total=$h+$f+$modifier+$bonus;
   if($bonus!==0)$name.=' ('.($bonus>0?'vantagem +':'desvantagem ').$bonus.')';
   $critical=$h===$f;$success=$critical||$total>=$difficulty;
   $outcome=$critical?'Sucesso crítico':($success?'Sucesso':'Falha').' com '.($h>$f?'Hope':'Fear');
   if($reaction)$outcome='Reação: '.$outcome;
   $ch=one('SELECT id,hope FROM characters WHERE campaign_id=? AND user_id=?',[$cid,uid()]);
   q('INSERT INTO rolls(campaign_id,user_id,character_id,action_name,hope_die,fear_die,modifier,difficulty,total,outcome) VALUES(?,?,?,?,?,?,?,?,?,?)',[$cid,uid(),$ch['id']??null,$name,$h,$f,$modifier+$bonus,$difficulty,$total,$outcome]);
   if(!$reaction){
    if($ch&&($h>$f||$critical))q('UPDATE characters SET hope=LEAST(6-COALESCE((SELECT hope_slots_lost FROM character_rules WHERE character_id=?),0),hope+1)'.($critical?',stress=GREATEST(0,stress-1)':'').' WHERE id=?',[$ch['id'],$ch['id']]);
    if($f>$h){q('INSERT IGNORE INTO campaign_state(campaign_id) VALUES(?)',[$cid]);q('UPDATE campaign_state SET fear=LEAST(99,fear+1) WHERE campaign_id=?',[$cid]);}
   }
   q('UPDATE campaigns SET revision=revision+1 WHERE id=?',[$cid]);
   json_out(['ok'=>true,'roll'=>['hope'=>$h,'fear'=>$f,'total'=>$total,'outcome'=>$outcome,'reaction'=>$reaction,'bonus_die'=>$bonus]]);
  }
  if($act==='event'){
   $message=trim((string)($_POST['message']??''));if(!$message||mb_strlen($message)>1000)throw new RuntimeException('Mensagem inválida.');
   q('INSERT INTO campaign_events(campaign_id,actor_id,event_type,message) VALUES(?,?,?,?)',[$cid,uid(),'chat',$message]);
   q('UPDATE campaigns SET revision=revision+1 WHERE id=?',[$cid]);json_out(['ok'=>true]);
  }
  throw new RuntimeException('Ação desconhecida.');
 }catch(Throwable $ex){json_out(['error'=>$ex->getMessage()],400);}
}
if($act!=='state')json_out(['error'=>'Ação inválida'],400);
$tokens=all('SELECT c.id,c.user_id,c.name,c.class_name,c.hp,c.hp_max,c.stress,c.hope,c.x,c.y,u.name player_name FROM characters c JOIN users u ON u.id=c.user_id WHERE c.campaign_id=?',[$cid]);
$rolls=all('SELECT r.id,r.action_name,r.hope_die,r.fear_die,r.modifier,r.total,r.outcome,r.created_at,u.name player_name FROM rolls r JOIN users u ON u.id=r.user_id WHERE r.campaign_id=? ORDER BY r.id DESC LIMIT 25',[$cid]);
$events=all('SELECT e.id,e.message,e.created_at,u.name player_name FROM campaign_events e JOIN users u ON u.id=e.actor_id WHERE e.campaign_id=? ORDER BY e.id DESC LIMIT 25',[$cid]);
json_out(['revision'=>(int)$c['revision'],'map'=>$c['current_map']?url($c['current_map']):null,'tokens'=>$tokens,'rolls'=>array_reverse($rolls),'events'=>array_reverse($events)]);
