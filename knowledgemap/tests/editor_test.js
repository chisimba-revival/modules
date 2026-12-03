/** Behaviour regressions for chapter ordering and movement. @author Derek Keats */
const fs = require('fs'), vm = require('vm'), assert = require('assert');
let source = fs.readFileSync(__dirname + '/../resources/knowledgemap.js', 'utf8').replace('    boot();', '    globalThis.KnowledgeMap = ReadOnlyKnowledgeMap;');
const context = {document: {}, window: {crypto: {randomUUID: () => 'newnode'}}, crypto: {randomUUID: () => 'newnode'}, Map, Set};
vm.createContext(context); vm.runInContext(source, context);
const proto = context.KnowledgeMap.prototype;
function fixture() {
 const map = Object.create(proto);
 map.graph = {rootId:'root', nodes: ['root','a','b','c','d'].map(id => ({id,title:id,presentation:{}})), relationships:['a','b','c','d'].map((id,order) => ({type:'contains',from:'root',to:id,order}))};
 map.nodes = new Map(map.graph.nodes.map(n=>[n.id,n])); map.reindex(); map.pinBranchSides();
 map.positions = new Map(); map.viewport = {clientWidth:900,clientHeight:600,scrollTop:0,scrollLeft:0}; map.lines = {style:{},setAttribute(){}}; map.nodeLayer = {style:{},querySelector(){},querySelectorAll(){return []}}; map.zoom=1;
 map.render = ()=>{}; map.select = n=>{map.selectedId=n.id}; map.dirty = ()=>{}; map.layout(); return map;
}
let m=fixture(); m.selectedId='d'; m.moveSelected(-1);
assert.deepEqual(Array.from(m.children.get('root')),['a','d','b','c']);
assert(m.positions.get('d').y < m.positions.get('b').y); assert.equal(m.nodes.get('b').presentation.side,'left');
m.addSibling('d'); assert.deepEqual(Array.from(m.children.get('root')),['a','d','node-newnode','b','c']);
assert.equal(m.nodes.get('node-newnode').presentation.side,'left');
assert(m.graph.relationships.every(r=>r.order<2147483647));
m=fixture(); let root=m.positions.get('root'); m.placeMainBranch('c',root.x-400,0); m.layout();
assert.equal(m.nodes.get('c').presentation.side,'left'); assert(m.positions.get('c').y<m.positions.get('b').y);
assert.equal(m.nodes.get('a').presentation.side,'right');
m.nodes.get('b').presentation.collapsed=true; m.nodes.get('a').presentation.offsetX=150;
m.reparent('a','b'); assert.equal(m.parentOf('a'),'b'); assert.equal(m.nodes.get('b').presentation.collapsed,false); assert.equal(m.nodes.get('a').presentation.offsetX,undefined); assert(m.positions.has('a'));
m.reparent('b','a'); assert.equal(m.parentOf('b'),'root');
m.reparent('root','a'); assert.equal(m.parentOf('root'),null);
m.draggedId='a'; m.clearDrag(); assert.equal(m.draggedId,null);
console.log('PASS: same-side reorder, stable sides, sibling insertion, bounded ranks, non-overlapping chapter drop, expanded reparent target, cycle/root rejection, drag cleanup');

// Apply unrelated details without replacing an explicitly chosen decorative icon.
context.document.addEventListener = ()=>{};
m=fixture(); m.selectedId='a';
let submit;
const form={elements:{title:{value:'Edited chapter'},description:{value:'Notes',addEventListener(){}},color:{value:'#f3f8ef',addEventListener(){}},side:{value:'right',disabled:false},mediaIntent:{value:'create-video'}},addEventListener(name,handler){if(name==='submit')submit=handler}};
m.root={querySelectorAll(){return []},querySelector(selector){return selector==='[data-knowmap-node-form]'?form:null}};
m.editable=true;m.nodes.get('a').presentation.mediaIntent='create-video';m.nodes.get('a').presentation.icon='lucide:star';m.bind();submit({preventDefault(){}});
assert.equal(m.nodes.get('a').presentation.icon,'lucide:star');
form.elements.mediaIntent.value='use-text';submit({preventDefault(){}});
assert.equal(m.nodes.get('a').presentation.icon,'lucide:file-text');
form.elements.mediaIntent.value='';submit({preventDefault(){}});
assert.equal(m.nodes.get('a').presentation.mediaIntent,undefined);
console.log('PASS: applying details retains decoration, changing purpose selects its icon, clearing purpose removes semantics');

