<?php
declare(strict_types=1);
$root=is_dir(__DIR__.'/app')?__DIR__:dirname(__DIR__);
require $root.'/app/bootstrap.php';
require_login();
$cid=(int)($_GET['id']??0);$c=campaign($cid);
if(!$c){http_response_code(404);exit('Campanha não encontrada.');}
$isGm=(int)$c['gm_id']===uid();
$me=one('SELECT * FROM characters WHERE campaign_id=? AND user_id=?',[$cid,uid()]);
$characters=all('SELECT id,user_id,name,class_name FROM characters WHERE campaign_id=? ORDER BY id',[$cid]);
$allCards=all('SELECT * FROM domain_cards WHERE world_id=? ORDER BY domain_name,level_no,name',[$c['world_id']]);
$cards=$me?all('SELECT cc.zone,d.* FROM character_cards cc JOIN domain_cards d ON d.id=cc.card_id WHERE cc.character_id=? ORDER BY cc.zone,d.name',[$me['id']]):[];
$items=$me?all('SELECT * FROM character_inventory WHERE character_id=? ORDER BY id DESC',[$me['id']]):[];
$rules=$me?one('SELECT * FROM character_rules WHERE character_id=?',[$me['id']]):null;
$csrf=csrf();
function f_token(string $action,int $cid): void {
 echo '<input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="campaign_id" value="'.e((string)$cid).'">';
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Estúdio · <?=e($c['title'])?> · NinfaVTT</title>
<link rel="stylesheet" href="<?=e(url('assets/style.css?v=3'))?>">
<link rel="stylesheet" href="<?=e(url('assets/studio.css?v=3'))?>">
</head><body>
<header><a href="<?=e(url('index.php'))?>"><b>✦ NINFA VTT</b></a><nav><a href="<?=e(url('index.php?page=table&id='.$cid))?>">Mesa clássica</a><a href="<?=e(url('index.php'))?>">Mundos</a><span class="muted"><?=e(user()['name']??'')?></span></nav></header>
<main class="studio-page" id="ninfa-studio" data-campaign="<?=e((string)$cid)?>" data-gm="<?=$isGm?'1':'0'?>">
<div class="studio-heading"><div><p class="type">✦ NINFA • CRÔNICAS DE HOPE &amp; FEAR</p><h1><?=e($c['title'])?></h1><p class="muted">Daggerheart · Mapas, personagens, recursos e narrativa em tempo compartilhado</p></div><span id="studio-network" class="tag">Carregando…</span></div>
<div class="studio-layout">
<section class="studio-main">
 <div class="studio-toolbar">
  <label class="studio-select">Cena <select id="scene-select"><option value="">Nenhuma cena</option></select></label>
  <?php if($isGm):?>
  <button type="button" data-tool="pan">✋ Mover</button>
  <button type="button" data-tool="marker">📍 Marcador</button>
  <button type="button" data-tool="wall">▱ Parede</button>
  <button type="button" data-tool="light">☀ Luz</button>
  <button type="button" data-tool="drawing">✎ Desenho</button>
  <button type="button" data-tool="fog-hide">◼ Ocultar</button>
  <button type="button" data-tool="fog-reveal">◻ Revelar</button>
  <?php endif;?>
  <button type="button" data-tool="measure">⌁ Medir</button>
  <button type="button" id="scene-zoom-out">−</button><span id="scene-zoom">100%</span><button type="button" id="scene-zoom-in">+</button>
 </div>
 <div id="scene-viewport" class="scene-viewport" tabindex="0" aria-label="Tabuleiro virtual">
  <div id="scene-inner" class="scene-inner">
   <div id="scene-background" class="scene-background"></div>
   <svg id="scene-vectors" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true"></svg>
   <div id="scene-tokens"></div>
   <svg id="scene-fog" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true"></svg>
   <div id="scene-pointer"></div>
  </div>
 </div>
 <div class="studio-hint"><span id="scene-hint">Selecione uma ferramenta para editar a cena.</span><span>Roda do mouse: zoom · Arraste em Mover: deslocar</span></div>
 <div class="studio-bottom">
  <div class="panel"><h3>Contadores e ameaças</h3><div id="studio-clocks"></div><?php if($isGm):?><form data-action="clock_create" class="compact-form"><input name="title" placeholder="Novo contador" required><input name="target" type="number" min="1" max="100" value="6" title="Meta"><button>Criar</button></form><?php endif;?></div>
  <div class="panel"><h3>Registro da mesa</h3><div id="studio-log" class="log"></div><form data-action="chat" class="compact-form"><input name="message" maxlength="1000" placeholder="Descreva sua ação…" required><button>Enviar</button></form></div>
 </div>
</section>
<aside class="studio-sidebar">
 <?php if($isGm):?>
 <details class="panel" open><summary>✨ Oficina de IA Gemini</summary>
  <p class="muted">Crie ilustrações originais com base no mundo e reutilize como cenas.</p>
  <label>Tipo de criação<select id="ai-asset-type">
    <option value="region">Mapa mundial / continente</option>
    <option value="scene">Mapa de combate (top-down)</option>
    <option value="location">Cidade, castelo ou paisagem</option>
    <option value="npc">Retrato de NPC</option>
    <option value="creature">Monstro ou criatura</option>
    <option value="item">Arma, armadura ou artefato</option>
    <option value="lore">Ilustração da história</option>
  </select></label>
  <label>Título<input id="ai-asset-title" placeholder="Ex.: O Santuário Esquecido" maxlength="150"></label>
  <label>Descrição<textarea id="ai-studio-prompt" placeholder="Uma floresta ancestral vista de cima, clareiras, ruínas, caminhos e neblina…"></textarea></label>
  <div class="actions"><button id="ai-studio-generate" type="button">Gerar imagem</button><button class="secondary" id="ai-studio-text" type="button">Criar história</button></div>
  <div id="ai-studio-results"><p class="muted" id="ai-studio-status"></p><img id="ai-studio-preview" class="cover" hidden alt="Imagem gerada pela IA"><textarea id="ai-studio-output" rows="5" hidden readonly></textarea><button id="ai-studio-use-scene" type="button" hidden>Usar esta imagem como cena</button></div>
 </details>

 <details class="panel" open><summary>✧ Cenas e mapas</summary>
   <form data-action="scene_create" enctype="multipart/form-data" class="studio-form"><label>Nome da cena<input name="name" required placeholder="O templo esquecido"></label><label>Mapa de fundo<input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" required></label><button>Criar e apresentar</button></form>
   <button class="secondary" id="fog-all" type="button">Ocultar mapa inteiro</button>
   <button class="secondary" id="fog-clear" type="button">Revelar mapa inteiro</button>
   <label class="inline-check"><input type="checkbox" id="scene-darkness"> Escurecer ambiente (luzes criam áreas visíveis)</label>
   <div class="studio-divider"></div><p class="muted">Objetos desta cena</p><div id="studio-object-list"></div>
   <button class="secondary" id="scene-delete" type="button">Excluir cena atual</button>
 </details>
 <details class="panel" open><summary>⚔ Painel da mestra</summary>
   <p class="muted">Fear: <b id="fear-value">0</b> · Sessão <b id="session-number">1</b></p>
   <form data-action="fear_spotlight" class="studio-form"><label>Spotlight atual<input name="spotlight" id="spotlight-input" placeholder="Personagem ou adversário"></label><label>Variação de Fear<select name="fear_delta"><option value="0">Sem alteração</option><option value="1">+1 Fear</option><option value="-1">−1 Fear</option><option value="2">+2 Fear</option><option value="-2">−2 Fear</option></select></label><button>Atualizar cena</button></form>
   <button type="button" class="secondary" id="new-session">Iniciar nova sessão</button>
   <p class="muted" id="rest-state">Sem descanso ativo</p><div class="actions"><button type="button" class="secondary" id="rest-short">Iniciar descanso curto</button><button type="button" class="secondary" id="rest-long">Iniciar descanso longo</button></div>
 </details>
 <details class="panel"><summary>☠ Criar adversário</summary>
   <form data-action="adversary_create" class="studio-form" enctype="multipart/form-data">
   <label>Nome<input name="name" required></label>
   <div class="stat-grid"><label>Tier<input type="number" name="tier" min="1" max="4" value="1"></label><label>Dificuldade<input type="number" name="difficulty" value="12"></label><label>HP<input type="number" name="hp_max" value="4"></label><label>Major<input type="number" name="major" value="8"></label><label>Severe<input type="number" name="severe" value="14"></label></div>
   <label>Retrato<input type="file" name="image" accept="image/*"></label><label>Notas<textarea name="notes"></textarea></label><label><input type="checkbox" name="visible" value="1"> Visível aos jogadores</label>
   <button>Criar inimigo</button></form>
 </details>
 <details class="panel"><summary>✦ Criar carta original</summary>
   <form data-action="card_create" class="studio-form" enctype="multipart/form-data">
    <label>Nome<input name="name" required></label><label>Domínio<input name="domain" placeholder="Arcana, Blade, Bone…"></label>
    <div class="stat-grid"><label>Nível<input type="number" name="level" min="1" max="10" value="1"></label><label>Hope<input type="number" name="hope_cost" min="0" max="6" value="0"></label><label>Stress<input type="number" name="stress_cost" min="0" max="6" value="0"></label></div>
    <label>Tipo<input name="type" value="Ability"></label><label>Descrição<textarea name="description" required></textarea></label><label>Arte<input type="file" name="image" accept="image/*"></label><button>Adicionar à biblioteca</button>
   </form>
 </details>
 <?php endif;?>
 <details class="panel" open><summary>♜ Personagens e combate</summary>
  <div id="studio-characters"></div>
  <div id="studio-adversaries"></div>
 </details>
 <?php if($me):?>
 <details class="panel" open><summary>✧ Minha ficha · <?=e($me['name'])?></summary>
  <p class="muted"><?=e($me['class_name'])?> · Nível <?=e((string)$me['level_no'])?></p>
  <div class="stat-grid"><?php foreach(['agility'=>'Agility','strength'=>'Strength','finesse'=>'Finesse','instinct'=>'Instinct','presence'=>'Presence','knowledge'=>'Knowledge'] as $k=>$v):?><div class="score"><b><?=e((string)$me[$k])?></b><small><?=e($v)?></small></div><?php endforeach;?></div>
  <form data-action="character_rules" class="studio-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>">
   <div class="stat-grid"><label>Major<input name="major" type="number" value="<?=e((string)($rules['major_threshold']??8))?>"></label><label>Severe<input name="severe" type="number" value="<?=e((string)($rules['severe_threshold']??14))?>"></label><label>Armor total<input name="armor_max" type="number" value="<?=e((string)($rules['armor_max']??0))?>"></label><label>Armor gasto<input name="armor_marked" type="number" value="<?=e((string)($rules['armor_marked']??0))?>"></label></div>
   <label>Experiences (uma por linha)<textarea name="experiences"><?=e((string)($rules['experiences_json']??''))?></textarea></label><label>Condições / efeitos<textarea name="conditions"><?=e((string)($rules['conditions_json']??''))?></textarea></label><button>Salvar mecânicas</button>
  </form>
  <div class="studio-divider"></div>
  <h4>Aplicar dano</h4><form data-action="damage" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><input type="number" name="amount" min="0" value="5" title="Dano total"><label class="inline-check"><input type="checkbox" value="1" name="use_armor"> Armor</label><label class="inline-check" title="Regra opcional de dano massivo: 4 HP se alcançar duas vezes Severe"><input type="checkbox" name="massive" value="1"> Massivo</label><button>Aplicar</button></form>
  <h4>Rolar dano</h4><form data-action="damage_roll" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><input name="notation" placeholder="2d8+3" value="2d8+3" required><label class="inline-check"><input type="checkbox" name="critical" value="1"> Crítico</label><button>Rolar</button></form>
  <div id="studio-damage-result" class="type"></div>
  <h4>Descanso (duas ações por descanso)</h4><form data-action="downtime" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><select name="move"><option value="wounds">Curar HP</option><option value="stress">Limpar Stress</option><option value="armor">Reparar Armor</option><option value="prepare">Preparar (+1 Hope)</option><option value="project">Trabalhar em projeto (descanso longo)</option></select><button>Executar</button></form>
  <h4>Death Move</h4><form data-action="death_move" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><select name="choice"><option value="blaze">Blaze of Glory</option><option value="avoid">Avoid Death</option><option value="risk">Risk It All</option></select><input type="number" name="heal_hp" min="0" max="12" placeholder="HP curado no Risk" title="Se Risk It All obtiver Hope, quantos pontos destinar ao HP? O restante irá ao Stress."><button>Resolver</button></form>
 </details>
 <details class="panel"><summary>🎴 Cartas · Loadout e Vault</summary>
  <div class="card-deck"><?php foreach($cards as $card):?><article class="domain-card"><?php if($card['image_path']):?><img class="card-illustration" src="<?=e(url($card['image_path']))?>" alt="Arte da carta"><?php endif;?><span class="type"><?=e($card['domain_name'])?> · <?=e($card['zone'])?></span><b><?=e($card['name'])?></b><small><?=e($card['description'])?></small><form data-action="card_zone" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><input type="hidden" name="card_id" value="<?=e((string)$card['id'])?>"><select name="zone"><option value="loadout" <?=$card['zone']==='loadout'?'selected':''?>>Loadout</option><option value="vault" <?=$card['zone']==='vault'?'selected':''?>>Vault</option><option value="remove">Remover</option></select><button>Alterar</button></form><?php if($card['zone']==='loadout'):?><form data-action="card_use"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><input type="hidden" name="card_id" value="<?=e((string)$card['id'])?>"><button>Usar (Hope <?=$card['hope_cost']?> / Stress <?=$card['stress_cost']?>)</button></form><?php endif;?></article><?php endforeach;?></div>
  <form data-action="card_zone" class="compact-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><select name="card_id"><?php foreach($allCards as $card):?><option value="<?=e((string)$card['id'])?>"><?=e($card['name'])?> · <?=e($card['domain_name'])?></option><?php endforeach;?></select><input type="hidden" name="zone" value="vault"><button>Adicionar</button></form>
 </details>
 <details class="panel"><summary>🎒 Inventário</summary>
  <?php foreach($items as $item):?><form class="compact-form" data-action="inventory_update"><input type="hidden" name="item_id" value="<?=e((string)$item['id'])?>"><span><?=e($item['item_name'])?></span><input name="quantity" type="number" min="0" max="999" value="<?=e((string)$item['quantity'])?>"><button>Salvar</button></form><?php endforeach;?>
  <form data-action="inventory_add" class="studio-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><label>Item<input name="name" required></label><label>Quantidade<input name="quantity" value="1" type="number" min="1"></label><label>Observações<input name="note"></label><button>Adicionar item</button></form>
 </details>
 <details class="panel"><summary>🤝 Tag Team</summary>
  <form data-action="tag_team" class="studio-form"><input type="hidden" name="character_id" value="<?=e((string)$me['id'])?>"><label>Parceiro<select name="partner_id"><?php foreach($characters as $ch){if((int)$ch['id']===(int)$me['id'])continue;?><option value="<?=e((string)$ch['id'])?>"><?=e($ch['name'])?></option><?php }?></select></label><div class="stat-grid"><label>Meu bônus<input name="modifier" type="number" value="0"></label><label>Bônus parceiro<input name="partner_modifier" type="number" value="0"></label><label>Dificuldade<input name="difficulty" type="number" value="12"></label></div><button>Rolar os dois dados (3 Hope)</button></form><div id="studio-tag-team-self"></div>
 </details>
 <?php endif;?>
 <?php if($isGm):?><details class="panel"><summary>🤝 Tag Team pendentes</summary><div id="studio-tag-team"></div></details><?php endif;?>
 <?php if(!$me):?><div class="panel"><h3>Criar personagem</h3><p class="muted">Para entrar na aventura, crie sua ficha na mesa clássica.</p><a class="button secondary" href="<?=e(url('index.php?page=table&id='.$cid))?>">Abrir ficha</a></div><?php endif;?>
 <details class="panel" open><summary>🎲 Duality Dice</summary>
   <form id="studio-roll" class="studio-form"><label>Ação<input name="name" placeholder="Atravessar o abismo" required></label><div class="stat-grid"><label>Modificador<input type="number" name="modifier" value="0"></label><label>Dificuldade<input type="number" name="difficulty" value="12"></label></div><label>Vantagem / desvantagem<select name="advantage"><option value="normal">Normal</option><option value="adv">Vantagem (+1d6)</option><option value="dis">Desvantagem (−1d6)</option></select></label><label><input type="checkbox" name="reaction" value="1"> Reaction Roll (sem gerar Hope/Fear)</label><button>🎲 Rolar 2d12</button></form>
   <div id="studio-roll-result" class="roll-result">Aguardando rolagem</div>
 </details>
</aside>
</div><p role="status" aria-live="polite" id="studio-status" class="studio-toast"></p>
</main>
<script>window.NINFA_STUDIO={api:<?=json_encode(url('studio-api.php'))?>,rollApi:<?=json_encode(url('api.php'))?>,aiApi:<?=json_encode(url('ai.php'))?>,worldId:<?=json_encode((int)$c['world_id'])?>,csrf:<?=json_encode($csrf)?>,cid:<?=$cid?>,uid:<?=uid()?>,isGm:<?=$isGm?'true':'false'?>};</script>
<script src="<?=e(url('assets/studio.js'))?>"></script>
</body></html>