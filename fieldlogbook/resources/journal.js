'use strict';
const phone=typeof openPhone==='function';
const $=s=>document.querySelector(s), main=$('main'), statusBox=$('#status');
const roles=['Participant','Lead rifle','Second rifle'];
const species=['Elephant bull','Elephant breeding herd','Buffalo bull','Buffalo breeding herd','White rhinoceros','Black rhinoceros','Hippopotamus','Lion','Leopard'];
const mark=i=>`<span class="mark animal-${[0,0,1,1,2,3,4,5,6][i]}" aria-hidden="true"></span>`;
const structures=['Male','Female','Breeding herd','Mixed','Unknown'];
const days=['Off','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const options=(list,selected,icons=[])=>list.map((v,i)=>`<option value="${esc(v)}" ${v===selected?'selected':''}>${icons[i]||''} ${esc(v)}</option>`).join('');
const time=t=>Number(t.slice(0,2))*60+Number(t.slice(3));
const hours=n=>(n/60).toFixed(2).replace(/\.?0+$/,'');
const duration=w=>time(w.end)-time(w.start);
const base='../../../index.php?module=fieldlogbook';
const ns='fieldlogbook:'+location.pathname+':';
let account, server, view='home', busy=false, draft, keyDB;
const local=k=>ns+account.owner+':'+k;
const read=k=>JSON.parse(localStorage.getItem(local(k))||'null');
const write=(k,v)=>localStorage.setItem(local(k),JSON.stringify(v));
const pending=()=>Object.keys(localStorage).filter(k=>k.startsWith(local('queue:'))).map(k=>JSON.parse(localStorage[k]));
const say=text=>statusBox.textContent=text;
$('#help').onclick=()=>$('dialog').showModal();
if(!phone && 'serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(()=>say('Offline launch unavailable. Keep this page open.'));
async function request(action,body){
  const response=await fetch(base+'&action='+action,{cache:'no-store',redirect:'error',...(body?{
    method:'POST',headers:{'X-CSRF-Token':server.token,'Content-Type':'application/json'},
    body:JSON.stringify({...body,account:account.owner})
  }:{})});
  if(!response.ok) throw Error(String(response.status));
  const data=await response.json();
  if(!data.owner||!data.token) throw Error('session');
  if(account && data.owner!==account.owner) throw Error('account');
  return data;
}
function showState(){
  say((server?'Synced':'Offline · drafts on device')+' · '+account.name+' · '+pending().length+' pending');
}
async function sync(settings){
  if(busy)return;
  busy=true;
  try{
    server=await request('journal');
    if(settings)server=await request('settings',settings);
    for(const envelope of pending()){
      server=await request('entry',envelope);
      localStorage.removeItem(local('queue:'+JSON.parse(envelope.data).id));
    }
    showState();
    if(view==='home'||view==='journal'||settings) render(view);
    if(settings)say('Delivery settings saved.');
  }catch(e){
    if(e.message==='409'){render('settings');say('Settings changed elsewhere. Review the current values before saving.');}
    else if(e.message==='422')say('Check your details. Changes were rejected. Pending walks remain on this device.');
    else{
      server=null;
      if(!navigator.onLine)showState();
      else say('Unable to sync. Sign in with the same account and retry. Unsent walks stay here.');
    }
  }finally{busy=false;}
}
function summary(walks){
  const minutes=roles.map(role=>walks.filter(w=>w.role===role).reduce((n,w)=>n+duration(w),0));
  const animals=walks.flatMap(w=>w.animals);
  return `<div class="metrics">${['Participant','Rifle combined','Encounters'].map((label,i)=>{
    const n=[minutes[0],minutes[1]+minutes[2],animals.length][i],goal=[50,10][i];
    return `<div>${label}<strong>${goal?hours(n)+' h':n}</strong>${goal?`<progress aria-label="${label}" value="${n}" max="${goal*60}"></progress>of ${goal} h`:walks.length+(walks.length===1?' walk':' walks')}</div>`;
  }).join('')}</div><p>Lead rifle · ${hours(minutes[1])} h &nbsp; Second rifle · ${hours(minutes[2])} h</p>
  <details><summary>Subgroups · ${new Set(animals.map(a=>a.species)).size} of 9 recorded</summary>
  ${species.map((s,i)=>`<p>${mark(i)} ${s} · ${animals.filter(a=>a.species===s).length}</p>`).join('')}</details>`;
}
function report(w){
  return `<h2>${esc(w.area)} · ${esc(w.date)}</h2>
  <p>${esc(w.start)} – ${esc(w.end)} · ${hours(duration(w))} h · ${esc(w.role)} · Group of ${esc(w.size)}</p>
  <p>Lead rifle · ${esc(w.lead)}<br>Second rifle · ${esc(w.second)}<br>Facilitator · ${esc(w.mentor)}</p>
  <h3>Encounters</h3>${w.animals.map(a=>`<p>${esc(a.species)} · ${esc(a.number)} · ${esc(a.structure)} · ${esc(a.distance)} m</p>`).join('')||'No encounters'}
  <h3>Trails report</h3><p class="report">${esc(w.report)}</p>
  ${w.signed?`<p>Signed by ${esc(w.name)} · ${esc(w.signed)}<br>${esc(w.reference||'Pending upload')}</p>`:''}`;
}
function render(next){
  if(phone){
    phoneStatus();
    if(next==='walk'&&!device.writable())next='settings';
  }
  view=next;
  $('nav').hidden=false;
  for(const b of document.querySelectorAll('nav button'))b.setAttribute('aria-current',String(b.dataset.view===next));
  const walks=server?.walks||[];
  const queue=phone?[]:pending().map(e=>JSON.parse(e.data));
  const entries=[...queue,...walks.filter(w=>!queue.some(q=>q.id===w.id))];
  const list=entries.slice(0,next==='home'?3:undefined).map(w=>`<details><summary>${esc(w.date)} · ${esc(w.area)} · ${hours(duration(w))} h ${w.reference?'✓':'↑'}</summary>${report(w)}</details>`).join('');
  if(next==='walk')return editor();
  if(phone&&next==='settings')return phoneSettings();
  if(next==='settings'){
    const s=server?.settings;
    main.innerHTML=`<h1>Settings</h1><p>${esc(account.name)}</p><article><h2>Weekly email</h2>
    <p>Send all synced walks, locations and reports to one trusted address on the selected day (South African time).</p>
    ${s?`<form id="delivery"><label>Recipient<input type="email" maxlength="254" name="email" value="${esc(s.email)}"></label>
    <label>Delivery day<select name="day">${options(days,days[s.day])}</select></label><button>Save settings</button></form>`:'Reconnect to change delivery.'}</article>
    <button id="retry">Retry sync</button> <a href="${base}" target="_blank" rel="noopener">Sign in</a>`;
    if(s)$('#delivery').onsubmit=async e=>{
      e.preventDefault();
      const f=e.target,day=f.elements.day.selectedIndex;
      f.email.required=day>0;
      if(!f.reportValidity()||busy)return;
      f.querySelector('button').disabled=true;
      await sync({day,email:f.email.value.trim(),revision:s.revision});
      f.querySelector('button').disabled=false;
    };
  }else{
    const home=next==='home';
    main.innerHTML=(home?`<section class="sun"><small>ELECTIVE A</small><h1>Viewing Potentially Dangerous Animals</h1><button class="gold" data-view="walk">${read('draft')?'Continue walk':'＋ Log a walk'}</button></section>`:'<h1>Field journal</h1>')+
    (server?summary(entries):'<p>Reconnect for your full history and totals.</p>')+
    `<div class="row"><h2>${home?'Recent walks':'All walks'}</h2>${phone?'':'<button id="retry">Sync</button>'}</div>${list||'<p>Your first walk starts here.</p>'}`+
    (!home&&walks.length?`<button id="print">Print / Save PDF</button><p>${phone?'Save a copy before changing phones.':'Includes synced walks only.'}</p>
    <section class="paper"><h1>Elective A · Viewing Potentially Dangerous Animals</h1><h2>${esc(account.name)}</h2>
    ${summary(walks)}<h3>Facilitator assessment</h3><p>Competent in Elective A &nbsp; Yes / No<br>Lead rifle &nbsp; Yes / No<br>Second rifle &nbsp; Yes / No</p>
    <p>Feedback ___________________________________________</p><p class="signature">Name __________________ Signature ______________ Date __________</p>
    ${[...walks].reverse().map(w=>`<article>${report(w)}<p class="signature">Facilitator signature _______________________ Date __________</p></article>`).join('')}</section>`:'');
    if($('#print')){$('.paper details').open=true;$('#print').onclick=()=>window.print();}
  }
  if(phone)phoneJournal();
  if($('#retry'))$('#retry').onclick=()=>sync();
}
document.addEventListener('click',e=>{
  if(e.target.dataset.view){render(e.target.dataset.view);window.scrollTo(0,0);}
});
function editor(){
  const today=new Date();
  draft=read('draft')||{date:new Date(today-today.getTimezoneOffset()*60000).toISOString().slice(0,10),animals:[]};
  const field=(key,label,type='text',obj=draft)=>`<label>${label}<input required name="${key}" type="${type}" value="${esc(obj[key])}" ${type==='number'?`min="${key==='distance'?0:1}" max="${key==='size'?999:99999}"`:'maxlength="120"'}></label>`;
  const sighting=(a={})=>`<fieldset><legend>Encounter</legend>
    <div class="species">${species.map((s,i)=>`<button type="button" data-species="${i}" aria-pressed="${a.species===s}">${mark(i)}${i===6?'Hippo':s}</button>`).join('')}</div>
    <label>Species<select name="species" required><option value="">Choose species</option>${options(species,a.species)}</select></label>
    <label>Structure<select name="structure">${options(structures,a.structure||'Unknown')}</select></label>
    <div class="grid">${field('number','Animals','number',a)}${field('distance','Distance (m)','number',a)}</div>
    <button type="button" class="remove">Remove encounter</button></fieldset>`;
  main.innerHTML=`<h1>Log a walk</h1><form id="entry"><article>
    ${field('date','Date','date')}<div class="grid">${field('start','Start','time')}${field('end','End','time')}</div>
    ${field('area','Area of operation')}${field('size','Group size','number')}
    ${field('lead','Lead rifle')}${field('second','Second rifle')}${field('mentor','Facilitator or mentor')}
    <label>My role<select name="role">${options(roles,draft.role)}</select></label></article>
    <h2>Encounters</h2><div id="animals">${draft.animals.map(sighting).join('')}</div>
    <button type="button" id="add">＋ Add encounter</button>
    <article><h2>Trails report</h2><p>Describe the route, wind, sun, terrain, vegetation and cover. Include behaviour, approach, retreat, escape routes for guests and animals, and your strengths and weaknesses.</p>
    <label>Type or use your keyboard microphone<textarea required rows="8" maxlength="8000" name="report">${esc(draft.report)}</textarea></label></article>
    <div class="row"><button>Review walk</button><button id="discard" type="button">Discard draft</button></div></form><div id="review"></div>`;
  const form=$('#entry');
  form.onchange=e=>{
    if(e.target.name!=='species')return;
    const i=species.indexOf(e.target.value);
    const group=e.target.closest('fieldset');
    group.querySelectorAll('[data-species]').forEach((b,j)=>b.setAttribute('aria-pressed',String(i===j)));
    if(i<0)return;
    e.target.closest('fieldset').querySelector('[name=structure]').value=i<4?(i%2?'Breeding herd':'Male'):'Unknown';
    save();
  };
  function save(){
    const {species,number,distance,structure,...fields}=Object.fromEntries(new FormData(form));
    fields.size=fields.size===''?'':Number(fields.size);
    fields.animals=[...form.querySelectorAll('fieldset')].map(group=>Object.fromEntries([...group.querySelectorAll('input,select')].map(el=>[el.name,el.type==='number'&&el.value!==''?Number(el.value):el.value])));
    draft=fields;
    form.end.setCustomValidity(fields.end&&fields.end<=fields.start?'End must be later on the same day.':'');
    try{write('draft',draft);say('Draft saved on this device');}
    catch{say('Storage unavailable. Keep this tab open.');}
  }
  form.oninput=save;
  $('#discard').onclick=()=>{
    if(confirm('Discard this unsigned walk from this device?')){
      localStorage.removeItem(local('draft'));render('home');window.scrollTo(0,0);
    }
  };
  $('#add').onclick=()=>{
    if(draft.animals.length>=100)return;
    $('#animals').insertAdjacentHTML('beforeend',sighting());
    $('#animals').lastElementChild.querySelector('button').focus();
    save();
  };
  form.onclick=e=>{
    const button=e.target.closest('[data-species]');
    if(button){
      const select=button.closest('fieldset').querySelector('[name=species]');
      select.value=species[button.dataset.species];
      select.dispatchEvent(new Event('change',{bubbles:true}));
    }
    if(e.target.matches('.remove')&&confirm('Remove this encounter?')){e.target.closest('fieldset').remove();save();}
  };
  form.onsubmit=e=>{
    e.preventDefault();save();
    for(const el of form.querySelectorAll('input,textarea'))if(!el.value.trim()){el.focus();return;}
    if(!form.reportValidity())return;
    if(new TextEncoder().encode(JSON.stringify(JSON.stringify(draft))).length>44000){
      say('Report too long to sync. Shorten it before signing.');window.scrollTo(0,0);return;
    }
    form.hidden=true;
    $('#review').innerHTML=`<article>${report(draft)}<p>I, ${esc(account.name)}, confirm this record is accurate. Signing locks this walk with a local key.</p>
    <div class="row"><button id="edit">Edit</button><button id="sign">Sign walk</button></div></article>`;
    window.scrollTo(0,0);
    $('#edit').onclick=()=>{form.hidden=false;$('#review').replaceChildren();};
    $('#sign').onclick=sign;
  };
}
function database(){
  return new Promise((resolve,reject)=>{
    const r=indexedDB.open(ns+'keys',1);
    r.onupgradeneeded=()=>r.result.createObjectStore('keys');
    r.onsuccess=()=>resolve(r.result);
    r.onerror=()=>reject(r.error);
  });
}
async function signingKey(){
  keyDB??=await database();
  const access=value=>new Promise((resolve,reject)=>{
    const tx=keyDB.transaction('keys',value?'readwrite':'readonly'),store=tx.objectStore('keys');
    const req=value?store.add(value,account.owner):store.get(account.owner);
    tx.oncomplete=()=>resolve(req.result);
    tx.onabort=()=>reject(tx.error);
  });
  const existing=await access();
  if(existing)return existing;
  const pair=await crypto.subtle.generateKey({name:'RSASSA-PKCS1-v1_5',modulusLength:2048,publicExponent:new Uint8Array([1,0,1]),hash:'SHA-256'},false,['sign','verify']);
  await access(pair);
  return pair;
}
async function sign(){
  if(phone&&!device.writable()){render('settings');return;}
  const buttons=document.querySelectorAll('button');
  buttons.forEach(b=>b.disabled=true);
  try{
    const pair=await signingKey(), id=crypto.randomUUID();
    const data=JSON.stringify({...draft,...account,id,signed:new Date().toISOString()});
    const encode=buffer=>btoa(String.fromCharCode(...new Uint8Array(buffer)));
    const key=encode(await crypto.subtle.exportKey('spki',pair.publicKey));
    const signature=encode(await crypto.subtle.sign('RSASSA-PKCS1-v1_5',pair.privateKey,new TextEncoder().encode(data)));
    if(phone)await savePhoneWalk({data,key,signature});
    else write('queue:'+id,{data,key,signature});
    localStorage.removeItem(local('draft'));
    render('journal');
    window.scrollTo(0,0);
    if(phone){say('Signed and saved on this phone.');return;}
    say('Signed on device · pending sync');
    await sync();
  }catch{say('Could not finish signing. Check browser storage and HTTPS. Review Journal before retrying.');}
  finally{buttons.forEach(b=>b.disabled=false);}
}
async function openJournal(){
  try{
    server=await request('journal');
    account={owner:server.owner,name:server.name};
    localStorage.setItem(ns+'profile',JSON.stringify(account));
  }catch{
    if(!navigator.onLine)account=JSON.parse(localStorage.getItem(ns+'profile')||'null');
  }
  if(!account){
    say('Open online with your Chisimba account and allow local storage first.');
    main.innerHTML=`<a href="${base}">Sign in</a>`;
    return;
  }
  showState();render('home');
  window.addEventListener('online',()=>sync());
  window.addEventListener('offline',()=>{server=null;showState();});
  if(server&&pending().length)await sync();
}
if(phone)openPhone();else openJournal();
