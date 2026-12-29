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
            let shown = 0;
            for (const row of rows) {
                const {photoRow, active, nc} = row.dataset;
                row.hidden = !photoRow.toLowerCase().includes(query)
                    || (filter.value === 'photo_missing' && Number(active) > 0)
                    || (filter.value === 'photo_existing' && Number(active) === 0)
                    || (filter.value === 'photo_nc' && Number(nc) === 0);
                if (!row.hidden) shown++;
            }
            count.textContent = count.dataset.photoResults.replace('%d', shown);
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
            const sync = () => {
                const editor = window.ChisimbaEditor?.get(article.id);
                if (editor?.initialized) article.value = editor.getContent();
            };
            article.addEventListener('input', sync);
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

function showCluePhotos(gallery) {
    if (!gallery?.open) return;
    const selected = new Set(Array.from(gallery.closest('form').querySelectorAll('.grass-clue-picker input:checked'), box => box.value));
    for (const group of gallery.querySelectorAll('[data-clue-group]')) {
        group.hidden = !selected.has(group.dataset.clueGroup);
        if (!group.hidden) for (const img of group.querySelectorAll('[data-thumb]')) {
            img.src = img.dataset.thumb;
            img.removeAttribute('data-thumb');
        }
    }
}
document.addEventListener('toggle', e => {
    if (e.target.matches('[data-clue-gallery]')) showCluePhotos(e.target);
}, true);
document.addEventListener('change', e => {
    if (e.target.closest('.grass-clue-picker')) showCluePhotos(document.querySelector('[data-clue-gallery]'));
});
document.addEventListener('click', e => {
    const button = e.target.closest('[data-clue-photo]');
    if (!button) return;
    const gallery = button.closest('[data-clue-gallery]');
    const body = button.form.elements.clue_html;
    const slot = 1 + Math.max(0,...Array.from(gallery.querySelectorAll('input[type=hidden]'), i => Number(i.name.match(/\d+/)[0])));
    const ref = document.createElement('input');
    ref.type = 'hidden';
    ref.name = 'photo_refs[' + slot + ']';
    ref.value = button.dataset.cluePhoto;
    gallery.append(ref);
    const marker = '<p>[Photo ' + slot + ']</p>';
    const editor = window.ChisimbaEditor?.get(body.id);
    if (editor?.initialized) {
        editor.focus();
        editor.insertContent(marker);
        body.dispatchEvent(new Event('input',{bubbles:true}));
        return;
    }
    const at = body.selectionEnd;
    body.setRangeText(marker,at,at,'end');
    body.dispatchEvent(new Event('input',{bubbles:true}));
    body.focus();
});