// Control network completion to exercise overlapping saves and edits in flight.
(async function(){
 const map=fixture();let requests=[],states=[];
 context.FormData=class{constructor(){this.values={}} append(k,v){this.values[k]=v}};
 context.fetch=(url,options)=>new Promise(resolve=>requests.push({url,options,resolve}));
 map.root={dataset:{knowmapSaveUrl:'/save',knowmapCsrf:'token-1'}};
 map.graph.map={id:'fixture',revision:1};map.setSaveState=(state,message)=>states.push(state);
 map.dirty=proto.dirty;map.dirty();map.save();map.save();
 assert.equal(requests.length,1);assert.equal(states.at(-1),'saving');
 map.nodes.get('a').title='Edited during save';map.dirty();
 const complete=async(body)=>{requests.at(-1).resolve({status:200,json:()=>Promise.resolve(body)});await new Promise(resolve=>setImmediate(resolve));};
 await complete({ok:true,revision:2,csrfToken:'token-2'});
 assert.equal(map.graph.map.revision,2);assert.equal(states.at(-1),'unsaved');
 map.save();assert.equal(requests.length,2);assert.equal(requests[1].options.body.values.revision,2);
 assert.equal(requests[1].options.body.values.csrf_token,'token-2');
 assert.equal(JSON.parse(requests[1].options.body.values.document).nodes.find(n=>n.id==='a').title,'Edited during save');
 await complete({ok:true,revision:3,csrfToken:'token-3'});assert.equal(states.at(-1),'saved');
 map.save();await complete({ok:false,message:'Conflict',csrfToken:'token-4'});
 assert.equal(states.at(-1),'error');assert.equal(map.saving,false);assert.equal(map.root.dataset.knowmapCsrf,'token-4');
 console.log('PASS: saves serialise, pending edits remain unsaved, next save uses fresh revision/token, failures retain error state');
})().catch(error=>{console.error(error);process.exitCode=1});

// Cancellation must make a subsequent drop inert, including window focus loss.
{
 const map=fixture(),events={},globalEvents={},windowEvents={};
 const classes=new Set(['is-panning']);
 map.viewport.addEventListener=(name,fn)=>events[name]=fn;
 map.viewport.classList={add:name=>classes.add(name),remove:name=>classes.delete(name)};
 map.viewport.hasPointerCapture=()=>false;
 context.document.addEventListener=(name,fn)=>globalEvents[name]=fn;
 context.window.addEventListener=(name,fn)=>windowEvents[name]=fn;
 map.editable=true;map.bindCanvas();map.draggedId='a';map.dragAnchor={x:10,y:20};
 globalEvents.keydown({key:'Escape'});
 assert.equal(map.draggedId,null);assert.equal(map.dragAnchor,null);
 const before=JSON.stringify(map.graph);
 events.drop({target:{closest:()=>null},preventDefault(){throw new Error('Cancelled drop was processed');}});
 assert.equal(JSON.stringify(map.graph),before);
 map.panning={};map.draggedId='b';windowEvents.blur();
 assert.equal(map.panning,null);assert.equal(map.draggedId,null);assert(!classes.has('is-panning'));
 map.panning={};events.lostpointercapture({pointerId:1});assert.equal(map.panning,null);
 console.log('PASS: Escape cancels later drops, window blur clears movement, lost capture ends panning');
}

// Immediate colour and visibility updates are repeatable and state-driven.
let coloured=fixture();coloured.selectedId='a';let dirtyCount=0;coloured.dirty=()=>dirtyCount++;
coloured.setNodeColour('#123456');coloured.setNodeColour('#abcdef');
assert.equal(coloured.nodes.get('a').presentation.color,'#abcdef');assert.equal(dirtyCount,2);
coloured.setNodeColour('invalid');assert.equal(dirtyCount,2);
let remembered=[];coloured.rememberColour=colour=>remembered.push(colour);
coloured.setNodeColour('#112233',false);coloured.setNodeColour('#445566',false);coloured.setNodeColour('#445566',true);
assert.deepEqual(remembered,['#445566']);
let icons=[{dataset:{knowmapVisibilityIcon:'show'}},{dataset:{knowmapVisibilityIcon:'hide'}}],expanded;
let disclosure={setAttribute(key,value){expanded=value},querySelectorAll(){return icons}};
coloured.setVisibilityControl(disclosure,true);assert.equal(expanded,'false');assert.equal(icons[0].hidden,false);assert.equal(icons[1].hidden,true);
coloured.setVisibilityControl(disclosure,false);assert.equal(expanded,'true');assert.equal(icons[0].hidden,true);assert.equal(icons[1].hidden,false);
console.log('PASS: repeated immediate colour changes and both disclosure icon states');

