(() => {
const root=document.querySelector('[data-vtt]');if(!root)return;
const campaignId=Number(root.dataset.vtt),token=window.NINFA_CSRF,userId=Number(root.dataset.user);
const api='api.php?campaign_id='+campaignId;
const map=document.querySelector('#battlemap'),log=document.querySelector('#activity'),rolls=document.querySelector('#roll-history');
let state=null,selected=null;
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
async function send(action,payload){
 const data=new URLSearchParams({csrf:token,...payload});
 const res=await fetch(api+'&action='+encodeURIComponent(action),{method:'POST',body:data,credentials:'same-origin'});
 const obj=await res.json();if(!res.ok)throw Error(obj.error||'Erro inesperado');return obj;
}
function render(s){
 state=s;
 const image=map.querySelector('img');if(s.map){if(image.getAttribute('src')!==s.map)image.setAttribute('src',s.map);image.hidden=false;}else{image.hidden=true;image.removeAttribute('src');}
 map.querySelectorAll('.token').forEach(x=>x.remove());
 for(const t of s.tokens){
  const el=document.createElement('button');el.className='token'+(Number(t.user_id)===userId?' me':'');
  el.style.left=(Number(t.x)*100)+'%';el.style.top=(Number(t.y)*100)+'%';
  el.textContent=t.name.charAt(0).toUpperCase();el.title=t.name+' ('+t.player_name+')';
  const lbl=document.createElement('span');lbl.textContent=t.name;el.append(lbl);
  el.addEventListener('click',e=>{e.stopPropagation();selected=Number(t.user_id)===userId?t:null;document.querySelector('#selected-token').textContent=selected?'Seu personagem selecionado: '+t.name:'Selecione seu personagem.';});
  map.append(el);
 }
 log.innerHTML=s.events.map(x=>'<p><small>'+esc(x.player_name)+'</small>: '+esc(x.message)+'</p>').join('')||'<p>Nenhuma mensagem ainda.</p>';
 rolls.innerHTML=s.rolls.map(x=>'<p><small>'+esc(x.player_name)+'</small> '+esc(x.action_name)+': <b>'+x.total+'</b> ('+x.hope_die+' Hope / '+x.fear_die+' Fear) — '+esc(x.outcome)+'</p>').join('')||'<p>Nenhuma rolagem ainda.</p>';
}
async function refresh(){try{const res=await fetch(api+'&action=state',{credentials:'same-origin'});if(!res.ok)throw Error('Acesso negado');render(await res.json());document.querySelector('#net-status').textContent='Sincronizado';}catch(e){document.querySelector('#net-status').textContent='Sem conexão';}}
map.addEventListener('click',async e=>{
 if(!selected)return;
 const rect=map.getBoundingClientRect(),x=(e.clientX-rect.left)/rect.width,y=(e.clientY-rect.top)/rect.height;
 try{await send('move',{x:x.toFixed(3),y:y.toFixed(3)});await refresh();}catch(err){alert(err.message);}
});
document.querySelector('#roll-form').addEventListener('submit',async e=>{
 e.preventDefault();const f=new FormData(e.currentTarget);try{
 const response=await send('roll',Object.fromEntries(f.entries()));const r=response.roll;
 document.querySelector('#dice-hope').textContent=r.hope;document.querySelector('#dice-fear').textContent=r.fear;
 document.querySelector('#roll-result').textContent='Total '+r.total+' — '+r.outcome;await refresh();
 }catch(err){alert(err.message);}
});
document.querySelector('#chat-form').addEventListener('submit',async e=>{
 e.preventDefault();const f=new FormData(e.currentTarget);try{await send('event',{message:String(f.get('message')||'')});e.currentTarget.reset();await refresh();}catch(err){alert(err.message);}
});
refresh();setInterval(()=>{if(document.visibilityState==='visible')refresh()},2500);
})();