<?php
require (is_dir(__DIR__.'/app') ? __DIR__ : dirname(__DIR__)).'/app/bootstrap.php';
if(!uid()||!gm())json_out(['error'=>'Acesso restrito'],403);
if($_SERVER['REQUEST_METHOD']!=='POST')json_out(['error'=>'Método inválido'],405);
try{
check_csrf();
$wid=(int)($_POST['world_id']??0);$w=mine_world($wid);if(!$w)throw new RuntimeException('Mundo indisponível.');
$key=$config['GEMINI_API_KEY']??'';if(!$key)throw new RuntimeException('Configure GEMINI_API_KEY no config.php privado.');
$prompt=trim((string)($_POST['prompt']??''));if(!$prompt||mb_strlen($prompt)>4000)throw new RuntimeException('Descrição inválida.');
$image=($_POST['mode']??'')==='image';
$assetType=(string)($_POST['asset_type']??'scene');
if(!in_array($assetType,['region','location','npc','item','creature','scene','lore'],true))$assetType='scene';
$title=mb_substr(trim((string)($_POST['title']??'')),0,150);
if(!$title)$title=mb_substr($prompt,0,150);
$model=$config[$image?'GEMINI_IMAGE_MODEL':'GEMINI_TEXT_MODEL']??'';
if(!preg_match('/^[a-zA-Z0-9._-]+$/',$model))throw new RuntimeException('Configure o modelo Gemini.');
$context=mb_substr($w['name']."\n".$w['description'],0,8000);
foreach(all('SELECT title,body FROM entries WHERE world_id=? ORDER BY id DESC LIMIT 15',[$wid]) as $entry){$context.= "\n".$entry['title'].": ".mb_substr($entry['body'],0,700);}
$payload=['contents'=>[['parts'=>[['text'=>"Contexto fictício do mundo:\n".$context."\nPedido da mestra:\n".$prompt]]]]];
if($image)$payload['generationConfig']=['responseModalities'=>['TEXT','IMAGE']];
$last=(int)($_SESSION['ninfa_ai_last']??0);
if(time()-$last<5)throw new RuntimeException('Aguarde alguns segundos entre pedidos de IA.');
$_SESSION['ninfa_ai_last']=time();
session_write_close();
$ch=curl_init('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent');
curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>110,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.$key],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR)]);
$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
if($status!==200||!is_string($raw))throw new RuntimeException('Gemini indisponível (HTTP '.$status.'). Verifique modelo, chave e quota.');
$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$text='';
foreach($data['candidates'][0]['content']['parts']??[] as $part){
if(isset($part['text']))$text.=$part['text'];
if($image&&isset($part['inlineData']['data'])){
$bytes=base64_decode($part['inlineData']['data'],true);if(!$bytes||strlen($bytes)>12*1024*1024)throw new RuntimeException('Imagem inválida.');
$info=getimagesizefromstring($bytes);$ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$info['mime']??'']??null;if(!$ext)throw new RuntimeException('Formato inválido.');
$name=bin2hex(random_bytes(18)).'.'.$ext;$dir=__DIR__.'/uploads';if(!is_dir($dir))mkdir($dir,0755,true);
if(file_put_contents($dir.'/'.$name,$bytes)===false)throw new RuntimeException('Falha ao salvar imagem.');
$path='uploads/'.$name;
q('INSERT INTO entries(world_id,author_id,type,title,body,image_path,visibility) VALUES(?,?,?,?,?,?,?)',[$wid,uid(),$assetType,$title,$prompt,$path,'gm']);
json_out(['ok'=>true,'image'=>url($path),'entry_id'=>(int)db()->lastInsertId()]);
}}
if($image)throw new RuntimeException('O modelo não retornou imagem.');
if(!$text)throw new RuntimeException('O modelo não retornou texto.');
json_out(['ok'=>true,'text'=>$text]);
}catch(Throwable $ex){json_out(['error'=>$ex instanceof RuntimeException?$ex->getMessage():'Falha na integração Gemini.'],400);}