// Link creation keeps the selected parent and opens its URL field without adding a note node.
m=fixture(); m.selectedId='a'; m.labels={link_node:'New link'}; let openedField=''; m.openNodeField=field=>{openedField=field}; m.addLinkNode();
assert.equal(m.parentOf(m.selectedId),'a'); assert.equal(m.nodes.get(m.selectedId).type,'reference'); assert.equal(openedField,'link');
assert.equal(m.nodes.get(m.selectedId).presentation.icon,'lucide:link-2');
console.log('PASS: link node is a child reference with URL editing');

// Copy/paste clones the complete branch, remaps internal relations and leaves its source intact.
let sequence=0; context.crypto.randomUUID=()=>String(++sequence);
m=fixture(); m.root={querySelector(){return null}}; m.labels={}; m.selectedId='root';
m.nodes.get('a').description='Attached note'; m.nodes.get('a').presentation.icon='file:personal-image';
m.graph.relationships.push({id:'url',type:'links_to',from:'a',to:'',externalTarget:'https://example.org',properties:{target:'_blank'},order:4});
m.copyBranch(); m.nodes.get('a').description='Source edited after copying'; m.selectedId='b'; m.pasteBranch();
let pasted=m.selectedId, copiedChildren=m.children.get(pasted);
assert.equal(copiedChildren.length,4); assert.equal(m.parentOf(pasted),'b');
assert.equal(m.nodes.get(copiedChildren[0]).description,'Attached note');
assert.equal(m.nodes.get(copiedChildren[0]).presentation.icon,'file:personal-image');
assert(m.graph.relationships.some(r=>r.from===copiedChildren[0]&&r.externalTarget==='https://example.org'));
assert.equal(new Set(m.graph.nodes.map(n=>n.id)).size,10);
m.pasteBranch(); assert.equal(new Set(m.graph.nodes.map(n=>n.id)).size,15);
assert.equal(m.nodes.get('a').description,'Source edited after copying');
console.log('PASS: immutable branch copies, unique repeated pastes, notes/icons/links and source preservation');

m=fixture(); m.selectedId='a'; m.addChild('a'); let descendant=m.selectedId;
m.moveBranchSide('left'); assert.equal(m.nodes.get('a').presentation.side,'left'); assert.equal(m.parentOf(descendant),'a');
m.moveBranchSide('right'); assert.equal(m.nodes.get('a').presentation.side,'right');
assert.equal(m.selectedId,descendant);
console.log('PASS: moving a selected descendant changes its whole chapter side without reparenting');

// Tall labels and saved manual vertical offsets reserve complete subtree envelopes.
m=fixture();m.dimensions=new Map([['a',{width:220,height:580}],['b',{width:220,height:260}],['c',{width:220,height:400}]]);
m.nodes.get('a').presentation.offsetY=150;m.layout();
let first=m.positions.get('a'),second=m.positions.get('c');
assert(second.y-first.y >= (580+400)/2+32);
const beforeOrder=JSON.stringify(m.graph.relationships);m.selectedId='a';let beforeDistance=Math.abs(first.x-m.positions.get('root').x);
m.spaceBranch(80);assert.equal(Math.abs(m.positions.get('a').x-m.positions.get('root').x),beforeDistance+80);
assert.equal(JSON.stringify(m.graph.relationships),beforeOrder);m.tidyBranch();assert.equal(m.nodes.get('a').presentation.offsetY,undefined);assert.equal(m.nodes.get('a').presentation.branchGap,80);
for(const [id,p] of m.positions){let size=m.nodeSize(id);assert(p.x-size.width/2>=0&&p.y-size.height/2>=0);assert(p.x+size.width/2<=m.worldWidth&&p.y+size.height/2<=m.worldHeight);}
console.log('PASS: tall-node collision spacing, manual offsets, expanding bounds, stretch and tidy preserve order');

