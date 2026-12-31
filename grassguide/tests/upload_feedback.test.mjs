import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
const source = readFileSync(new URL('../resources/admin.js', import.meta.url), 'utf8');
function fixture(scope = "") {
    const handlers = {}, windowHandlers = {}, statuses = [0,1].map(()=>({setAttribute(){},focus(){},scrollIntoView(){}}));
    const button = {disabled:false,innerHTML:'Upload and save photos'};
    const field = {disabled:false,value:'Two selected photos'};
    const disabled = {disabled:true};
    const elements = [button,field,disabled]; elements.captions=field; elements.csrf_token = {value:'original'};
    const progress = {hidden:true}, attrs = {};
    let complete, destination, reset = false, submittedBeforeDisabled = false;
    const form = {
        action:'https://example.test/?module=grassguide&action=uploadphotos', dataset:{}, elements,
        addEventListener:(type,fn)=>{handlers[type]=event=>fn(event??{target:{closest:()=>null}});},
        querySelectorAll:selector=>selector==='[data-save-status]'?statuses:selector==='button[type="submit"]'?[button]:[],
        querySelector:key=>key==="[data-photo-files]"?{files:[{size:5,name:"example.jpg",arrayBuffer:async()=>new ArrayBuffer(5)}]}:key==="[data-save-status]"?statuses[0]:key==="[data-photo-selection-status]"?{}:progress,
        setAttribute:(name,value)=>{attrs[name]=value;}, removeAttribute:name=>{delete attrs[name];},
        reset:()=>{reset=true;}
    };
    class FormData {
        constructor(){submittedBeforeDisabled=!field.disabled;}
        *[Symbol.iterator](){yield ['captions',field.value];}
        set(){} delete(){} append(){} get(key){return key==='photo_scope'?scope:'species';} has(){return false;}
    }
    const reply=new Promise(resolve=>{complete=resolve;});
    runInNewContext(source, {
        URL,FormData,Blob,
        document:{
            addEventListener(){},
            getElementById:()=>({dataset:{uploadBusy:'Uploading and saving',unsaved:'Unsaved',failed:'Failed',uploadInvalid:'Check fields'}}),
            querySelectorAll:selector=>selector==='[data-grass-form]'?[form]:selector.includes('csrf_token')?[elements.csrf_token]:[]
        },
        window:{addEventListener:(type,fn)=>{windowHandlers[type]=fn;},location:{assign:url=>{destination=url;}}},
        fetch:()=>reply
    });
    const dirty=()=>{let blocked=false;windowHandlers.beforeunload({preventDefault(){blocked=true;}});return blocked;};
    return {handlers,form,field,button,disabled,progress,statuses,attrs,dirty,
        submit:()=>handlers.submit({preventDefault(){}}),
        respond:ok=>queueMicrotask(()=>complete({ok,json:async()=>({ok,message:ok?'Saved':'Caption mismatch',csrf:'renewed',record:{id:'species'}})})),
        state:()=>({reset,destination,submittedBeforeDisabled})};
}
test('pending upload shows busy feedback, protects work, then clears it only on success',async()=>{
    const f=fixture();f.field.value='Edited caption';f.handlers.change();assert.equal(f.dirty(),true);
    const request=f.submit();
    assert.equal(f.state().submittedBeforeDisabled,true);
    assert.equal(f.field.disabled,true);assert.equal(f.button.disabled,true);
    assert.equal(f.progress.hidden,false);assert.equal(f.attrs['aria-busy'],'true');
    assert.equal(f.button.textContent,'Uploading and saving');
    assert.deepEqual(f.statuses.map(s=>s.textContent),['Uploading and saving','Uploading and saving']);
    f.handlers.change();assert.equal(f.statuses[0].textContent,'Uploading and saving');
    assert.equal(f.dirty(),true);
    f.respond(true);await request;
    assert.equal(f.dirty(),false);assert.equal(f.state().reset,true);
    assert.equal(new URL(f.state().destination).searchParams.get('action'),'edit');
    assert.equal(f.button.disabled,true); // Cannot resubmit while navigation is pending.
});
test('rejected upload restores controls and preserves unsaved work with visible errors',async()=>{
    const f=fixture();f.field.value='Edited caption';f.handlers.input();const request=f.submit();f.respond(false);await request;
    assert.equal(f.field.disabled,false);assert.equal(f.disabled.disabled,true);
    assert.equal(f.button.disabled,false);assert.equal(f.progress.hidden,true);
    assert.equal(f.form.elements.csrf_token.value,'renewed');
    assert.equal(f.state().reset,false);assert.equal(f.state().destination,undefined);
    assert.equal(f.dirty(),true);assert.deepEqual(f.statuses.map(s=>s.textContent),['Caption mismatch','Caption mismatch']);
    f.handlers.invalid();assert.equal(f.statuses[1].textContent,'Check fields');
});

test('undoing upload edits clears the warning without losing remaining changes',()=>{
    const f=fixture(), original=f.field.value;
    f.field.value='Edited caption';f.handlers.change();assert.equal(f.dirty(),true);
    f.field.value=original;f.handlers.change();assert.equal(f.dirty(),false);
});

test('photo workspace uploads return to the chosen gallery, without an editor fragment',async()=>{
    for(const scope of ['mine','all']){
        const f=fixture(scope),request=f.submit();
        f.respond(true);await request;
        const url=new URL(f.state().destination);
        assert.equal(url.searchParams.get('action'),'photoreport');
        assert.equal(url.searchParams.get('species_id'),'species');
        assert.equal(url.searchParams.get('photo_scope'),scope);
        assert.equal(url.hash,'');
    }
});

test('Photo coverage counts visible species once, including empty searches',()=>{
    const search={value:''}, filter={value:'photo_list'};
    const filters={querySelector:key=>key==='input'?search:filter};
    const rows=['2','0','0'].map((active,i)=>({dataset:{active,photoRow:'Grass '+i,nc:'0'}}));
    const count={dataset:{photoResults:'%d species',coverage:'%d species (%s%%) with local photos'}};
    runInNewContext(source,{document:{
        addEventListener(){},getElementById:()=>({dataset:{}}),querySelector:()=>count,
        querySelectorAll:key=>key==='[data-photo-filters]'?[filters]:key==='[data-photo-row]'?rows:[]
    },window:{addEventListener(){}}});
    assert.equal(count.textContent,'3 species; 1 species (33.3%) with local photos');
    filter.value='photo_existing';filter.onchange();
    assert.equal(count.textContent,'1 species; 1 species (100%) with local photos');
    search.value='other';search.oninput();
    assert.equal(count.textContent,'0 species; 0 species (0%) with local photos');
});
