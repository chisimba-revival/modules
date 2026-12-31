/* Progressive enhancement: keep entered work on errors; never retry automatically. */
(() => {
    'use strict';
    const labels = document.getElementById('grassguide-labels');
    if (!labels) return;
    document.querySelectorAll('[data-photo-filters]').forEach(filters => {
        const search = filters.querySelector('input'), filter = filters.querySelector('select');
        const rows = document.querySelectorAll('[data-photo-row]');
        const count = document.querySelector('[data-photo-results]');
        const update = () => {
            const query = search.value.trim().toLowerCase();
            let shown = 0, covered = 0;
            for (const row of rows) {
                const {photoRow, active, nc} = row.dataset;
                row.hidden = !photoRow.toLowerCase().includes(query)
                    || (filter.value === 'photo_missing' && Number(active) > 0)
                    || (filter.value === 'photo_existing' && Number(active) === 0)
                    || (filter.value === 'photo_nc' && Number(nc) === 0);
                if (!row.hidden) {
                    shown++;
                    if (Number(active) > 0) covered++;
                }
            }
            count.textContent = count.dataset.photoResults.replace('%d', shown);
            if (count.dataset.coverage) {
                const percent = shown ? Math.round(1000 * covered / shown) / 10 : 0;
                count.textContent += '; ' + count.dataset.coverage.replace('%d', covered).replace('%s', percent).replace('%%', '%');
            }
        };
        search.oninput = filter.onchange = update;
        filters.hidden = false;
        update();
    });
    // Escaped text and generated <i> elements only; editorial text is never HTML.
    const escapeBotanical = text => text.replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    const italic = text => '<i>'+escapeBotanical(text).replace(/\b(subsp\.|ssp\.|var\.|f\.) /gu,'</i>$1 <i>')+'</i>';
    document.querySelectorAll('[data-botanical-editor]').forEach(editor => {
        const button=editor.querySelector('[data-italic-target]'),field=document.getElementById(button.dataset.italicTarget),preview=editor.querySelector('[data-botanical-preview]');
        const names=JSON.parse(editor.dataset.botanicalNames).sort((a,b)=>b.length-a.length);
        const pattern=new RegExp('(?<![\\p{L}-])('+names.map(n=>n.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('|')+')(?![\\p{L}-])','gu');
        const refresh=()=>{preview.innerHTML=field.value.split(/\*([^*\r\n]+)\*/gu).map((part,i)=>i%2?italic(part):part.split(pattern).map((text,j)=>j%2?italic(text):escapeBotanical(text)).join('')).join('').replace(/\n/g,'<br>');};
        button.hidden=false;field.addEventListener('input',refresh);
        button.addEventListener('click',()=>{
            const start=field.selectionStart,end=field.selectionEnd;
            field.focus();if(start===end)return;
            const text=field.value.slice(start,end),already=text.startsWith('*')&&text.endsWith('*');
            const replacement=already?text.slice(1,-1):'*'+text+'*';
            if(field.value.length+replacement.length-text.length>field.maxLength)return;
            field.setRangeText(replacement,start,end,'select');field.dispatchEvent(new Event('input',{bubbles:true}));
        });
    });
    document.querySelectorAll('[data-copyright-permission]').forEach(section=>{
        const select=section.closest('form').elements.licence;
        const update=()=>{const state=section.closest('form').elements.state;const enabled=select.value==='copyright'&&(!state||state.value==='active');section.hidden=!enabled;section.querySelector('[name="copyright_confirm"]').required=enabled;section.querySelector('[name="copyright_evidence"]').required=enabled;};
        select.addEventListener('change',update);section.closest('form').elements.state?.addEventListener('change',update);update();
    });
    document.querySelectorAll('[data-representative-image]').forEach(select=>{
        const image=select.parentElement.querySelector('[data-representative-preview]');
        const update=()=>{const url=select.selectedOptions[0]?.dataset.imageUrl;image.hidden=!url;if(url)image.src=url;else image.removeAttribute('src');};
        select.addEventListener('change',update);update();
    });
    const uploadProblem = (form, checkCaptions = false) => {
        const files = [...form.querySelector('[data-photo-files]').files];
        if (files.length > 10) return labels.dataset.photoTooMany.replace('%s', files.length);
        const oversized = files.find(file => file.size > 10485760);
        if (oversized) return labels.dataset.photoTooLarge.replace('%s', oversized.name);
        if (files.reduce((total, file) => total + file.size, 0) > 41943040) return labels.dataset.photoBatchLarge;
        if (checkCaptions) {
            const captions = form.elements.captions.value.trim().split(/\r\n|\r|\n/);
            const count = captions.filter(caption => caption.trim()).length;
            if (captions.length !== files.length || count !== files.length)
                return labels.dataset.photoCaptionMismatch.replace('%s', files.length).replace('%s', count);
        }
        return '';
    };
    const dirty = new Set();
    // Serialise card saves so each request uses the latest session CSRF token.
    let viewQueue = Promise.resolve();
    document.querySelectorAll('[data-media-view]').forEach(control => {
        control.hidden = false;
        const select = control.querySelector('select'), status = control.querySelector('[data-view-status]'), retry = control.querySelector('[data-view-retry]');
        const save = () => {
            if (select.disabled) return;
            dirty.add(control); select.disabled = true; retry.hidden = true;
            control.setAttribute('aria-busy', 'true'); status.textContent = labels.dataset.saving;
            viewQueue = viewQueue.then(async () => {
                const body = new FormData();
                for (const [key,value] of Object.entries({id:control.dataset.id,species_id:control.dataset.species,revision:control.dataset.revision,role:select.value,ajax:'1',csrf_token:document.querySelector('[name="csrf_token"]').value})) body.set(key,value);
                try {
                    const response = await fetch(control.dataset.url, {method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json'}});
                    const data = await response.json();
                    if (typeof data.csrf === 'string') document.querySelectorAll('[name="csrf_token"]').forEach(input => { input.value = data.csrf; });
                    if (typeof data.ok !== 'boolean' || typeof data.message !== 'string') throw new Error('Unexpected response');
                    status.textContent = data.message;
                    if (!response.ok || !data.ok) { retry.hidden = false; return; }
                    if (!data.record || data.record.id !== control.dataset.id || !Number.isInteger(Number(data.record.revision))) throw new Error('Unexpected record');
                    control.dataset.revision = String(data.record.revision);
                    const card = control.closest('article'), checkbox = card.querySelector('input[name="selected[]"]');
                    if (checkbox) checkbox.value = control.dataset.id + ':' + data.record.revision;
                    card.querySelector('[data-view-heading]').textContent = select.selectedOptions[0].textContent;
                    dirty.delete(control); status.textContent = labels.dataset.viewSaved;
                } catch (_) { status.textContent = labels.dataset.failed; retry.hidden = false; }
                finally { select.disabled = false; control.removeAttribute('aria-busy'); }
            });
        };
        select.addEventListener('change', save); retry.addEventListener('click', save);
    });
    document.querySelectorAll('[data-media-all], [data-media-none]').forEach(button => {
        button.hidden = false;
        button.addEventListener('click', () => {
            button.form.querySelectorAll('input[name="selected[]"]').forEach(input => {
                input.checked = button.hasAttribute('data-media-all');
                input.dispatchEvent(new Event('change', {bubbles: true}));
            });
        });
    });
    document.querySelectorAll('[data-photo-files]').forEach(input => {
        const previews = input.form.querySelector('[data-photo-previews]');
        let urls = [];
        const clear = input.form.querySelector('[data-clear-photos]');
        clear.hidden = false; clear.disabled = !input.files.length;
        clear.addEventListener('click', () => {
            input.value = '';
            input.dispatchEvent(new Event('change', {bubbles:true}));
            input.focus();
        });
        input.addEventListener('change', () => {
            urls.forEach(url => URL.revokeObjectURL(url)); urls = [];
            previews.replaceChildren();
            clear.disabled = !input.files.length;
            const selectionStatus = input.form.querySelector('[data-photo-selection-status]');
            selectionStatus.hidden = false;
            selectionStatus.textContent = input.files.length ? labels.dataset.photoSelected.replace('%s', input.files.length) : '';
            input.setCustomValidity(uploadProblem(input.form));
            [...input.files].forEach((file, index) => {
                const item = document.createElement('article');
                item.className = 'chisimba-form-card chisimba-form-card--wide';
                const label = document.createElement('p');
                label.textContent = `${index + 1}. ${file.name}`;
                item.append(label);
                if (['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    const image = document.createElement('img');
                    const url = URL.createObjectURL(file); urls.push(url);
                    image.src = url; image.alt = file.name; image.width = 240;
                    item.append(image);
                }
                previews.append(item);
            });
        });
    });
    document.querySelectorAll('[data-standard-request]').forEach(button => {
        button.hidden = false;
        button.addEventListener('click', () => {
            const field = button.form.elements.request_body;
            field.value = button.dataset.standardRequest;
            field.dispatchEvent(new Event('input', {bubbles: true}));
            field.focus();
        });
    });
    document.querySelectorAll('[data-grass-dialog]').forEach(button => {
        const dialog = document.getElementById(button.dataset.grassDialog);
        if (!dialog || typeof dialog.showModal !== 'function') return;
        button.hidden = false;
        const fallback = document.getElementById(dialog.id + '-inline');
        if (fallback) fallback.hidden = true;
        button.addEventListener('click', () => dialog.showModal());
        dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
    });
    document.querySelectorAll('[data-grass-form]').forEach(form => {
        const formAction = new URL(form.action).searchParams.get('action');
        const article = form.elements.clue_html;
        if (article) {
            const gallery = setupClueImages(article);
            const sync = () => {
                const editor = window.ChisimbaEditor?.get(article.id);
                if (editor?.initialized) article.value = gallery.content(editor);
            };
            article.addEventListener('input', sync);
            form.addEventListener('formdata', event => gallery.append(event.formData));
            form.addEventListener('submit', sync, true);
        }
        const isUpload = formAction === 'uploadphotos';
        const selectionOnly = formAction === 'removemediabatch';
        // Compare actual values: reverted edits are clean; CSRF renewal is not an edit.
        const formState = () => JSON.stringify([...new FormData(form)].filter(([key]) => key !== 'csrf_token').map(([key,value]) =>
            [key, typeof value === 'string' ? value : value.name ? [value.name,value.size,value.lastModified] : null]));
        const originalState = formState();
        const setStatus = (message, failed = false) => {
            form.querySelectorAll('[data-save-status]').forEach(status => {
                status.textContent = message;
                status.setAttribute('role', failed ? 'alert' : 'status');
            });
            if (failed) {
                const status = form.querySelector('[data-save-status]');
                status.tabIndex = -1;
                status.focus();
                status.scrollIntoView({block: 'center'});
            }
        };
        if (isUpload) form.addEventListener('invalid', () => setStatus(uploadProblem(form) || labels.dataset.uploadInvalid, true), true);
        const changed = event => {
            if (event.target.closest('[data-media-view]') || selectionOnly) return;
            if (form.dataset.busy === '1') return;
            if (formState() === originalState) dirty.delete(form);
            else dirty.add(form);
            const problem = isUpload ? uploadProblem(form) : '';
            setStatus(problem || (dirty.has(form) ? labels.dataset.unsaved : ''), Boolean(problem));
            if (new URL(form.action).searchParams.get('action') === 'savecontact') {
                document.querySelectorAll('[data-grass-form]').forEach(other => {
                    if (new URL(other.action).searchParams.get('action') !== 'queuepermission') return;
                    other.dataset.draftDirty = '1';
                    other.querySelector('button[type="submit"]').disabled = true;
                    other.querySelector('[data-save-status]').textContent = labels.dataset.saveContactFirst;
                });
            }
            document.querySelectorAll('[data-grass-notice]').forEach(notice => { notice.hidden = true; });
        };
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.busy === '1' || form.dataset.draftDirty === '1') return;
            if (isUpload) {
                const problem = uploadProblem(form, true);
                if (problem) { setStatus(problem, true); return; }
                form.querySelector('[data-photo-selection-status]').hidden = true;
            }
            form.dataset.busy = '1';
            const buttons = [...form.querySelectorAll('button[type="submit"]')];
            const body = new FormData(form);
            body.set('ajax', '1');
            const controls = isUpload ? [...form.elements].filter(control => !control.disabled) : buttons;
            const progress = form.querySelector('[data-upload-progress]');
            const buttonLabels = buttons.map(button => button.innerHTML);
            let saved = false;
            controls.forEach(control => { control.disabled = true; });
            form.setAttribute('aria-busy', 'true');
            if (progress) progress.hidden = false;
            if (isUpload) buttons.forEach(button => { button.textContent = labels.dataset.uploadBusy; });
            setStatus(isUpload ? labels.dataset.uploadBusy : labels.dataset.saving);
            try {
                if (isUpload) {
                    // Read before sending: deleted/moved files otherwise look like network errors.
                    // Submit the checked bytes so later disk changes cannot invalidate this batch.
                    body.delete('photos[]');
                    for (const file of form.querySelector('[data-photo-files]').files) {
                        let bytes;
                        try { bytes = await file.arrayBuffer(); }
                        catch (_) { setStatus(labels.dataset.photoUnreadable.replace('%s', file.name), true); return; }
                        body.append('photos[]', new Blob([bytes], {type: file.type}), file.name);
                    }
                }
                const response = await fetch(form.action, {method: 'POST', body, credentials: 'same-origin', headers: {'Accept': 'application/json'}});
                const data = await response.json();
                if (typeof data.csrf === 'string') document.querySelectorAll('[name="csrf_token"]').forEach(input => { input.value = data.csrf; });
                if (typeof data.message !== 'string' || typeof data.ok !== 'boolean') throw new Error('Unexpected response');
                setStatus(data.message, !data.ok || !response.ok);
                if (data.ok && response.ok) {
                    saved = true;
                    dirty.delete(form);
                    if (isUpload) form.reset();
                    // Reload only after a confirmed save, including new record links/preview.
                    const destination = new URL(form.action);
                    const action = destination.searchParams.get('action');
                    if (action === 'saveclue') {
                        destination.searchParams.set('action','clues');
                    } else if (action === 'savemessage') {
                        destination.searchParams.set('action', 'messages');
                    } else if (['savecontact', 'queuepermission'].includes(action)) {
                        destination.searchParams.set('action', 'contributors');
                        destination.searchParams.set('contributor', body.get('id'));
                    } else if (['uploadphotos', 'resumenc'].includes(action)) {
                        destination.searchParams.set('action', action === 'uploadphotos' ? 'edit' : 'photos');
                        if (action === 'uploadphotos') {
                            destination.searchParams.set('id', body.get('id'));
                            destination.hash = 'grassguide-media';
                        }
                    } else if (['saverights', 'savepolicy'].includes(action)) {
                        destination.searchParams.set('action', action === 'saverights' ? 'rightstask' : 'rights');
                        if (body.has('target')) destination.searchParams.set('target', body.get('target'));
                    } else destination.searchParams.set('action', ['import', 'enrich'].includes(action) ? 'setup' : action === 'savemedia' ? 'media' : 'edit');
                    if (data.record && !['savecontact', 'queuepermission'].includes(action)) destination.searchParams.set('id', data.record.id);
                    if (['uploadphotos','savemedia','resumenc'].includes(action) && ['mine','all'].includes(body.get('photo_scope'))) {
                        destination.searchParams.set('action', 'photoreport');
                        destination.searchParams.set('species_id', body.get(action === 'savemedia' ? 'species_id' : 'id'));
                        destination.searchParams.set('photo_scope', body.get('photo_scope'));
                        destination.searchParams.delete('id');
                        destination.hash = '';
                    }
                    destination.searchParams.set(action === 'queuepermission' ? 'queued' : 'saved', '1');
                    window.location.assign(destination.href);
                }
            } catch (_) {
                setStatus(labels.dataset.failed, true);
            } finally {
                if (!saved) {
                    controls.forEach(control => { control.disabled = false; });
                    buttons.forEach((button, index) => { button.innerHTML = buttonLabels[index]; });
                    form.dataset.busy = '0';
                    form.removeAttribute('aria-busy');
                    if (progress) progress.hidden = true;
                }
            }
        });
    });
    window.addEventListener('beforeunload', event => {
        if (dirty.size) { event.preventDefault(); event.returnValue = ''; }
    });
})();

document.addEventListener('input', event => {
    if (!event.target.matches('[data-clue-search]')) return;
    const q = event.target.value.trim().toLowerCase();
    for (const row of event.target.nextElementSibling.children)
        row.hidden = !row.textContent.toLowerCase().includes(q) && !row.querySelector('input').checked;
});
document.addEventListener('change', event => {
    const group = event.target.closest('.grass-clue-picker');
    if (group) group.parentElement.querySelector('[data-clue-count]').textContent = group.querySelectorAll('input:checked').length;
});

function setupClueImages(field) {
    const form = field.form, dialog = form.querySelector('#clue-images');
    const [library, refs] = JSON.parse(document.querySelector('#clue-library').textContent);
    const chosen = [], uploads = new Map(), thumbs = new Map();
    const find = selector => dialog.querySelector(selector);
    const fileInput = find('input[type=file]'), grid = find('.clue-grid');
    const allBoxes = [...form.querySelectorAll('.grass-clue-picker input[type=checkbox]')];
    const boxes = () => allBoxes.filter(box=>box.checked);
    const author = find('[data-author]'), licence = find('[data-license]');
    const error = find('[role=alert]'), insert = find('[data-insert]');
    const marker = /^\[(Photo|Gallery) ([1-9]\d{0,4}(?:,[1-9]\d{0,4})*)\]$/;
    let next = Math.max(0,...Object.keys(refs)), mode, bookmark;
    const editor = () => window.ChisimbaEditor?.get(field.id);
    const image = url => {
        const img = document.createElement('img');
        img.referrerPolicy = 'no-referrer'; img.alt = ''; img.src = url;
        return img;
    };
    function decorate(node) {
        const match = marker.exec(node.textContent.trim());
        if (!match) return;
        node.dataset.clueMarker = match[0];
        node.contentEditable = 'false';
        node.style.cssText = 'padding:10px;background:#edf5ee;border-radius:10px';
        node.textContent = match[1] === 'Gallery' ? '↔ Scrollable images' : 'Image';
        node.append(document.createElement('br'));
        for (const slot of match[2].split(',')) {
            const url = thumbs.get(slot) || library[refs[slot]]?.[1];
            if (!url) { node.append(' Image unavailable '); continue; }
            const img = image(url);
            img.style.cssText = 'width:130px;height:96px;object-fit:contain;margin:5px';
            node.append(img);
        }
    }
    const ready = setInterval(() => {
        const ed = editor();
        if (!field.isConnected) return clearInterval(ready);
        if (!ed?.initialized) return;
        clearInterval(ready);
        ed.undoManager.ignore(()=>ed.getBody().querySelectorAll('p').forEach(decorate));
    },100);
    function tab(upload) {
        find('[data-files]').hidden = !upload;
        find('[data-library]').hidden = upload;
        find('[data-upload]').setAttribute('aria-pressed',String(upload));
        find('[data-browse]').setAttribute('aria-pressed',String(!upload));
    }
    function redraw() {
        const list = find('[data-selected]');
        list.replaceChildren();
        grid.querySelectorAll('button').forEach(btn => btn.setAttribute('aria-pressed',String(chosen.some(c=>c.ref===btn.dataset.ref))));
        chosen.forEach((item,i)=>{
            const row = document.createElement('div'), remove = document.createElement('button');
            row.append(String(i+1), image(item.url));
            if (item.file) {
                const caption = document.createElement('input'), target = document.createElement('select');
                caption.placeholder = 'Caption (optional)'; caption.maxLength=1000; caption.value=item.caption;
                caption.oninput=()=>{item.caption=caption.value;};
                target.setAttribute('aria-label','Also add to species');
                target.add(new Option('Clue only',''));
                for(const box of [...boxes(),...allBoxes.filter(box=>!box.checked)]) target.add(new Option('Also add to '+box.parentElement.textContent.trim(), box.value));
                target.value=item.species;target.onchange=()=>{item.species=target.value;};
                row.append(caption,target);
            }
            remove.type='button'; remove.textContent='Remove';
            remove.onclick=()=>{chosen.splice(i,1); if(item.file)URL.revokeObjectURL(item.url);redraw();};
            row.append(remove);list.append(row);
        });
        insert.disabled=chosen.length < (mode==='Gallery'?2:1);
        error.textContent=insert.disabled?(mode==='Gallery'?'Select two or more images in the order you want.':'Select an image.'):'';
    }
    find('[data-browse]').onclick=()=>tab(false);
    find('[data-upload]').onclick=()=>tab(true);
    find('[data-cancel]').onclick=()=>dialog.close();
    dialog.onclose=()=>{for(const item of chosen)if(item.file)URL.revokeObjectURL(item.url);chosen.length=0;fileInput.value='';};
    fileInput.onchange=()=>{
        for(const file of fileInput.files)chosen.push({file,url:URL.createObjectURL(file),caption:'',species:''});
        fileInput.value='';redraw();
    };
    for(const button of form.querySelectorAll('[data-mode]'))button.onclick=()=>{
        const ed=editor();
        if(!ed?.initialized)return;
        bookmark=ed.selection.getBookmark(2,true);
        mode=button.dataset.mode;
        find('h2').textContent=button.textContent;
        grid.replaceChildren();
        const selected=new Set(boxes().map(box=>box.value));
        for(const [ref,[species,url,label,credit,rights]] of Object.entries(library)){
            if(species&&!selected.has(species))continue;
            const tile=document.createElement('button');
            tile.type='button';tile.dataset.ref=ref;tile.title=label;
            tile.append(image(url),credit+' · '+rights);
            tile.onclick=()=>{
                const i=chosen.findIndex(item=>item.ref===ref);
                if(i<0)chosen.push({ref,url});else chosen.splice(i,1);
                redraw();
            };
            grid.append(tile);
        }
        find('[data-empty]').hidden=!!grid.childElementCount;
        tab(false);redraw();dialog.showModal();
    };
    insert.onclick=()=>{
        const ed=editor();
        const files=chosen.filter(c=>c.file);
        if(files.length&&!author.value.trim()){tab(true);error.textContent='Enter the photographer or creator.';return;}
        const pending=[...activeSlots()].map(slot=>uploads.get(slot)).filter(Boolean).concat(files);
        if(pending.length>10||pending.some(c=>c.file.size>10485760)||pending.reduce((n,c)=>n+c.file.size,0)>41943040){
            error.textContent='Save up to 10 images at a time, 10 MB each and 40 MB total.';return;
        }
        const slots=chosen.map(item=>{
            const slot=String(++next);
            if(item.file) {
                uploads.set(slot,{...item,creator:author.value.trim(),licence:licence.value});
                const box=allBoxes.find(box=>box.value===item.species);
                if(box&&!box.checked){box.checked=true;box.dispatchEvent(new Event('change',{bubbles:true}));}
            }
            else refs[slot]=item.ref;
            thumbs.set(slot,item.url);
            return slot;
        });
        chosen.length=0;dialog.close();
        ed.focus();ed.selection.moveToBookmark(bookmark);
        ed.undoManager.transact(()=>{
            const lines=mode==='Gallery'?['[Gallery '+slots.join(',')+']']:slots.map(slot=>'[Photo '+slot+']');
            ed.insertContent(lines.map(line=>'<p>'+line+'</p>').join('')+'<p><br></p>');
            ed.getBody().querySelectorAll('p:not([data-clue-marker])').forEach(decorate);
        });
        field.dispatchEvent(new Event('input',{bubbles:true}));
    };
    function activeSlots(){
        const slots=new Set();
        for(const m of field.value.matchAll(/\[(?:Photo|Gallery) ([\d,]+)\]/g))for(const slot of m[1].split(','))slots.add(slot);
        return slots;
    }
    return {
        content(ed){
            const copy=ed.getBody().cloneNode(true);
            for(const node of copy.querySelectorAll('[data-clue-marker]')){
                const p=document.createElement('p');p.textContent=node.dataset.clueMarker;node.replaceWith(p);
            }
            return ed.serializer.serialize(copy,{getInner:true});
        },
        append(data){
            const ed=editor();
            if(ed?.initialized){field.value=this.content(ed);data.set("clue_html",field.value);}
            for(const slot of activeSlots()){
                const item=uploads.get(slot);
                if(item){
                    data.append('clue_files['+slot+']',item.file);
                    for(const key of ['creator','licence','caption','species'])data.append('clue_upload['+slot+']['+key+']',item[key]);
                }else if(refs[slot])data.append('photo_refs['+slot+']',refs[slot]);
            }
        }
    };
}