// Fit centres measured bounds, remains stable, and never alters saved map content.
m=fixture();m.root={matches:()=>true,getBoundingClientRect:()=>({top:150}),style:{}};
context.window.innerHeight=800;m.refreshGeometry=()=>{};m.drawLine=()=>{};
m.dimensions=new Map([['a',{width:220,height:580}]]);m.layout();
const savedGraph=JSON.stringify(m.graph);
for(const viewport of [[900,600],[1300,400],[600,800]]) {
 m.viewport.clientWidth=viewport[0];m.viewport.clientHeight=viewport[1];
 for(let repeat=0;repeat<3;repeat++) {
  m.fit();const boxes=Array.from(m.positions,([id,p])=>{let s=m.nodeSize(id);return {l:(p.x-s.width/2)*m.zoom,r:(p.x+s.width/2)*m.zoom,t:(p.y-s.height/2)*m.zoom,b:(p.y+s.height/2)*m.zoom};});
  const l=Math.min(...boxes.map(b=>b.l)),r=Math.max(...boxes.map(b=>b.r)),t=Math.min(...boxes.map(b=>b.t)),b=Math.max(...boxes.map(b=>b.b));
  assert(Math.abs((l+r)/2-viewport[0]/2)<0.001);assert(Math.abs((t+b)/2-viewport[1]/2)<0.001);
  assert(l>=0&&t>=0&&r<=viewport[0]&&b<=viewport[1]);
 }
}
assert.equal(JSON.stringify(m.graph),savedGraph);assert.equal(m.root.style.height,'634px');
context.document.fullscreenElement=m.root;m.sizeViewport();assert.equal(m.root.style.height,'650px');
console.log('PASS: complete bounds centred across viewport sizes, repeated fits stable, graph unchanged, available height respected');

m=fixture();m.editable=true;m.nodes.get('a').presentation.icon='lucide:leaf';
m.setSemanticRole('a','quiz');assert.equal(m.nodes.get('a').type,'quiz');assert.equal(m.nodes.get('a').presentation.icon,'lucide:leaf');
m.setSemanticRole('a','unsupported');assert.equal(m.nodes.get('a').type,'quiz');
m.setSemanticRole('a','standard');assert.equal(m.nodes.get('a').type,'standard');
m.editable=false;m.setSemanticRole('a','course');assert.equal(m.nodes.get('a').type,'standard');
console.log('PASS: explicit semantic roles, independent decorative icons, removal, invalid-role and read-only guards');

m=fixture();m.editable=true;m.selectedId='a';
const draftForm={elements:{title:{value:'Forest layers'},description:{value:'Pending note'},link:{value:'https://example.invalid/'}}};
m.root={querySelector(){return draftForm}};
m.select=n=>{m.selectedId=n.id;draftForm.elements.title.value=n.title;draftForm.elements.description.value=n.description||'';draftForm.elements.link.value='';};
m.setSemanticRole('a','page');assert.equal(draftForm.elements.title.value,'Forest layers');assert.equal(draftForm.elements.description.value,'Pending note');assert.equal(draftForm.elements.link.value,'https://example.invalid/');assert.equal(m.nodes.get('a').type,'page');
console.log('PASS: semantic role changes preserve unapplied title, note and link edits');

// Semantic containment and bulk tagging must preserve manual work and notes.
{
 const map=fixture();map.editable=true;map.selectedId='b';map.root={querySelector(){return null}};
 let saves=0;map.dirty=()=>saves++;
 map.nodes.get('root').type='course';map.nodes.get('a').type='chapter';
 map.graph.relationships.find(r=>r.to==='b').from='a';map.graph.relationships.find(r=>r.to==='c').from='a';map.graph.relationships.find(r=>r.to==='d').from='b';map.reindex();
 map.nodes.get('b').description='Unchanged note';map.nodes.get('c').type='quiz';
 map.setSemanticRole('b','course');assert.notEqual(map.nodes.get('b').type,'course');assert.equal(saves,0);
 map.assignChapterPages();assert.equal(map.nodes.get('b').type,'page');assert.equal(map.nodes.get('c').type,'quiz');assert.notEqual(map.nodes.get('d').type,'page');assert.equal(map.nodes.get('b').description,'Unchanged note');assert.equal(saves,1);
 map.assignChapterPages();assert.equal(saves,1);map.setSemanticRole('b','quiz');assert.equal(map.nodes.get('b').type,'quiz');
 map.nodes.get('root').type='standard';map.nodes.get('b').type='course';map.setSemanticRole('root','course');assert.equal(map.nodes.get('root').type,'standard');
 map.nodes.get('c').type='course';map.reparent('a','c');assert.equal(map.parentOf('a'),'root');
 map.editable=false;map.nodes.get('b').type='standard';map.assignChapterPages();assert.equal(map.nodes.get('b').type,'standard');
 console.log('PASS: nested courses blocked in both directions and on branch moves; bulk tags only unassigned chapter children, preserves notes/manual roles, saves once and is idempotent');
}

