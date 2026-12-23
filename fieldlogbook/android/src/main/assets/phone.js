'use strict';
// The installed edition never requests a Chisimba session or uploads a walk.
const device=window.WildPhone;
let records;
function openRecords(){
  return new Promise((resolve,reject)=>{
    const request=indexedDB.open('wild-walks',1);
    request.onupgradeneeded=()=>request.result.createObjectStore('walks');
    request.onsuccess=()=>resolve(request.result);
    request.onerror=()=>reject(request.error);
  });
}
function recordRequest(operation,mode='readonly'){
  return new Promise((resolve,reject)=>{
    const tx=records.transaction('walks',mode);
    const r=operation(tx.objectStore('walks'));
    tx.oncomplete=()=>resolve(r.result);
    tx.onabort=()=>reject(tx.error);
  });
}
async function savePhoneWalk(envelope){
  if(!device.writable())throw Error('expired');
  const walk=JSON.parse(envelope.data);
  const hash=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(envelope.data));
  const reference=Array.from(new Uint8Array(hash).slice(0,8),b=>b.toString(16).padStart(2,'0')).join('');
  await recordRequest(store=>store.add({...envelope,reference},walk.id),'readwrite');
  server.walks.push({...walk,reference});
  sortWalks();
}
function sortWalks(){
  server.walks.sort((a,b)=>(b.date+b.start).localeCompare(a.date+a.start));
}
async function openPhone(){
  const name=localStorage.getItem('wild-name');
  if(!name){
    main.innerHTML=`<section class="sun"><h1>Viewing Potentially Dangerous Animals</h1></section>
    <article><h2>Welcome to the bush</h2><p>One free calendar month, then a once-off Play purchase to keep adding walks. No automatic charge. Reading and exporting stay free.</p>
    <form><label>Your full name<input maxlength="120" required autocomplete="name"></label>
    <p>This name appears on signed walks. Your records live on this phone. Export before uninstalling.</p><button>Start journal</button></form></article>`;
    main.querySelector('form').onsubmit=e=>{
      e.preventDefault();
      const name=main.querySelector('input').value.trim();
      if(!name)return;
      localStorage.setItem('wild-name',name);
      openPhone();
    };
    return;
  }
  account={owner:'device',name};
  try{
    records=await openRecords();
    const saved=await recordRequest(store=>store.getAll());
    server={walks:await Promise.all(saved.map(verifiedWalk)),settings:read('settings')||{email:'',day:0}};
    sortWalks();
    render('home');
  }catch{say('Device storage unavailable. Restart the app without clearing data.');}
}
function phoneStatus(){
  say(account.name+' · '+(device.owned()?'Lifetime access':device.writable()?'Trial ends '+device.expiry():'Read and export access'));
}
function phoneSettings(){
  const s=server.settings;
  main.innerHTML=`<h1>Settings</h1><article><h2>My journal</h2>
    <form id="profile"><label>Name for future signatures<input name="learner" maxlength="120" required value="${esc(account.name)}"></label>
    <label>Email recipient<input name="email" type="email" maxlength="254" value="${esc(s.email)}"></label>
    <button>Save details</button></form><p>Keep a copy outside this phone. Uninstalling deletes your journal.</p></article>
    <article><h2>Weekly reminder</h2><label>Day<select id="day">${options(days.slice(1),days[s.day||5])}</select></label>
    <p>Save a weekly 17:00 event in your calendar. Change or remove it there. Send your journal manually from Journal.</p>
    <button id="remind">Add to calendar</button></article><article id="access"></article>`;
  $('#profile').onsubmit=e=>{
    e.preventDefault();
    const name=e.target.elements.learner.value.trim();
    if(!name)return;
    localStorage.setItem('wild-name',name);
    account.name=name;
    server.settings.email=e.target.elements.email.value.trim();
    write('settings',server.settings);
    say('Personal details saved on this device.');
  };
  $('#remind').onclick=()=>{
    server.settings.day=$('#day').selectedIndex+1;
    write('settings',server.settings);
    device.reminder(server.settings.day);
  };
  refreshAccess();
}
window.refreshAccess=function(){
  if(!account || !server)return;
  phoneStatus();
  if(!$('#access'))return;
  const price=device.price();
  $('#access').innerHTML='<h2>Google Play</h2>'+(device.owned()?'<p>Lifetime access active</p>':
    `<p>${device.writable()?'Free until '+esc(device.expiry()):'Trial complete. Your walks remain available to read and export.'}</p>
    ${price?`<button id="buy">Unlock once · ${esc(price)}</button>`:'<p>Connect to Google Play for pricing.</p>'}
    <p><button id="restore">Restore purchases</button></p>`);
  if($('#buy'))$('#buy').onclick=()=>device.buy();
  if($('#restore'))$('#restore').onclick=()=>device.restore();
};
function phoneJournal(){
  if(!$('#print'))return;
  $('#print').onclick=()=>device.printJournal();
  $('#print').insertAdjacentHTML('afterend',' <button id="email">Email journal</button>');
  $('#email').onclick=()=>{
    if(!server.settings.email){render('settings');$('#profile').elements.email.focus();say('Save a recipient before emailing your journal.');return;}
    if(!confirm('Share all walks, feedback and signatures with '+server.settings.email+'?'))return;
    const paper=$('.paper').cloneNode(true);
    paper.querySelectorAll('.mark,.herd').forEach(el=>el.remove());
    const content=`<!doctype html><html lang="en"><meta charset="utf-8">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      <title>Viewing Potentially Dangerous Animals</title>
      <style>body{font:16px/1.5 system-ui;color:#113b33;max-width:760px;margin:auto;padding:20px;overflow-wrap:anywhere}
      article{border-top:2px solid #113b33;break-before:page} .report{white-space:pre-wrap}
      img{display:block;width:220px;max-width:100%}.signed-block{break-inside:avoid;margin:20px 0}
      strong{margin:0 10px}</style><body>${paper.innerHTML}</body></html>`;
    device.email(server.settings.email,content);
  };
}
