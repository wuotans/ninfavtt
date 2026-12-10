(()=>{'use strict';
const cfg=window.NINFA_STUDIO,root=document.getElementById('ninfa-studio');
if(!root)return;
const $=s=>document.querySelector(s), esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let state=null,sceneId=0,tool='pan',selected=null,scale=1,offsetX=0,offsetY=0,first=null,drawing=null,painting=false,fog=[],lastFog=-1,dragging=false;
const viewport=$('#scene-viewport'),inner=$('#scene-inner'),vectors=$('#scene-vectors'),fogSvg=$('#scene-fog');
function message(value,error=false){const el=$('#studio-status');el.textContent=value;el.classList.toggle('error',error);}
async function request(action,data={},customApi=cfg.api){
 const body=data instanceof FormData?data:new FormData();
 if(!(data instanceof FormData))for(const [k,v] of Object.entries(data))body.append(k,v);
 body.set('csrf',cfg.csrf);body.set('campaign_id',cfg.cid);
 const res=await fetch(customApi+'?action='+encodeURIComponent(action),{method:'POST',credentials:'same-origin',body});
 let out;try{out=await res.json();}catch{throw Error('O servidor retornou uma resposta inválida. Verifique PHP e banco.');}
 if(!res.ok||out.error)throw Error(out.error||'Falha '+res.status);
 return out;
}
function setTool(newTool){tool=newTool;first=null;drawing=null;document.querySelectorAll('[data-tool]').forEach(b=>b.classList.toggle('active',b.dataset.tool===tool));hint();}
function hint(t){$('#scene-hint').textContent=t||({pan:'Arraste para mover o mapa. Selecione um token e clique para posicioná-lo.',marker:'Clique para colocar um marcador.',wall:'Clique no início e no fim de uma parede.',light:'Clique para adicionar uma fonte de luz.',drawing:'Arraste para desenhar um traço.',measure:'Clique em dois pontos para medir a distância.', 'fog-hide':'Pinte para esconder o cenário dos jogadores.', 'fog-reveal':'Pinte para revelar o cenário.'}[tool]||'Clique no mapa.');}
function transform(){inner.style.transform='translate('+offsetX+'px,'+offsetY+'px) scale('+scale+')';$('#scene-zoom').textContent=Math.round(scale*100)+'%';}
function zoom(direction){scale=Math.max(.5,Math.min(4,+(scale*direction).toFixed(2)));transform();}
function point(ev){const b=inner.getBoundingClientRect();return {x:Math.max(0,Math.min(1,(ev.clientX-b.left)/b.width)),y:Math.max(0,Math.min(1,(ev.clientY-b.top)/b.height))};}
function renderScene(){
 if(!state)return;
 const s=state.scene,sid=s?.id||0;
 if(sid!==sceneId){sceneId=sid;scale=1;offsetX=0;offsetY=0;transform();selected=null;first=null;}
 const select=$('#scene-select'),value=String(sid);
 const options=(state.scenes||[]).map(x=>'<option value="'+x.id+'">'+esc(x.name)+'</option>').join('');
 if(select.dataset.options!==options){select.innerHTML='<option value="">Nenhuma cena</option>'+options;select.dataset.options=options;}
 select.value=value;select.disabled=!cfg.isGm;
 $('#scene-background').style.backgroundImage=s?.map?'url('+JSON.stringify(s.map)+')':'none';
 $('#scene-background').classList.toggle('empty',!s?.map);
 if(!painting)fog=Array.isArray(s?.fog)&&s.fog.length===384?s.fog.map(n=>n?1:0):Array(384).fill(0);
 renderVectors();renderTokens();renderFog();renderClocks();renderCharacters();renderPendingTagTeam();renderObjectList();
 if(cfg.isGm){$('#fear-value').textContent=state.fear;$('#session-number').textContent=state.session_no;
 $('#rest-state').textContent=state.rest_index?(state.rest_kind==='short'?'Descanso curto':'Descanso longo')+' #'+state.rest_index:'Sem descanso iniciado';
 $('#scene-darkness').checked=!!state.objects.find(o=>o.kind==='shape'&&o.label==='scene-darkness'&&o.payload?.on);

 const spot=$('#spotlight-input');if(document.activeElement!==spot)spot.value=state.spotlight||'';
 }
}
function renderVectors(){
 const things=(state?.objects||[]).map(o=>{
 const p=o.payload||{},color=/^#[a-f\d]{6}$/i.test(p.color)?p.color:'#f1cf88';
 if(o.kind==='marker')return '<g><circle cx="'+(p.x*1000)+'" cy="'+(p.y*1000)+'" r="13" fill="'+color+'" stroke="#17131e" stroke-width="4"/><text x="'+(p.x*1000+18)+'" y="'+(p.y*1000-17)+'" fill="#fff" font-size="27" paint-order="stroke" stroke="#111" stroke-width="5">'+esc(o.label)+'</text></g>';
 if(o.kind==='light')return '<circle cx="'+(p.x*1000)+'" cy="'+(p.y*1000)+'" r="'+(p.radius*1000)+'" fill="url(#ninfa-light)" stroke="'+color+'" stroke-width="4" stroke-dasharray="8 9"/>';
 if(Array.isArray(p.points)&&p.points.length>1)return '<polyline fill="none" points="'+p.points.map(pt=>(pt[0]*1000)+','+(pt[1]*1000)).join(' ')+'" stroke="'+(o.kind==='wall'?'#241a13':color)+'" stroke-width="'+(o.kind==='wall'?13:5)+'" stroke-linejoin="round" stroke-linecap="round"/>';
 return '';
 }).join('');
 const temp=drawing?.length>1?'<polyline fill="none" stroke="#fed583" stroke-width="5" stroke-dasharray="13 9" points="'+drawing.map(pt=>(pt[0]*1000)+','+(pt[1]*1000)).join(' ')+'"/>':'';
 const pending=first?'<circle cx="'+(first.x*1000)+'" cy="'+(first.y*1000)+'" r="9" fill="#ffdc81"/>':'';
 vectors.innerHTML='<defs><radialGradient id="ninfa-light"><stop stop-color="#fff5b4" stop-opacity=".42"/><stop offset="1" stop-color="#fff5b4" stop-opacity="0"/></radialGradient></defs>'+things+temp+pending;
}
function hiddenAt(x,y){const xx=Math.min(23,Math.max(0,Math.floor(x*24))),yy=Math.min(15,Math.max(0,Math.floor(y*16)));return !cfg.isGm&&!!fog[yy*24+xx];}
function renderTokens(){
 const el=$('#scene-tokens');el.innerHTML='';
 const add=(t,enemy)=>{
  const x=+t.x,y=+t.y;if(hiddenAt(x,y))return;
  const b=document.createElement('button');b.type='button';b.className='scene-token'+(enemy?' enemy':'')+(selected?.id===Number(t.id)&&selected?.enemy===enemy?' selected':'');
  b.style.left=(x*100)+'%';b.style.top=(y*100)+'%';b.textContent=String(t.name).slice(0,1).toUpperCase();
  b.title=t.name+' · HP marcado: '+t.hp+'/'+t.hp_max;
  const label=document.createElement('span');label.textContent=t.name;b.appendChild(label);
  b.addEventListener('click',ev=>{ev.stopPropagation();if(enemy&&!cfg.isGm)return;
   if(!enemy&&!cfg.isGm&&Number(t.user_id)!==cfg.uid)return;
   selected={id:Number(t.id),enemy};renderTokens();hint('Token selecionado: '+t.name+'. Clique no mapa para reposicionar.');});
  el.appendChild(b);
 };
 (state?.characters||[]).forEach(t=>add(t,false));(state?.adversaries||[]).forEach(t=>add(t,true));
}
function renderFog(){
 if(!state?.scene){fogSvg.innerHTML='';return;}
 let html='';
 const dark=state.objects?.find(o=>o.kind==='shape'&&o.label==='scene-darkness'&&o.payload?.on);
 if(dark){
  const holes=(state.objects||[]).filter(o=>o.kind==='light').map(o=>'<circle cx="'+(o.payload.x*1000)+'" cy="'+(o.payload.y*1000)+'" r="'+(o.payload.radius*1000)+'" fill="black"/>').join('');
  html='<defs><mask id="ninfa-light-cut"><rect x="0" y="0" width="1000" height="1000" fill="white"/>'+holes+'</mask></defs><rect width="1000" height="1000" fill="#02050b" fill-opacity="'+(cfg.isGm?'.25':'.78')+'" mask="url(#ninfa-light-cut)"/>';
 }
 for(let n=0;n<384;n++)if(fog[n]){const x=n%24,y=Math.floor(n/24);
 html+='<rect x="'+(x*1000/24)+'" y="'+(y*1000/16)+'" width="'+(1000/24+.2)+'" height="'+(1000/16+.2)+'" fill="#070e19" fill-opacity="'+(cfg.isGm ? 0.44 : 0.97)+'"/>';
 }
 fogSvg.innerHTML=html;
}
function renderObjectList(){
 if(!cfg.isGm)return;
 const el=$('#studio-object-list');if(!el)return;
 el.innerHTML=(state?.objects||[]).filter(o=>o.label!=='scene-darkness').map(o=>'<div class="object-row"><span>'+esc(o.label||o.kind)+' <small>('+esc(o.kind)+')</small></span><button type="button" class="secondary" data-remove-object="'+o.id+'">✕</button></div>').join('')||'<small>Nenhum marcador, parede ou luz nesta cena.</small>';
 el.querySelectorAll('[data-remove-object]').forEach(btn=>btn.onclick=()=>{if(confirm('Excluir este objeto do mapa?'))act('object_delete',{object_id:btn.dataset.removeObject});});
}
function renderPendingTagTeam(){
 const els=[$('#studio-tag-team'),$('#studio-tag-team-self')].filter(Boolean);if(!els.length)return;
 const html=(state?.tag_team_pending||[]).map(t=>{
  const leader='Hope '+t.leader_hope+' / Fear '+t.leader_fear+' · Total '+(+t.leader_hope+ +t.leader_fear+ +t.leader_modifier);
  const partner='Hope '+t.partner_hope+' / Fear '+t.partner_fear+' · Total '+(+t.partner_hope+ +t.partner_fear+ +t.partner_modifier);
  const canChoose=cfg.isGm||Number(t.initiator_user_id)===cfg.uid;
  return '<article class="tag-pending"><b>'+esc(t.initiator_name)+' + '+esc(t.partner_name)+'</b><small>Dificuldade '+t.difficulty+'</small><p>Líder: '+esc(leader)+'</p><p>Parceiro: '+esc(partner)+'</p>'+(canChoose?'<div class="actions"><button data-team="'+t.id+'" data-choice="leader">Escolher líder</button><button data-team="'+t.id+'" data-choice="partner">Escolher parceiro</button></div>':'<small>Aguardando escolha do líder.</small>')+'</article>';
 }).join('');
 els.forEach(el=>{el.innerHTML=html;el.querySelectorAll('[data-team]').forEach(b=>b.onclick=()=>act('tag_team_resolve',{roll_id:b.dataset.team,choice:b.dataset.choice}));});
}
function renderClocks(){
 const el=$('#studio-clocks');
 el.innerHTML=(state?.clocks||[]).map(c=>'<div class="clock"><div><b>'+esc(c.title)+'</b> <small>'+c.progress+'/'+c.target+'</small></div><progress value="'+c.progress+'" max="'+c.target+'"></progress>'+(cfg.isGm?'<div class="clock-buttons"><button type="button" data-clock="'+c.id+'" data-delta="-1">−</button><button type="button" data-clock="'+c.id+'" data-delta="1">+</button></div>':'')+'</div>').join('')||'<p class="muted">Nenhum contador ativo.</p>';
 el.querySelectorAll('[data-clock]').forEach(btn=>btn.onclick=()=>act('clock_tick',{clock_id:btn.dataset.clock,delta:btn.dataset.delta}));
}
function renderCharacters(){
 const el=$('#studio-characters');
 el.innerHTML=(state?.characters||[]).map(ch=>'<div class="combat-unit"><b>'+esc(ch.name)+'</b><small>'+esc(ch.class_name)+'</small><span>HP '+ch.hp+'/'+ch.hp_max+' · Stress '+ch.stress+'/'+ch.stress_max+' · Hope '+ch.hope+' · Armor '+(ch.armor_marked??0)+'/'+(ch.armor_max??0)+'</span>'+(cfg.isGm||Number(ch.user_id)===cfg.uid?'<div class="adjust-controls"><button type="button" data-res="'+ch.id+'" data-key="hp" data-d="-1">HP −</button><button type="button" data-res="'+ch.id+'" data-key="hp" data-d="1">HP +</button><button type="button" data-res="'+ch.id+'" data-key="stress" data-d="-1">Stress −</button><button type="button" data-res="'+ch.id+'" data-key="stress" data-d="1">Stress +</button><button type="button" data-res="'+ch.id+'" data-key="hope" data-d="-1">Hope −</button><button type="button" data-res="'+ch.id+'" data-key="hope" data-d="1">Hope +</button></div>':'')+'</div>').join('')||'<p class="muted">Ainda não há personagens.</p>';
 el.querySelectorAll('[data-res]').forEach(b=>b.onclick=()=>{
  const char=state.characters.find(c=>+c.id===+b.dataset.res),key=b.dataset.key,lim=key==='hope'?6:+char[key+'_max'];
  act('resources',{character_id:char.id,[key]:Math.max(0,Math.min(lim,+char[key]+ +b.dataset.d))});
 });
 const foes=$('#studio-adversaries');
 foes.innerHTML=(state?.adversaries||[]).map(f=>'<div class="combat-unit"><b>☠ '+esc(f.name)+'</b><span>Tier '+f.tier+' · Dificuldade '+f.difficulty+' · HP '+f.hp+'/'+f.hp_max+'</span>'+(cfg.isGm?'<div class="adjust-controls"><button type="button" data-foe-damage="'+f.id+'">⚔ Aplicar dano</button><button type="button" data-foe="'+f.id+'" data-hp="'+Math.max(0,f.hp-1)+'">− HP</button><button type="button" data-foe="'+f.id+'" data-hp="'+Math.min(f.hp_max,+f.hp+1)+'">+ HP</button><button type="button" data-foe="'+f.id+'" data-vis="'+(f.visible_to_players?0:1)+'">'+(f.visible_to_players?'Ocultar':'Revelar')+'</button></div>':'')+'</div>').join('');
 foes.querySelectorAll('[data-foe-damage]').forEach(b=>b.onclick=()=>{const damage=prompt('Dano sofrido pelo adversário:','5');if(damage!==null&&/^\\d+$/.test(damage))act('adversary_damage',{adversary_id:b.dataset.foeDamage,amount:damage});});
 foes.querySelectorAll('[data-foe]').forEach(b=>b.onclick=()=>{
  const f=state.adversaries.find(c=>+c.id===+b.dataset.foe);
  act('adversary_update',{adversary_id:f.id,hp:b.dataset.hp??f.hp,visible:b.dataset.vis??f.visible_to_players,x:f.x,y:f.y});
 });
}
async function refresh(){
 if(painting||dragging)return;
 try{
  const [s,r]=await Promise.all([
   fetch(cfg.api+'?action=state&campaign_id='+cfg.cid,{credentials:'same-origin'}),
   fetch(cfg.rollApi+'?action=state&campaign_id='+cfg.cid,{credentials:'same-origin'})
  ]);
  const result=await s.json();if(!s.ok||result.error)throw Error(result.error||'Falha na conexão.');
  state=result;renderScene();
  if(r.ok){const log=await r.json();$('#studio-log').innerHTML=(log.events||[]).map(x=>'<p><b>'+esc(x.player_name)+'</b>: '+esc(x.message)+'</p>').join('')||'<p>Nenhum evento ainda.</p>';}
  $('#studio-network').textContent='● Sincronizado';
 }catch(err){$('#studio-network').textContent='● Indisponível';message(err.message,true);}
}
async function act(action,data,customApi){
 try{const response=await request(action,data,customApi);
  message(action==='damage'?'Dano: '+response.marked+' HP marcado.':'Alterações salvas.');
  await refresh();return response;
 }catch(err){message(err.message,true);return null;}
}
document.querySelectorAll('form[data-action]').forEach(form=>form.addEventListener('submit',async ev=>{
 ev.preventDefault();const action=form.dataset.action;
 const data=new FormData(form);
 if(action==='chat'){const r=await act('event',data,cfg.rollApi);if(r)form.reset();return;}
 if(action==='scene_create'||action==='adversary_create')data.set('scene_id',sceneId);
 const result=await act(action,data);
 if(result&&action==='damage_roll'){$('#studio-damage-result').textContent='🎲 Dano: '+result.damage+' · dados ['+result.dice.join(', ')+']'+(result.critical_bonus?' + '+result.critical_bonus+' de crítico':'');}
 if(result&&['card_create','card_zone','card_use','inventory_add','inventory_update','character_rules','death_move'].includes(action))location.reload();
 else if(result&&['scene_create','adversary_create','clock_create'].includes(action))form.reset();
}));
$('#studio-roll').addEventListener('submit',async ev=>{
 ev.preventDefault();const data=new FormData(ev.currentTarget);
 const result=await act('roll',data,cfg.rollApi);
 if(result){const r=result.roll;$('#studio-roll-result').textContent='🎲 '+r.hope+' Hope + '+r.fear+' Fear '+(r.bonus_die?'+ bônus '+r.bonus_die+' ':'')+'= '+r.total+' — '+r.outcome;}
});
$('#scene-select').onchange=ev=>{if(cfg.isGm&&ev.target.value)act('scene_switch',{scene_id:ev.target.value});};
$('#scene-zoom-in').onclick=()=>zoom(1.25);$('#scene-zoom-out').onclick=()=>zoom(.8);
document.querySelectorAll('[data-tool]').forEach(btn=>btn.onclick=()=>setTool(btn.dataset.tool));
if(cfg.isGm){
 $('#fog-all').onclick=()=>{if(!sceneId)return;fog=Array(384).fill(1);renderFog();act('fog',{scene_id:sceneId,cells:JSON.stringify(fog)});};
 $('#fog-clear').onclick=()=>{if(!sceneId)return;fog=Array(384).fill(0);renderFog();act('fog',{scene_id:sceneId,cells:JSON.stringify(fog)});};
 $('#scene-darkness').onchange=ev=>{if(sceneId)act('darkness',{scene_id:sceneId,enabled:ev.target.checked?1:0});};
 $('#rest-short').onclick=()=>{if(confirm('Iniciar descanso curto? O GM receberá 1d4 Fear.'))act('rest_start',{kind:'short'});};
 $('#rest-long').onclick=()=>{if(confirm('Iniciar descanso longo? O GM receberá 1d4 Fear + número de PCs.'))act('rest_start',{kind:'long'});};
 $('#scene-delete').onclick=()=>{if(sceneId&&confirm('Excluir esta cena e seus marcadores? Os personagens não serão apagados.'))act('scene_delete',{scene_id:sceneId});};
 $('#new-session').onclick=()=>{if(confirm('Iniciar nova sessão e liberar Tag Team?'))act('new_session');};
}
const scenePoint=ev=>point(ev);
function fogPaint(ev){const p=scenePoint(ev);const cell=Math.min(15,Math.floor(p.y*16))*24+Math.min(23,Math.floor(p.x*24));if(cell!==lastFog){fog[cell]=tool==='fog-hide'?1:0;lastFog=cell;renderFog();}}
let dragStart=null;
viewport.addEventListener('wheel',ev=>{ev.preventDefault();zoom(ev.deltaY<0?1.12:.89);},{passive:false});
viewport.addEventListener('pointerdown',ev=>{
 if(ev.button!==0||ev.target.closest('.scene-token'))return;
 if(tool==='pan'){dragStart={x:ev.clientX,y:ev.clientY,ox:offsetX,oy:offsetY};dragging=false;viewport.setPointerCapture(ev.pointerId);}
 if(cfg.isGm&&(tool==='fog-hide'||tool==='fog-reveal')){painting=true;lastFog=-1;fogPaint(ev);viewport.setPointerCapture(ev.pointerId);}
 if(cfg.isGm&&tool==='drawing'){drawing=[[point(ev).x,point(ev).y]];viewport.setPointerCapture(ev.pointerId);}
});
viewport.addEventListener('pointermove',ev=>{
 if(dragStart){if(Math.hypot(ev.clientX-dragStart.x,ev.clientY-dragStart.y)>5)dragging=true;if(dragging){offsetX=dragStart.ox+ev.clientX-dragStart.x;offsetY=dragStart.oy+ev.clientY-dragStart.y;transform();}}
 if(painting)fogPaint(ev);
 if(drawing){const p=point(ev);if(drawing.length<60)drawing.push([p.x,p.y]);renderVectors();}
});
viewport.addEventListener('pointerup',async ev=>{
 if(dragStart){dragStart=null;if(dragging)setTimeout(()=>{dragging=false;},30);return;}
 if(painting){painting=false;await act('fog',{scene_id:sceneId,cells:JSON.stringify(fog)});return;}
 if(drawing){const points=drawing;drawing=null;renderVectors();if(points.length>1)await act('object_create',{scene_id:sceneId,kind:'drawing',payload:JSON.stringify({points,color:'#f1cf88'}),visible:1});return;}
});
viewport.addEventListener('click',async ev=>{
 if(!sceneId||dragging||painting||ev.target.closest('.scene-token'))return;
 const p=point(ev);
 if(selected&&tool==='pan'){
  const action=selected.enemy?'adversary_update':'token_move';
  const payload=selected.enemy?{adversary_id:selected.id,x:p.x,y:p.y}:{character_id:selected.id,x:p.x,y:p.y};
  const ok=await act(action,payload);if(ok){selected=null;hint();}return;
 }
 if(tool==='measure'){if(!first){first=p;hint('Selecione o segundo ponto.');renderVectors();}
 else{const tiles=Math.hypot((p.x-first.x)*1000,(p.y-first.y)*1000)/(state?.scene?.grid_size||50);first=null;renderVectors();hint('Distância aproximada: '+tiles.toFixed(1)+' quadrados de grade.');}return;}
 if(!cfg.isGm)return;
 if(tool==='marker'){const label=prompt('Nome do marcador:', 'Ponto de interesse');if(label!==null)await act('object_create',{scene_id:sceneId,kind:'marker',label:label.slice(0,180),payload:JSON.stringify({x:p.x,y:p.y,color:'#f1cf88'}),visible:1});}
 if(tool==='light')await act('object_create',{scene_id:sceneId,kind:'light',label:'Fonte de luz',payload:JSON.stringify({x:p.x,y:p.y,radius:.15,color:'#ffe5a1'}),visible:1});
 if(tool==='wall'){if(!first){first=p;hint('Clique no fim da parede.');renderVectors();}
  else{const points=[[first.x,first.y],[p.x,p.y]];first=null;await act('object_create',{scene_id:sceneId,kind:'wall',payload:JSON.stringify({points}),visible:1});}}
});
if(cfg.isGm){
 let lastAsset=null;
 const prefix={region:'Mapa de fantasia, vista cartográfica clara de continentes e territórios.',scene:'Battlemap top-down ortográfico 2D visto estritamente de cima, sem perspectiva isométrica, sem letras, fácil de usar com grade de combate 16:9.',location:'Ilustração original de cenário e arquitetura fantástica.',npc:'Retrato individual de personagem fantástico, arte de RPG.',creature:'Bestiário de fantasia, monstro original, arte dramática.',item:'Objeto isolado em estilo item de inventário de RPG.',lore:'Ilustração narrativa de um acontecimento fantástico.'};
 async function generateStudioAI(mode){
  const status=$('#ai-studio-status'),btns=[$('#ai-studio-generate'),$('#ai-studio-text')],kind=$('#ai-asset-type').value,title=$('#ai-asset-title').value,prompt=$('#ai-studio-prompt').value.trim();
  if(!prompt){status.textContent='Descreva a ilustração ou o trecho da história.';return;}
  btns.forEach(b=>b.disabled=true);status.textContent='Consultando o Gemini…';
  try{
   const result=await request('generate',{world_id:cfg.worldId,mode,title,asset_type:kind,prompt:mode==='image'?prefix[kind]+' '+prompt:prompt},cfg.aiApi);
   if(result.image){lastAsset=result.entry_id;const img=$('#ai-studio-preview');img.src=result.image;img.hidden=false;$('#ai-studio-use-scene').hidden=false;status.textContent='Arte salva na biblioteca do mundo.';}
   else{$('#ai-studio-output').value=result.text;$('#ai-studio-output').hidden=false;status.textContent='Texto gerado para revisão pela mestra.';}
  }catch(err){status.textContent=err.message;}finally{btns.forEach(b=>b.disabled=false);}
 }
 $('#ai-studio-generate').onclick=()=>generateStudioAI('image');
 $('#ai-studio-text').onclick=()=>generateStudioAI('text');
 $('#ai-studio-use-scene').onclick=async()=>{if(!lastAsset)return;const r=await act('scene_from_asset',{entry_id:lastAsset,name:$('#ai-asset-title').value});if(r)message('Cena criada a partir da arte gerada.');};
}
setTool('pan');refresh();setInterval(()=>{if(!document.hidden)refresh()},3000);
})();