// The browser owns selected text and dialog/form interaction, including copy/paste.
{
 const map=fixture();map.editable=true;let handlers={},copied=0,pasted=0,deleted=0;
 context.document.addEventListener=(name,fn)=>handlers[name]=fn;
 map.root={contains(){return true},querySelector(){return null},querySelectorAll(){return []}};
 map.copyBranch=()=>copied++;map.pasteBranch=()=>pasted++;map.deleteSelected=()=>deleted++;map.branchClipboard={};map.bind();
 let selection='';context.window.getSelection=()=>selection;
 function target(native=false){return {closest(){return native?{}:null},isContentEditable:false}}
 function event(t){return {target:t,clipboardData:{setData(){},getData(){return 'Chisimba Knowledge Map branch'}},preventDefault(){this.prevented=true},key:'Delete'}}
 const dialog=event(target(true));handlers.copy(dialog);handlers.paste(dialog);handlers.keydown(dialog);assert(!dialog.prevented);assert.equal(copied+pasted+deleted,0);
 selection='This semantic role is not allowed beneath its parent.';const selected=event(target());handlers.copy(selected);handlers.keydown(selected);assert(!selected.prevented);assert.equal(copied+deleted,0);
 selection='';const branch=event(target());handlers.copy(branch);handlers.paste(branch);assert(branch.prevented);assert.equal(copied,1);assert.equal(pasted,1);
 console.log('PASS: copying selected preview text stays native; dialogs ignore graph shortcuts; branch copy/paste still works');
}

// PHP encodes empty presentation maps as []; named array properties disappear in JSON.
{
 const map=fixture();map.nodes.get('a').presentation=[];map.reindex();map.selectedId='a';map.nodes.get('a').type='quiz';map.editable=true;
 const handlers={}, elements={};
 for(const [key,value] of Object.entries({quizBankCount:'20',quizDrawCount:'8',quizSelection:'fixed'}))elements[key]={value,checkValidity(){return true},reportValidity(){return true},addEventListener(name,handler){handlers[key]=handler}};
 map.root={querySelector(selector){return selector==='[data-knowmap-node-form]'?{elements}:null},querySelectorAll(){return []}};
 map.bindSemanticRoles();handlers.quizSelection();
 const persisted=JSON.parse(JSON.stringify(map.graph)).nodes.find(n=>n.id==='a');
 assert.deepEqual(persisted.presentation.quizSettings,{bankCount:20,drawCount:8,selection:'fixed'});
 assert(!Array.isArray(persisted.presentation));
 elements.quizSelection.value='per_attempt';handlers.quizSelection();assert.equal(JSON.parse(JSON.stringify(map.graph)).nodes.find(n=>n.id==='a').presentation.quizSettings.selection,'per_attempt');
 console.log('PASS: empty PHP presentation arrays retain both quiz modes and requested counts across browser JSON saves');
}

// Export is a saved-revision download, never navigation away with a pending draft.
{
 const map=fixture();let click;
 const link={href:'https://example.test/index.php?module=knowledgemap&action=exportmarkdown&revision=1',addEventListener(name,handler){click=handler}};
 const status={hidden:true};map.root={querySelector(selector){return selector==='[data-knowmap-export]'?link:status}};
 context.URL=URL;context.window.location={href:'https://example.test/index.php'};
 map.graph.map={revision:4};map.bindMarkdownExport();map.changeVersion=1;map.savedVersion=0;
 let prevented=false;click({preventDefault(){prevented=true}});assert(prevented);assert(!status.hidden);
 map.savedVersion=1;map.saving=true;prevented=false;click({preventDefault(){prevented=true}});assert(prevented);
 map.saving=false;prevented=false;click({preventDefault(){prevented=true}});assert(!prevented);assert(status.hidden);assert.equal(new URL(link.href).searchParams.get('revision'),'4');
 console.log('PASS: Markdown export blocks unsaved/pending edits and downloads the latest saved revision');
}
