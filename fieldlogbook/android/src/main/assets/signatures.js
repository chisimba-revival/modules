'use strict';

// The two handwritten marks are evidence on a single device. The device key
// seals the record. It does not authenticate the people holding the phone.
function signatureBox(label){
  return `<div class="ink"><div class="row"><strong>${label}</strong><button type="button" id="clearInk">Clear</button></div>
    <canvas width="840" height="320" aria-label="${label}"></canvas>
    <small id="inkStatus" role="status">Sign with a finger or stylus</small></div>`;
}
function signaturePad(){
  const canvas=$('.ink canvas'),ctx=canvas.getContext('2d');
  let pointer=null,previous,length=0;
  function clear(){
    ctx.clearRect(0,0,canvas.width,canvas.height);
    pointer=null;length=0;
    $('#inkStatus').textContent='Sign with a finger or stylus';
  }
  $('#clearInk').onclick=clear;
  ctx.lineWidth=5;ctx.lineCap='round';ctx.strokeStyle='#103444';
  function point(e){
    const r=canvas.getBoundingClientRect();
    return [(e.clientX-r.left)*canvas.width/r.width,(e.clientY-r.top)*canvas.height/r.height];
  }
  canvas.onpointerdown=e=>{
    if(pointer!==null||e.button!==0)return;
    canvas.setPointerCapture(e.pointerId);
    pointer=e.pointerId;previous=point(e);
  };
  canvas.onpointermove=e=>{
    if(pointer!==e.pointerId)return;
    const next=point(e);
    ctx.beginPath();ctx.moveTo(...previous);ctx.lineTo(...next);ctx.stroke();
    length+=Math.hypot(next[0]-previous[0],next[1]-previous[1]);
    previous=next;
    if(length>=18)$('#inkStatus').textContent='Use Clear to sign again';
  };
  canvas.onlostpointercapture=canvas.onpointercancel=canvas.onpointerup=e=>{
    if(pointer===e.pointerId)pointer=null;
  };
  return ()=>{
    if(length>=18)return canvas.toDataURL('image/png');
    $('#inkStatus').textContent='Please sign in the box first.';
    canvas.scrollIntoView({block:'center'});
    return null;
  };
}
const bytes=text=>new TextEncoder().encode(text);
const decode64=text=>Uint8Array.from(atob(text),c=>c.charCodeAt(0));
async function fingerprint(data){
  const hash=await crypto.subtle.digest('SHA-256',bytes(data));
  return Array.from(new Uint8Array(hash),b=>b.toString(16).padStart(2,'0')).join('');
}
async function verifiedWalk(item){
  const walk=JSON.parse(item.data);
  try{
    const algorithm={name:'RSASSA-PKCS1-v1_5',hash:'SHA-256'};
    const verify=async record=>{
      const key=await crypto.subtle.importKey('spki',decode64(record.key),algorithm,false,['verify']);
      return crypto.subtle.verify(algorithm,key,decode64(record.signature),bytes(record.data));
    };
    if(!await verify(item))throw Error();
    const hash=await fingerprint(item.data);
    const result={...walk,reference:hash.slice(0,16)};
    if(item.approval){
      const a=JSON.parse(item.approval.data);
      if(a.walkHash!==hash || !await verify(item.approval))throw Error();
      result.approval=a;
    }
    return result;
  }catch{
    return {...walk,invalid:true,approval:null,reference:'Signature check failed'};
  }
}
function signatureImage(ink,label){
  return ink?`<img class="signature-image" alt="${label}" src="${esc(ink)}">`:'';
}
function signatureReport(w){
  if(w.invalid)return '<p>Signature check failed. Retain the original record for review.</p>';
  const stamp=t=>esc(new Date(t).toLocaleString('en-GB'));
  const a=w.approval;
  return `<div class="signed-block"><b>Learner · ${esc(w.name)}</b>
    ${signatureImage(w.ink,'Learner signature')}<small>Signed on device · ${stamp(w.signed)} · ${esc(w.reference)}</small></div>
    ${a?`<div class="signed-block"><b>Facilitator · ${esc(a.name)}</b>
      ${a.feedback?`<p class="report">${esc(a.feedback)}</p>`:''}
      ${signatureImage(a.ink,'Facilitator signature')}<small>Signed on device · ${stamp(a.signed)}</small></div>`:'<p>Awaiting facilitator signature</p>'}`;
}
function approvalButton(w){
  if(w.invalid)return '<span>Signature check failed</span>';
  if(w.approval)return '<span class="confirmed">✓ Fully signed</span>';
  return `<button type="button" data-approve="${esc(w.id)}">Facilitator sign-off</button>`;
}
function handover(w){
  if(!w||w.approval||w.invalid)return;
  $('nav').hidden=true;
  $('#help').hidden=true;
  say('Facilitator review · '+w.name);
  main.innerHTML=`<h1>Confirm this walk</h1>${reviewWalk(w)}
    <article>${signatureReport(w)}</article>
    <form id="approval"><article>
      <label>Facilitator name<input name="facilitator" maxlength="120" required value="${esc(w.mentor)}"></label>
      <label>Feedback (optional)<textarea name="feedback" rows="3" maxlength="2000"></textarea></label>
      <p>I confirm this walk and the encounters recorded above. My name, signature and feedback will appear in the learner’s exports.</p>
      ${signatureBox('Facilitator signature')}
      <div class="row"><button type="button" id="later">Back</button><button>Confirm &amp; sign</button></div>
      <p role="alert" id="approvalError"></p></article></form>`;
  window.scrollTo(0,0);
  const ink=signaturePad(),form=$('#approval');
  function leave(){
    $('#help').hidden=false;
    render('journal');window.scrollTo(0,0);
  }
  $('#later').onclick=leave;
  form.onsubmit=async e=>{
    e.preventDefault();
    const name=form.elements.facilitator.value.trim();
    if(!name){form.elements.facilitator.focus();return;}
    const mark=ink();
    if(!mark)return;
    const buttons=form.querySelectorAll('button');
    buttons.forEach(b=>b.disabled=true);
    try{
      const item=await recordRequest(store=>store.get(w.id));
      const original=await verifiedWalk(item);
      if(original.invalid||item.approval||original.reference!==w.reference)throw Error();
      const approval={walkHash:await fingerprint(item.data),name,feedback:form.elements.feedback.value.trim(),
        signed:new Date().toISOString(),ink:mark};
      const seal=await sealRecord(JSON.stringify(approval));
      // Check again in the write transaction so a second window cannot replace a signature.
      await recordRequest(store=>{
        const current=store.get(w.id);
        current.onsuccess=()=>{
          if(current.result?.approval||current.result?.data!==item.data){store.transaction.abort();return;}
          store.put({...item,approval:seal},w.id);
        };
        return current;
      },'readwrite');
      w.approval=approval;
      leave();say('Fully signed · saved on this phone');
    }catch{
      $('#approvalError').textContent='Sign-off could not be saved. Check storage and reopen the walk before retrying.';
      buttons.forEach(b=>b.disabled=false);
    }
  };
}
