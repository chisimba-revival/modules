(function () {
    'use strict';
    function boot() { document.querySelectorAll('[data-knowmap-public-link-template]').forEach(function(template){var inspector=document.querySelector('.knowmap-inspector');if(inspector)inspector.appendChild(template.content.cloneNode(true));template.remove();}); document.querySelectorAll('[data-knowmap-public-link-form]').forEach(function(form){form.action=form.action.replace('action=savepubliclink','action=save');var response=form.querySelector('[name="response"]');if(response)response.remove();form.addEventListener('submit',savePublicLink);var copy=form.querySelector('[data-knowmap-copy-url]');if(copy)copy.addEventListener('click',function(){copyPublicLink(form);});}); document.querySelectorAll('[data-knowmap-document], [data-knowmap-readonly]').forEach(function (root) {
            var source = root.dataset.knowmapDocument;
            if (!source) return;
            var documentModel;
            try { documentModel = JSON.parse(source); } catch (error) { return; }
            var viewport = root.matches('[data-knowmap-readonly]') ? root.querySelector('.knowmap-embed__viewport') : root.querySelector('.knowmap-canvas');
            if (!viewport) return;
            if (!viewport.querySelector('.knowmap-lines')) viewport.innerHTML = '<svg class="knowmap-lines" aria-hidden="true"></svg><div class="knowmap-nodes"></div>';
            new ReadOnlyKnowledgeMap(root, viewport, documentModel);
        }); }

    async function savePublicLink(event) {
        event.preventDefault();
        var form = event.currentTarget;
        if (form.dataset.saving === 'true') return;
        var csrf = form.elements.csrf_token, data = new FormData(form);
        var controls = Array.from(form.querySelectorAll('input,button'));
        var disabled = controls.map(function(control){ return control.disabled; });
        var feedback = form.querySelector('[data-knowmap-public-link-feedback]');
        form.dataset.saving = 'true'; form.setAttribute('aria-busy', 'true');
        controls.forEach(function(control){ control.disabled = true; });
        feedback.textContent = 'Updating public view link…';
        try {
            var response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
            var result = await response.json();
            if (result.publicLinkCsrf) csrf.value = result.publicLinkCsrf;
            if (!result.ok) throw new Error(result.message || 'The public view link could not be updated.');
            form.querySelector('[data-knowmap-public-link-url]').value = result.publicUrl || '';
            form.querySelector('[data-knowmap-public-link-url-container]').hidden = !result.publicUrl;
            form.querySelector('[data-knowmap-public-link-submit]').textContent = result.publicUrl ? 'Replace public view link' : 'Create public view link';
            feedback.textContent = result.message;
        } catch (error) {
            feedback.textContent = error instanceof SyntaxError ? 'Please sign in again if your session ended. Your map remains open.' : error.message;
        } finally {
            controls.forEach(function(control,index){ control.disabled = disabled[index]; });
            delete form.dataset.saving; form.removeAttribute('aria-busy');
        }
    }

    async function copyPublicLink(form) {
        var input = form.querySelector('[data-knowmap-public-link-url]');
        var feedback = form.querySelector('[data-knowmap-public-link-feedback]');
        try {
            await navigator.clipboard.writeText(input.value);
            feedback.textContent = 'Link copied.';
        } catch (error) {
            input.focus(); input.select();
            feedback.textContent = 'Clipboard unavailable. The complete link is selected; press Ctrl+C (Command+C on Mac).';
        }
    }

    function ReadOnlyKnowledgeMap(root, viewport, graph) {
        this.root = root; this.viewport = viewport; this.graph = graph; this.zoom = 1; this.editable = root.dataset.knowmapEditable === '1'; this.selectedId = graph.rootId; this.draggedId = null; this.panning = null;
        this.nodes = new Map((graph.nodes || []).map(function (node) { return [node.id, node]; }));
        try { this.mediaLabels = JSON.parse(root.dataset.knowmapMediaLabels || '{}'); } catch (error) { this.mediaLabels = {}; }
        try { this.labels = JSON.parse(root.dataset.knowmapLabels || '{}'); } catch (error) { this.labels = {}; }
        try { this.roleMessages = JSON.parse(root.dataset.knowmapRoleMessages || '{}'); } catch (error) { this.roleMessages = {}; }
        try { this.roleLabels = JSON.parse(root.dataset.knowmapRoleLabels || '{}'); } catch (error) { this.roleLabels = {}; }
        this.reindex(); this.pinBranchSides();
        this.dimensions = new Map(); this.positions = new Map(); this.lines = viewport.querySelector('.knowmap-lines'); this.nodeLayer = viewport.querySelector('.knowmap-nodes');
        this.panel = root.querySelector('.knowmap-inspector'); if (this.panel) { this.panel.classList.add('chisimba-drawer'); this.panel.dataset.knowmapPanel = ''; this.panel.setAttribute('aria-hidden', 'false'); }
        var self = this, panelButton = root.querySelector('[data-knowmap-action="panel"]'), chromeButton = root.querySelector('[data-knowmap-action="chrome"]');
        this.sizeObserver = typeof ResizeObserver === 'function' ? new ResizeObserver(function () { self.refreshGeometry(); }) : null;
        window.addEventListener('resize', function () { self.fit(); });
        if (panelButton) panelButton.addEventListener('click', function () { self.togglePanel(panelButton); });
        if (chromeButton) chromeButton.addEventListener('click', function () { self.toggleChrome(chromeButton); });
        var branchColourButton = root.querySelector('[data-knowmap-action="apply-branch-colour"]');
        if (branchColourButton) branchColourButton.addEventListener('click', function () { self.applyBranchColour(self.selectedId); });
        root.querySelectorAll('[data-knowmap-action="fullscreen"]').forEach(function (button) { button.addEventListener('click', function () { self.toggleFullscreen(); }); });
        document.addEventListener('fullscreenchange', function () { if (document.fullscreenElement === root || !document.fullscreenElement) window.setTimeout(function () { self.fit(); }, 80); });
        this.layout(); this.render(); this.bind(); this.bindCanvas(); this.bindNodeReparentDrop(); this.bindColourControls(); this.bindStyleControls(); this.bindIconControls(); this.bindSemanticRoles(); this.bindCommandMenus(); this.bindCourseBlueprint(); this.bindMarkdownExport(); this.select(this.nodes.get(this.selectedId), this.nodeLayer.querySelector('[data-node-id="' + cssEscape(this.selectedId) + '"]')); this.renderRecentColours(); this.fit();
    }
    ReadOnlyKnowledgeMap.prototype.reindex = function () { this.nodes.forEach(function (node) { if (!node.presentation || Array.isArray(node.presentation)) node.presentation = {}; }); this.children = new Map(); (this.graph.relationships || []).filter(function (relationship) { return relationship.type === 'contains' && relationship.to; }).sort(function (a, b) { return (a.order || 0) - (b.order || 0); }).forEach(function (relationship) { var list = this.children.get(relationship.from) || []; list.push(relationship.to); this.children.set(relationship.from, list); }, this); };
    // Freeze legacy automatic sides before insertions or ordering changes.
    ReadOnlyKnowledgeMap.prototype.pinBranchSides = function () {
        var self = this;
        (this.children.get(this.graph.rootId) || []).forEach(function (id, index) {
            var node = self.nodes.get(id); if (!node) return;
            var style = node.presentation = node.presentation || {};
            if (!['left', 'right'].includes(style.side)) style.side = ['left', 'right'].includes(style.dir) ? style.dir : (index % 2 ? 'left' : 'right');
        });
    };
    // Persist compact relationship ranks; timestamps exceed the database order range.
    ReadOnlyKnowledgeMap.prototype.orderChildren = function (parentId, ids) {
        this.graph.relationships.forEach(function (rel) { if (rel.type === 'contains' && rel.from === parentId) rel.order = ids.indexOf(rel.to); });
        this.reindex();
    };
    ReadOnlyKnowledgeMap.prototype.moveSelected = function (direction) {
        var id = this.selectedId, parent = this.parentOf(id), ids = (this.children.get(parent) || []).slice(), index = ids.indexOf(id), target = index + direction; if (parent === this.graph.rootId) { var side = this.nodes.get(id).presentation.side; while (target >= 0 && target < ids.length && this.nodes.get(ids[target]).presentation.side !== side) target += direction; }
        if (index < 0 || target < 0 || target >= ids.length) return;
        ids.splice(index, 1); ids.splice(target, 0, id); this.orderChildren(parent, ids);
        // Explicit ordering restores automatic spacing for these siblings.
        ids.forEach(function (child) { var style = this.nodes.get(child).presentation || {}; delete style.offsetY; delete style.offsetX; }, this);
        this.layout(); this.render(); this.select(this.nodes.get(id), this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]')); this.dirty();
    };
    // Main-branch drops express sequence, never overlapping free-position offsets.
    ReadOnlyKnowledgeMap.prototype.spaceBranch = function (amount) {
        var node=this.nodes.get(this.selectedId); if(!node || node.id===this.graph.rootId)return;
        node.presentation=node.presentation||{}; node.presentation.branchGap=Math.max(0,Math.min(2000,Number(node.presentation.branchGap||0)+amount));
        this.layout();this.render();this.select(node,this.nodeLayer.querySelector('[data-node-id="'+cssEscape(node.id)+'"]'));this.dirty();
    };
    ReadOnlyKnowledgeMap.prototype.tidyBranch = function () {
        [this.selectedId].concat(this.descendants(this.selectedId)).forEach(function(id){var p=this.nodes.get(id).presentation||{};delete p.offsetX;delete p.offsetY;},this);
        this.layout();this.render();this.select(this.nodes.get(this.selectedId),this.nodeLayer.querySelector('[data-node-id="'+cssEscape(this.selectedId)+'"]'));this.dirty();
    };
    ReadOnlyKnowledgeMap.prototype.moveBranchSide = function (side) {
        var id = this.selectedId;
        if (!['left', 'right'].includes(side) || id === this.graph.rootId) return;
        while (this.parentOf(id) && this.parentOf(id) !== this.graph.rootId) id = this.parentOf(id);
        var branch = this.nodes.get(id); if (!branch || branch.presentation.side === side) return;
        branch.presentation.side = side; delete branch.presentation.offsetX; delete branch.presentation.offsetY;
        this.layout(); this.render(); this.select(this.nodes.get(this.selectedId), this.nodeLayer.querySelector('[data-node-id="' + cssEscape(this.selectedId) + '"]')); this.dirty();
    };
    ReadOnlyKnowledgeMap.prototype.updateMovementControls = function () {
        var id = this.selectedId, parent = this.parentOf(id), siblings = (this.children.get(parent) || []).slice(), self = this;
        if (parent === this.graph.rootId) siblings = siblings.filter(function (other) { return self.nodes.get(other).presentation.side === self.nodes.get(id).presentation.side; });
        var index = siblings.indexOf(id), branchId = id;
        while (this.parentOf(branchId) && this.parentOf(branchId) !== this.graph.rootId) branchId = this.parentOf(branchId);
        var side = (this.nodes.get(branchId).presentation || {}).side;
        this.root.querySelectorAll('[data-knowmap-action]').forEach(function (button) {
            var action = button.dataset.knowmapAction;
            if (action === 'stretch') button.disabled = id === self.graph.rootId; if (action === 'shorten') button.disabled = id === self.graph.rootId || !Number((self.nodes.get(id).presentation || {}).branchGap); if (action === 'move-up') button.disabled = index <= 0;
            if (action === 'move-down') button.disabled = index < 0 || index >= siblings.length - 1;
            if (action === 'move-left' || action === 'move-right') button.disabled = id === self.graph.rootId || side === action.slice(5);
        });
    };
    ReadOnlyKnowledgeMap.prototype.placeMainBranch = function (id, x, y) {
        var node = this.nodes.get(id), root = this.positions.get(this.graph.rootId), self = this;
        node.presentation.side = x < root.x ? 'left' : 'right';
        var ids = (this.children.get(this.graph.rootId) || []).filter(function (child) { return child !== id; });
        var before = ids.find(function (child) { var position = self.positions.get(child); return self.nodes.get(child).presentation.side === node.presentation.side && position && position.y > y; });
        ids.splice(before ? ids.indexOf(before) : ids.length, 0, id);
        ids.forEach(function (child) { var style = self.nodes.get(child).presentation; delete style.offsetY; delete style.offsetX; });
        this.orderChildren(this.graph.rootId, ids);
    };
    ReadOnlyKnowledgeMap.prototype.clearDrag = function () {
        this.draggedId = null; this.dragAnchor = null;
        this.nodeLayer.querySelectorAll('.is-dragging, .is-drop-target').forEach(function (node) { node.classList.remove('is-dragging', 'is-drop-target'); });
    };
    ReadOnlyKnowledgeMap.prototype.layout = function () {
        var oldRoot = this.positions.get(this.graph.rootId); this.positions.clear(); this.spanCache = new Map();
        var self = this, rootId = this.graph.rootId, rootNode = this.nodes.get(rootId), rootChildren = rootNode && rootNode.presentation && rootNode.presentation.collapsed ? [] : (this.children.get(rootId) || []), sides = {left: [], right: []};
        rootChildren.forEach(function (id, index) { var node = self.nodes.get(id), preferred = node && node.presentation && (node.presentation.side || node.presentation.dir); sides[preferred === 'left' ? 'left' : (preferred === 'right' ? 'right' : (index % 2 ? 'left' : 'right'))].push(id); });
        this.positions.set(rootId, {x: 1200, y: 750, side: 'root'});
        ['left', 'right'].forEach(function (side) { var entries = sides[side], gap = 96, total = entries.reduce(function (sum, id) { return sum + self.visibleSpan(id); }, 0), cursor = 750 - total * gap / 2; entries.forEach(function (id) { var span = self.visibleSpan(id); self.place(id, rootId, side, 1, cursor + span * gap / 2, gap); cursor += span * gap; }); });
        this.normaliseWorkspace(); if (oldRoot) { var newRoot = this.positions.get(rootId); this.viewport.scrollLeft += (newRoot.x - oldRoot.x) * this.zoom; this.viewport.scrollTop += (newRoot.y - oldRoot.y) * this.zoom; }
    };
    ReadOnlyKnowledgeMap.prototype.nodeSize = function (id) { return this.dimensions && this.dimensions.get(id) || {width: id === this.graph.rootId ? 272 : 220, height: 64}; };
    ReadOnlyKnowledgeMap.prototype.normaliseWorkspace = function () {
        if (!this.positions.size) return;
        var self = this, minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity, padding = 96;
        this.positions.forEach(function (p, id) { var size = self.nodeSize(id); minX = Math.min(minX, p.x-size.width/2); minY = Math.min(minY,p.y-size.height/2); maxX = Math.max(maxX,p.x+size.width/2); maxY = Math.max(maxY,p.y+size.height/2); });
        this.positions.forEach(function (p) { p.x += padding-minX; p.y += padding-minY; });
        this.worldWidth = Math.max(this.viewport.clientWidth,Math.ceil(maxX-minX+padding*2)); this.worldHeight = Math.max(this.viewport.clientHeight,Math.ceil(maxY-minY+padding*2));
        [this.lines,this.nodeLayer].forEach(function (layer) { layer.style.width = self.worldWidth+'px'; layer.style.height = self.worldHeight+'px'; });
        this.lines.setAttribute('width',String(this.worldWidth)); this.lines.setAttribute('height',String(this.worldHeight));
    };
    // Measure unscaled rendered boxes, then reposition without replacing focused/dragged elements.
    ReadOnlyKnowledgeMap.prototype.refreshGeometry = function () {
        var self = this, changed = false; if (!this.dimensions) this.dimensions = new Map();
        this.nodeLayer.querySelectorAll('.knowmap-node').forEach(function (element) { var id=element.dataset.nodeId, old=self.dimensions.get(id), size={width:element.offsetWidth,height:element.offsetHeight}; if (!size.width || !size.height) return; if (!old || old.width!==size.width || old.height!==size.height) changed=true; self.dimensions.set(id,size); });
        if (!changed) return;
        this.layout(); this.nodeLayer.querySelectorAll('.knowmap-node').forEach(function (element) { var p=self.positions.get(element.dataset.nodeId); if(p){element.style.left=p.x+'px';element.style.top=p.y+'px';} });
        this.lines.innerHTML=''; this.graph.relationships.forEach(function(r){if(r.type==='contains'&&self.positions.has(r.from)&&self.positions.has(r.to))self.drawLine(r.from,r.to);});
    };
    ReadOnlyKnowledgeMap.prototype.visibleSpan = function (id) {
        if (this.spanCache && this.spanCache.has(id)) return this.spanCache.get(id);
        var self=this, node=this.nodes.get(id), p=node&&node.presentation||{}, children=p.collapsed?[]:(this.children.get(id)||[]);
        var span=(Math.max(this.nodeSize(id).height+32,children.reduce(function(sum,child){return sum+self.visibleSpan(child)*96;},0))+2*Math.abs(Number(p.offsetY||0)))/96;
        if(this.spanCache)this.spanCache.set(id,span);return span;
    };
    ReadOnlyKnowledgeMap.prototype.place = function (id, parentId, side, depth, y, gap) { var self = this, parent = this.positions.get(parentId), node = this.nodes.get(id), presentation = node && node.presentation || {}, direction = side === 'right' ? 1 : -1, distance = Math.max(this.nodeSize(parentId).width/2 + this.nodeSize(id).width/2 + 80, 335 + direction*Number(presentation.offsetX || 0)) + Number(presentation.branchGap || 0), x = parent.x + direction*distance; y += Number(presentation.offsetY || 0); this.positions.set(id, {x: x, y: y, side: side}); if (presentation.collapsed) return; var children = this.children.get(id) || [], total = children.reduce(function (sum, childId) { return sum + self.visibleSpan(childId); }, 0), cursor = y - total * gap / 2; children.forEach(function (childId) { var span = self.visibleSpan(childId); self.place(childId, id, side, depth + 1, cursor + span * gap / 2, gap); cursor += span * gap; }); };
    ReadOnlyKnowledgeMap.prototype.render = function () { var self = this; this.lines.innerHTML = ''; this.nodeLayer.innerHTML = ''; (this.graph.relationships || []).filter(function (rel) { return rel.type === 'contains' && self.positions.has(rel.from) && self.positions.has(rel.to); }).forEach(function (rel) { self.drawLine(rel.from, rel.to); }); this.positions.forEach(function (position, id) { self.drawNode(self.nodes.get(id), position); }); this.refreshGeometry(); if(this.sizeObserver){this.sizeObserver.disconnect();this.nodeLayer.querySelectorAll('.knowmap-node').forEach(function(element){self.sizeObserver.observe(element);});} };
    ReadOnlyKnowledgeMap.prototype.drawLine = function (fromId, toId) { var from = this.positions.get(fromId), to = this.positions.get(toId), toNode = this.nodes.get(toId), colour = toNode && toNode.presentation && toNode.presentation.color, direction = to.side === 'left' ? -1 : 1, startX = from.x + direction * this.nodeSize(fromId).width/2, endX = to.x - direction * this.nodeSize(toId).width/2, middle = (startX + endX) / 2, path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('class', 'knowmap-line'); path.setAttribute('d', 'M ' + startX + ' ' + from.y + ' C ' + middle + ' ' + from.y + ', ' + middle + ' ' + to.y + ', ' + endX + ' ' + to.y); if (/^#[0-9a-f]{6}$/i.test(colour || '')) path.style.stroke = branchLineColour(colour); this.lines.appendChild(path); };
    ReadOnlyKnowledgeMap.prototype.drawNode = function (node, position) { if (!node) return; var self = this, button = document.createElement('div'), presentation = node.presentation || {}, link = this.linkFor(node.id), hasChildren = (this.children.get(node.id) || []).length > 0, isRoot = node.id === this.graph.rootId; button.className = 'knowmap-node' + (isRoot ? ' knowmap-node--root' : '') + (link ? ' knowmap-node--linked' : '') + (presentation.collapsed ? ' knowmap-node--collapsed' : ''); button.setAttribute('role', 'button'); button.tabIndex = 0; button.style.left = position.x + 'px'; button.style.top = position.y + 'px'; if (presentation.color && (/^#[0-9a-f]{6}$/i.test(presentation.color) || presentation.color.indexOf('var(--chisimba-') === 0)) button.style.setProperty('--knowmap-node-colour', presentation.color); if (['Inter','Arial','Georgia','Verdana','monospace'].includes(presentation.fontFamily)) button.style.fontFamily = presentation.fontFamily; if ([12,14,16,18,22,28].includes(Number(presentation.fontSize))) button.style.fontSize = Number(presentation.fontSize) + 'px'; if (/^#[0-9a-f]{6}$/i.test(presentation.fontColor || '')) button.style.color = presentation.fontColor; button.dataset.nodeId = node.id; if (presentation.mediaIntent) { button.dataset.mediaIntent = presentation.mediaIntent; button.title = this.mediaLabels[presentation.mediaIntent] || ''; } button.setAttribute('aria-selected', node.id === this.selectedId ? 'true' : 'false'); var icon = presentation.icon || '', iconMarkup = this.iconMarkup(icon), draggable = this.editable && !isRoot, leading = draggable ? (iconMarkup ? '<span class="knowmap-node__icon knowmap-node__drag knowmap-node__drag--icon" draggable="true" role="button" tabindex="0" aria-label="Drag to move or re-parent node" title="Drag to move or re-parent">' + iconMarkup + '</span>' : '<span class="knowmap-node__drag" draggable="true" role="button" tabindex="0" aria-label="Drag to move or re-parent node" title="Drag to move or re-parent"></span>') : (iconMarkup ? '<span class="knowmap-node__icon" aria-hidden="true">' + iconMarkup + '</span>' : ''), quickActions = this.editable ? '<span class="knowmap-node__quick-actions"><button class="chisimba-icon-button knowmap-node__quick-add" type="button" aria-label="Insert child node" title="Insert child node"><span aria-hidden="true">+</span></button>' + (!isRoot ? '<button class="chisimba-icon-button knowmap-node__quick-delete" type="button" aria-label="Delete node" title="Delete node"><span aria-hidden="true">−</span></button>' : '') + '</span>' : ''; var semanticMarkup = semanticIcons[node.type] ? '<span class="knowmap-node__icon" title="' + escapeHtml((this.roleLabels || {})[node.type] || node.type) + '" aria-label="' + escapeHtml((this.roleLabels || {})[node.type] || node.type) + '">' + this.iconMarkup('lucide:' + semanticIcons[node.type]) + '</span>' : ''; button.innerHTML = leading + semanticMarkup + '<span class="knowmap-node__title" contenteditable="' + (this.editable ? 'true' : 'false') + '" spellcheck="true">' + escapeHtml(node.title || 'Untitled') + '</span>' + (link ? '<a class="knowmap-node__link" href="' + escapeHtml(link) + '" target="_blank" rel="noopener noreferrer" aria-label="' + escapeHtml(this.labels.open_link || 'Open link') + '">' + this.iconMarkup('lucide:link-2') + '</a>' : '') + (node.description ? '<button type="button" class="chisimba-icon-button chisimba-icon-button--bare knowmap-node__note" aria-label="' + escapeHtml(this.labels.note || 'Note') + '">' + this.iconMarkup('lucide:notebook-pen') + '</button>' : '') + (hasChildren ? '<button class="chisimba-icon-button chisimba-icon-button--bare knowmap-node__collapse" type="button" aria-label="' + (presentation.collapsed ? 'Expand branch' : 'Collapse branch') + '" title="' + (presentation.collapsed ? 'Expand branch' : 'Collapse branch') + '"><span aria-hidden="true">' + (presentation.collapsed ? '›' : '⌄') + '</span></button>' : '') + quickActions; button.addEventListener('click', function () { self.select(node, button); }); button.addEventListener('keydown', function (event) { if (event.key === 'Enter' && !event.shiftKey && event.target === button) { event.preventDefault(); self.select(node, button); } }); var linkElement = button.querySelector('.knowmap-node__link'), noteElement = button.querySelector('.knowmap-node__note'); if (linkElement) linkElement.addEventListener('click', function (event) { event.stopPropagation(); }); if (noteElement) noteElement.addEventListener('click', function (event) { event.stopPropagation(); self.select(node, button); self.openNodeField('description'); }); var titleElement = button.querySelector('.knowmap-node__title'), collapse = button.querySelector('.knowmap-node__collapse'), dragHandle = button.querySelector('.knowmap-node__drag'), quickAdd = button.querySelector('.knowmap-node__quick-add'), quickDelete = button.querySelector('.knowmap-node__quick-delete'); if (collapse) collapse.addEventListener('click', function (event) { event.stopPropagation(); self.toggleCollapse(node.id); }); if (quickAdd) { if (!isRoot) quickAdd.title = self.root.dataset.knowmapQuickAddLabel || quickAdd.title; quickAdd.addEventListener('click', function (event) { event.stopPropagation(); if ((event.ctrlKey || event.metaKey) && !isRoot) self.addSibling(node.id); else self.addChild(node.id); }); } if (quickDelete) quickDelete.addEventListener('click', function (event) { event.stopPropagation(); self.select(node, button); self.deleteSelected(); }); if (this.editable) { titleElement.addEventListener('click', function (event) { event.stopPropagation(); self.select(node, button); }); titleElement.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); titleElement.blur(); } }); titleElement.addEventListener('blur', function () { var value = titleElement.textContent.trim() || 'Untitled'; if (value === node.title) return; node.title = value; if (node.id === self.graph.rootId) self.graph.map.title = value; self.dirty(); self.refreshGeometry(); self.select(node, button); }); if (dragHandle) { dragHandle.addEventListener('click', function (event) { event.stopPropagation(); self.select(node, button); }); dragHandle.addEventListener('dragstart', function (event) { self.clearDrag(); self.draggedId = node.id; var rect = self.viewport.getBoundingClientRect(), current = self.positions.get(node.id); self.dragAnchor = {x: (event.clientX - rect.left + self.viewport.scrollLeft) / self.zoom - current.x, y: (event.clientY - rect.top + self.viewport.scrollTop) / self.zoom - current.y}; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', node.id); button.classList.add('is-dragging'); }); dragHandle.addEventListener('dragend', function () { self.clearDrag(); }); } button.addEventListener('dragover', function (event) { if (self.canReparent(node.id)) { event.preventDefault(); button.classList.add('is-drop-target'); } }); button.addEventListener('dragleave', function () { button.classList.remove('is-drop-target'); }); button.addEventListener('drop', function (event) { event.preventDefault(); event.stopPropagation(); button.classList.remove('is-drop-target'); var movingId = self.draggedId; self.reparent(movingId, node.id); self.clearDrag(); }); } else if (link) button.addEventListener('dblclick', function () { window.open(link, '_blank', 'noopener,noreferrer'); }); this.nodeLayer.appendChild(button); };
    ReadOnlyKnowledgeMap.prototype.iconMarkup = function (icon) { if (String(icon).indexOf('emoji:') === 0) return escapeHtml(String(icon).slice(6)); var match = String(icon).match(/^(?:lucide:[a-z0-9-]+|file:[A-Za-z0-9_-]+)$/), choice = match && this.root.querySelector('[data-knowmap-icon="' + icon + '"]'); return choice ? choice.innerHTML : ''; };
    // Pointer dragging works consistently across browsers; native HTML dragging
    // did not reliably start or report a drop target in the production browser.
    ReadOnlyKnowledgeMap.prototype.enableNodeBodyDragging = function (node) {
        if (!this.editable || !node || node.id === this.graph.rootId) return;
        var self = this, element = this.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]');
        if (!element || element.dataset.knowmapBodyDrag === '1') return;
        element.dataset.knowmapBodyDrag = '1'; element.draggable = false; element.style.cursor = 'grab';
        var handle = element.querySelector('.knowmap-node__drag'); if (handle) handle.draggable = false;
        element.addEventListener('pointerdown', function (event) {
            if (event.button !== 0 || event.target.closest('button, a')) return;
            self.clearDrag(); self.pointerDrag = {id: node.id, x: event.clientX, y: event.clientY, started: false};
            var rect = self.viewport.getBoundingClientRect(), current = self.positions.get(node.id);
            self.dragAnchor = {x: (event.clientX - rect.left + self.viewport.scrollLeft) / self.zoom - current.x, y: (event.clientY - rect.top + self.viewport.scrollTop) / self.zoom - current.y};
            element.setPointerCapture(event.pointerId);
        });
        element.addEventListener('pointermove', function (event) {
            var drag = self.pointerDrag; if (!drag || drag.id !== node.id) return;
            if (!drag.started && Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 6) return;
            drag.started = true; self.draggedId = node.id; element.style.cursor = 'grabbing'; element.classList.add('is-dragging');
            var over = document.elementFromPoint(event.clientX, event.clientY), target = over && over.closest('.knowmap-node'), targetId = target && target.dataset.nodeId;
            self.nodeLayer.querySelectorAll('.is-drop-target').forEach(function (item) { item.classList.remove('is-drop-target'); });
            if (targetId && self.canReparent(targetId)) target.classList.add('is-drop-target');
        });
        element.addEventListener('pointerup', function (event) {
            var drag = self.pointerDrag; self.pointerDrag = null; element.style.cursor = 'grab';
            if (element.hasPointerCapture(event.pointerId)) element.releasePointerCapture(event.pointerId);
            if (!drag || !drag.started) return;
            var over = document.elementFromPoint(event.clientX, event.clientY), target = over && over.closest('.knowmap-node'), targetId = target && target.dataset.nodeId, movingId = node.id;
            if (targetId && self.canReparent(targetId)) { self.reparent(movingId, targetId); self.clearDrag(); return; }
            var rect = self.viewport.getBoundingClientRect(), position = self.positions.get(movingId), moved = self.nodes.get(movingId), desiredX = (event.clientX - rect.left + self.viewport.scrollLeft) / self.zoom, desiredY = (event.clientY - rect.top + self.viewport.scrollTop) / self.zoom;
            if (position && moved) { moved.presentation = moved.presentation || {}; if (self.parentOf(movingId) === self.graph.rootId) self.placeMainBranch(movingId, desiredX, desiredY); else { moved.presentation.offsetX = Number(moved.presentation.offsetX || 0) + desiredX - self.dragAnchor.x - position.x; moved.presentation.offsetY = Number(moved.presentation.offsetY || 0) + desiredY - self.dragAnchor.y - position.y; } self.layout(); self.render(); self.select(moved, self.nodeLayer.querySelector('[data-node-id="' + cssEscape(movingId) + '"]')); self.dirty(); }
            self.clearDrag();
        });
        element.addEventListener('pointercancel', function () { self.pointerDrag = null; element.style.cursor = 'grab'; self.clearDrag(); });
    };
    var drawKnowledgeMapNode = ReadOnlyKnowledgeMap.prototype.drawNode;
    ReadOnlyKnowledgeMap.prototype.drawNode = function (node, position) { drawKnowledgeMapNode.call(this, node, position); this.enableNodeBodyDragging(node); };
    ReadOnlyKnowledgeMap.prototype.select = function (node, button) { if (!node) return; this.selectedId = node.id; this.updateMovementControls(); this.nodeLayer.querySelectorAll('.knowmap-node').forEach(function (item) { item.setAttribute('aria-selected', item === button ? 'true' : 'false'); }); var title = this.root.querySelector('[data-knowmap-selection-title]'), description = this.root.querySelector('[data-knowmap-selection-description]'), form = this.root.querySelector('[data-knowmap-node-form]'), mapDescription = node.id === this.graph.rootId ? String((this.graph.map || {}).description || '') : '', displayedDescription = node.description || mapDescription; if (title) title.textContent = node.title || 'Untitled'; if (description) description.textContent = (['quiz','quiz_input'].includes(node.type) && displayedDescription.length>400 ? displayedDescription.slice(0,400)+'…' : displayedDescription) || 'No description has been added yet.'; if (form) { form.hidden = false; form.elements.title.value = node.title || ''; form.elements.description.value = node.id === this.graph.rootId ? mapDescription : node.description || ''; if (form.elements.link) form.elements.link.value = this.linkFor(node.id); if (form.elements.side) { form.elements.side.disabled = node.id === this.graph.rootId || this.parentOf(node.id) !== this.graph.rootId; form.elements.side.value = (node.presentation || {}).side || 'right'; } if (form.elements.semanticRole) { form.elements.semanticRole.value = semanticIcons[node.type] ? node.type : 'standard'; var legacyOption = form.elements.semanticRole.querySelector && form.elements.semanticRole.querySelector('[value="quiz_input"]'); if (legacyOption) { legacyOption.hidden = node.type !== 'quiz_input'; legacyOption.disabled = node.type !== 'quiz_input'; } } var quizHelp=this.root.querySelector('[data-knowmap-quiz-note-help]'), noteHelp=this.root.querySelector('[data-knowmap-note-help]'); var quizFields=this.root.querySelector('[data-knowmap-quiz-settings]'); if(quizFields){quizFields.hidden=node.type!=='quiz';quizFields.disabled=node.type!=='quiz';var settings=(node.presentation||{}).quizSettings||{};form.elements.quizBankCount.value=settings.bankCount||30;form.elements.quizDrawCount.value=settings.drawCount||10;form.elements.quizDrawCount.max=settings.bankCount||30;form.elements.quizSelection.value=settings.selection||'per_attempt';} if(quizHelp)quizHelp.hidden=node.type!=='quiz'; if(noteHelp)noteHelp.hidden=node.type==='quiz'; if (form.elements.mediaIntent) form.elements.mediaIntent.value = (node.presentation || {}).mediaIntent || ''; form.elements.color.value = /^#[0-9a-f]{6}$/i.test((node.presentation || {}).color || '') ? node.presentation.color : '#f3f8ef'; } };
    ReadOnlyKnowledgeMap.prototype.setZoom = function (zoom) { this.zoom = Math.max(.05, Math.min(1.5, zoom)); this.lines.style.transform = 'scale(' + this.zoom + ')'; this.nodeLayer.style.transform = 'scale(' + this.zoom + ')'; };
    ReadOnlyKnowledgeMap.prototype.sizeViewport = function () {
        if (!this.root.matches('.knowmap-view')) return;
        var top = Math.max(0, this.root.getBoundingClientRect().top), available = Math.max(0, window.innerHeight - top - (document.fullscreenElement === this.root ? 0 : 16));
        this.root.style.height = available + 'px';
    };
    ReadOnlyKnowledgeMap.prototype.fit = function (settled) {
        if (!this.positions.size) return; this.sizeViewport(); this.refreshGeometry();
        var self=this,minX=Infinity,minY=Infinity,maxX=-Infinity,maxY=-Infinity,padding=48;
        this.positions.forEach(function(p,id){var size=self.nodeSize(id);minX=Math.min(minX,p.x-size.width/2);maxX=Math.max(maxX,p.x+size.width/2);minY=Math.min(minY,p.y-size.height/2);maxY=Math.max(maxY,p.y+size.height/2);});
        var viewportWidth=this.viewport.clientWidth,viewportHeight=this.viewport.clientHeight,width=maxX-minX+padding*2,height=maxY-minY+padding*2;
        this.setZoom(Math.min(1,this.viewport.clientWidth/width,this.viewport.clientHeight/height));
        var dx=padding-minX+Math.max(0,(this.viewport.clientWidth/this.zoom-width)/2),dy=padding-minY+Math.max(0,(this.viewport.clientHeight/this.zoom-height)/2);
        this.positions.forEach(function(p){p.x+=dx;p.y+=dy;});
        this.worldWidth=Math.max(width,this.viewport.clientWidth/this.zoom);this.worldHeight=Math.max(height,this.viewport.clientHeight/this.zoom);
        [this.lines,this.nodeLayer].forEach(function(layer){layer.style.width=self.worldWidth+'px';layer.style.height=self.worldHeight+'px';});
        this.lines.setAttribute('width',String(this.worldWidth));this.lines.setAttribute('height',String(this.worldHeight));
        this.nodeLayer.querySelectorAll('.knowmap-node').forEach(function(e){var p=self.positions.get(e.dataset.nodeId);if(p){e.style.left=p.x+'px';e.style.top=p.y+'px';}});
        this.lines.innerHTML='';this.graph.relationships.forEach(function(r){if(r.type==='contains'&&self.positions.has(r.from)&&self.positions.has(r.to))self.drawLine(r.from,r.to);});
        this.viewport.scrollLeft=0;this.viewport.scrollTop=0;
        // Removing scrollbars changes the usable canvas size; centre once more against it.
        if (!settled && (viewportWidth!==this.viewport.clientWidth || viewportHeight!==this.viewport.clientHeight)) this.fit(true);
    };
    // Native text selection and dialogs take precedence over graph shortcuts.
    ReadOnlyKnowledgeMap.prototype.nativeTextInteraction = function (target) {
        return !!(target.closest('dialog,[role="dialog"],input,textarea,select') || target.isContentEditable ||
            (window.getSelection && String(window.getSelection()).length));
    };
    ReadOnlyKnowledgeMap.prototype.bind = function () { var self = this; this.root.querySelectorAll('[data-knowmap-zoom]').forEach(function (button) { button.addEventListener('click', function () { var action = button.dataset.knowmapZoom; if (action === 'fit') self.fit(); else self.setZoom(self.zoom + (action === 'in' ? .1 : -.1)); }); }); var search = this.root.querySelector('[data-knowmap-search]'); if (search) search.addEventListener('input', function () { self.search(search.value); }); if (!this.editable) return; this.root.querySelectorAll('[data-knowmap-action]').forEach(function (button) { button.addEventListener('click', function () { var action = button.dataset.knowmapAction; if (action === 'stretch') self.spaceBranch(80); if (action === 'shorten') self.spaceBranch(-80); if (action === 'tidy') self.tidyBranch(); if (action === 'copy') self.copyBranch(); if (action === 'paste') self.pasteBranch(); if (action === 'add-link') self.addLinkNode(); if (action === 'note') self.openNodeField('description'); if (action === 'add-child') self.addChild(self.selectedId); if (action === 'add-sibling') self.addSibling(self.selectedId); if (action === 'collapse') self.toggleCollapse(self.selectedId); if (action === 'delete') self.deleteSelected(); if (action === 'save') self.save(); if (action === 'move-left') self.moveBranchSide('left'); if (action === 'move-right') self.moveBranchSide('right'); if (action === 'move-up') self.moveSelected(-1); if (action === 'move-down') self.moveSelected(1); if (action === 'reset-position') { var selected = self.nodes.get(self.selectedId); if (selected) { selected.presentation = selected.presentation || {}; delete selected.presentation.offsetX; delete selected.presentation.offsetY; self.layout(); self.render(); self.dirty(); } } }); }); var form = this.root.querySelector('[data-knowmap-node-form]'); if (form && form.elements.side && form.elements.side.addEventListener) form.elements.side.addEventListener('change', function () { self.moveBranchSide(form.elements.side.value); }); if (form && form.elements.description) form.elements.description.addEventListener('input', function () { var node = self.nodes.get(self.selectedId); if (!node) return; if (node.id === self.graph.rootId) self.graph.map.description = form.elements.description.value; else node.description = form.elements.description.value; self.render(); self.dirty(); var preview = self.root.querySelector('[data-knowmap-selection-description]'); if (preview) { var note = node.id === self.graph.rootId ? self.graph.map.description : node.description; preview.textContent = ['quiz','quiz_input'].includes(node.type) && note.length > 400 ? note.slice(0,400)+'…' : note; } }); if (form && form.elements.color) { form.elements.color.addEventListener('input', function () { self.setNodeColour(form.elements.color.value, false); }); form.elements.color.addEventListener('change', function () { self.setNodeColour(form.elements.color.value, true); }); } if (form) form.addEventListener('submit', function (event) { event.preventDefault(); var node = self.nodes.get(self.selectedId); if (!node) return; node.title = form.elements.title.value.trim() || 'Untitled'; if (node.id === self.graph.rootId) self.graph.map.description = form.elements.description.value.trim(); else node.description = form.elements.description.value.trim(); node.presentation = node.presentation || {}; node.presentation.color = form.elements.color.value; if (form.elements.side && !form.elements.side.disabled) { node.presentation.side = form.elements.side.value; delete node.presentation.offsetX; delete node.presentation.offsetY; } if (form.elements.mediaIntent) { var intent = form.elements.mediaIntent.value; if (intent) { if (intent !== node.presentation.mediaIntent) node.presentation.icon = 'lucide:' + ({'create-video':'clapperboard','use-video':'video','create-text':'notebook-pen','use-text':'file-text'}[intent]); node.presentation.mediaIntent = intent; } else delete node.presentation.mediaIntent; } if (form.elements.link) self.setLink(node.id, form.elements.link.value.trim()); if (node.id === self.graph.rootId) self.graph.map.title = node.title; self.dirty(); self.layout(); self.render(); self.select(node, self.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]')); }); ['copy', 'paste'].forEach(function (kind) { document.addEventListener(kind, function (event) {
            if (!self.root.contains(event.target) || self.nativeTextInteraction(event.target) || !event.clipboardData) return;
            if (kind === 'copy') { self.copyBranch(false); event.clipboardData.setData('text/plain', 'Chisimba Knowledge Map branch'); event.preventDefault(); }
            else if (self.branchClipboard && event.clipboardData.getData('text/plain') === 'Chisimba Knowledge Map branch') { self.pasteBranch(); event.preventDefault(); }
        }); }); document.addEventListener('keydown', function (event) { if (self.nativeTextInteraction(event.target)) return; if (!self.root.contains(event.target)) return;  if (event.key === 'Insert') { event.preventDefault(); if (event.ctrlKey || event.metaKey) self.addSibling(self.selectedId); else self.addChild(self.selectedId); } if (event.key === 'Enter' && event.shiftKey) { event.preventDefault(); self.addSibling(self.selectedId); } if (event.key === 'Delete') { event.preventDefault(); self.deleteSelected(); } if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); self.save(); } }); };
    ReadOnlyKnowledgeMap.prototype.bindColourControls = function () { var form = this.root.querySelector('[data-knowmap-node-form]'); if (!form || !form.elements.color || !document.createElement || form.querySelector('[data-knowmap-recent-colours]')) return; var recent = document.createElement('div'); recent.className = 'knowmap-recent-colours'; recent.dataset.knowmapRecentColours = ''; recent.hidden = true; form.elements.color.insertAdjacentElement('afterend', recent); };
    ReadOnlyKnowledgeMap.prototype.bindStyleControls = function () { var self = this, button = this.root.querySelector('[data-knowmap-action="style"]'), popover = this.root.querySelector('[data-knowmap-style-popover]'); if (!button || !popover) return; function sync() { var node = self.nodes.get(self.selectedId), style = node && node.presentation || {}; popover.querySelector('[data-knowmap-style="fontFamily"]').value = style.fontFamily || 'Inter'; popover.querySelector('[data-knowmap-style="fontSize"]').value = String(style.fontSize || 14); popover.querySelector('[data-knowmap-style="fontColor"]').value = /^#[0-9a-f]{6}$/i.test(style.fontColor || '') ? style.fontColor : '#172033'; } button.addEventListener('click', function () { var opening = popover.hidden; popover.hidden = !opening; button.setAttribute('aria-expanded', opening ? 'true' : 'false'); if (opening) sync(); }); popover.querySelectorAll('[data-knowmap-style]').forEach(function (control) { control.addEventListener('change', function () { var node = self.nodes.get(self.selectedId); if (!node) return; node.presentation = node.presentation || {}; node.presentation[control.dataset.knowmapStyle] = control.dataset.knowmapStyle === 'fontSize' ? Number(control.value) : control.value; self.render(); self.select(node, self.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]')); self.dirty(); }); }); document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !popover.hidden) { popover.hidden = true; button.setAttribute('aria-expanded', 'false'); button.focus(); } }); };
    // Semantic roles belong to nodes; decorative icons remain independent.
    var semanticIcons = {course:'graduation-cap',section:'folders',chapter:'book-open',page:'file-text',quiz:'clipboard-check',description:'text',content:'align-left',quiz_input:'notebook-pen'};
    ReadOnlyKnowledgeMap.prototype.hasCourseAncestor = function (id) {
        var seen = new Set();
        while ((id = this.parentOf(id)) && !seen.has(id)) {
            seen.add(id); if ((this.nodes.get(id) || {}).type === 'course') return true;
        }
        return false;
    };
    ReadOnlyKnowledgeMap.prototype.canAssignCourse = function (id) {
        var self = this;
        return !this.hasCourseAncestor(id) && !this.descendants(id).some(function (child) { return self.nodes.get(child).type === 'course'; });
    };
    ReadOnlyKnowledgeMap.prototype.roleMessage = function (key, count) {
        var status = this.root && this.root.querySelector('[data-knowmap-role-status]');
        if (status) status.textContent = String((this.roleMessages || {})[key] || '').replace('{count}', count === undefined ? '' : count);
    };
    // Change a batch with one redraw/save, retaining unsaved inspector fields.
    ReadOnlyKnowledgeMap.prototype.applySemanticRoles = function (ids, role) {
        var nodeId = this.selectedId, node = this.nodes.get(nodeId), form = this.root && this.root.querySelector('[data-knowmap-node-form]'), pending = {}, self = this;
        if (form) ['title','description','link','color','side','mediaIntent'].forEach(function (key) { if (form.elements[key]) pending[key] = form.elements[key].value; });
        ids.forEach(function (id) { self.nodes.get(id).type = role; });
        this.layout(); this.render();
        if (node) this.select(node, this.nodeLayer.querySelector('[data-node-id="' + cssEscape(nodeId) + '"]'));
        this.dirty();
        if (form) Object.keys(pending).forEach(function (key) { form.elements[key].value = pending[key]; });
    };
    ReadOnlyKnowledgeMap.prototype.assignChapterPages = function () {
        if (!this.editable) return;
        var self = this, ids = [];
        this.nodes.forEach(function (node) {
            if (!semanticIcons[node.type] && (self.nodes.get(self.parentOf(node.id)) || {}).type === 'chapter') ids.push(node.id);
        });
        if (ids.length) this.applySemanticRoles(ids, 'page');
        this.roleMessage(ids.length ? 'pages_assigned' : 'pages_none', ids.length);
    };
    ReadOnlyKnowledgeMap.prototype.setSemanticRole = function (nodeId, role) {
        if (!this.editable || (role !== 'standard' && !semanticIcons[role])) return;
        var node = this.nodes.get(nodeId); if (!node || node.type === role) return;
        if (role === 'course' && !this.canAssignCourse(nodeId)) {
            this.roleMessage('nested_course');
            var form = this.root && this.root.querySelector('[data-knowmap-node-form]');
            if (form && nodeId === this.selectedId && form.elements.semanticRole) form.elements.semanticRole.value = semanticIcons[node.type] ? node.type : 'standard';
            return;
        }
        this.applySemanticRoles([nodeId], role);
        this.roleMessage('');
    };
    ReadOnlyKnowledgeMap.prototype.bindSemanticRoles = function () {
        if (!this.editable) return;
        var self = this, bulk = this.root.querySelector('[data-knowmap-assign-pages]');
        if (bulk) bulk.addEventListener('click', function () { self.assignChapterPages(); });
        this.root.querySelectorAll('[data-knowmap-role]').forEach(function (button) {
            var drag = null, suppressClick = false;
            button.draggable = false;
            button.addEventListener('click', function (event) {
                if (suppressClick && event.detail !== 0) { suppressClick = false; return; }
                self.setSemanticRole(self.selectedId, button.dataset.knowmapRole);
            });
            function clear() { drag = null; self.nodeLayer.querySelectorAll('.is-drop-target').forEach(function (node) { node.classList.remove('is-drop-target'); }); }
            button.addEventListener('pointerdown', function (event) {
                if (event.button !== 0) return;
                suppressClick = false; self.clearDrag(); drag = {x:event.clientX,y:event.clientY,started:false}; button.setPointerCapture(event.pointerId);
            });
            button.addEventListener('pointermove', function (event) {
                if (!drag || (!drag.started && Math.hypot(event.clientX-drag.x,event.clientY-drag.y)<6)) return;
                drag.started = true;
                var over = document.elementFromPoint(event.clientX,event.clientY), target = over && over.closest('[data-node-id]');
                self.nodeLayer.querySelectorAll('.is-drop-target').forEach(function (node) { node.classList.remove('is-drop-target'); });
                if (target && self.nodeLayer.contains(target)) target.classList.add('is-drop-target');
            });
            button.addEventListener('pointerup', function (event) {
                var started = drag && drag.started, over = document.elementFromPoint(event.clientX,event.clientY), target = over && over.closest('[data-node-id]');
                suppressClick = suppressClick || !!started; clear();
                if (button.hasPointerCapture(event.pointerId)) button.releasePointerCapture(event.pointerId);
                if (started && target && self.nodeLayer.contains(target)) self.setSemanticRole(target.dataset.nodeId,button.dataset.knowmapRole);
            });
            button.addEventListener('pointercancel', clear);
            button.addEventListener('lostpointercapture', clear);
            window.addEventListener('blur', clear);
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { suppressClick = !!drag; clear(); } });
        });
        var form = this.root.querySelector('[data-knowmap-node-form]');
        if(form && form.elements.quizBankCount) ['quizBankCount','quizDrawCount','quizSelection'].forEach(function(key){form.elements[key].addEventListener('change',function(){var node=self.nodes.get(self.selectedId);if(!node||node.type!=='quiz')return;form.elements.quizDrawCount.max=form.elements.quizBankCount.value;if(!form.elements.quizBankCount.checkValidity()||!form.elements.quizDrawCount.reportValidity())return;node.presentation=node.presentation||{};node.presentation.quizSettings={bankCount:Number(form.elements.quizBankCount.value),drawCount:Number(form.elements.quizDrawCount.value),selection:form.elements.quizSelection.value};self.dirty();});});
        if (form && form.elements.semanticRole) form.elements.semanticRole.addEventListener('change', function () { self.setSemanticRole(self.selectedId, this.value); });
    };
    // Native popovers provide outside-click/Escape dismissal without shifting the canvas.
    ReadOnlyKnowledgeMap.prototype.bindCommandMenus = function () {
        var self=this;
        this.root.querySelectorAll('[data-knowmap-command-menu]').forEach(function(panel){
            var trigger=self.root.querySelector('[popovertarget="'+panel.id+'"]');
            function position(){
                var rect=trigger.getBoundingClientRect(), gap=8;
                panel.style.left=Math.max(gap,Math.min(rect.left,window.innerWidth-panel.offsetWidth-gap))+'px';
                panel.style.top=Math.max(gap,Math.min(rect.bottom+gap,window.innerHeight-panel.offsetHeight-gap))+'px';
            }
            panel.addEventListener('toggle',function(){
                var open=panel.matches(':popover-open');trigger.setAttribute('aria-expanded',String(open));
                if(open){position();var first=panel.querySelector('button:not(:disabled)');if(first)first.focus();}
            });
            panel.addEventListener('click',function(event){if(event.target.closest('[data-knowmap-action]')){panel.hidePopover();trigger.focus();}});
            window.addEventListener('resize',function(){if(panel.matches(':popover-open'))position();});
            document.addEventListener('scroll',function(){if(panel.matches(':popover-open'))position();},true);
        });
    };
    // Export only a saved revision, without navigating away from an unsaved editor.
    ReadOnlyKnowledgeMap.prototype.bindMarkdownExport = function () {
        var link = this.root.querySelector('[data-knowmap-export]'); if (!link) return;
        var self = this, status = this.root.querySelector('[data-knowmap-export-status]');
        link.addEventListener('click', function (event) {
            if (self.saving || (self.changeVersion || 0) !== (self.savedVersion || 0)) {
                event.preventDefault(); if (status) status.hidden = false; return;
            }
            if (status) status.hidden = true;
            var url = new URL(link.href, window.location.href);
            url.searchParams.set('revision', self.graph.map.revision); link.href = url.href;
        });
    };
    ReadOnlyKnowledgeMap.prototype.bindCourseBlueprint = function () {
        var panel = this.root.querySelector('[data-knowmap-course]'); if (!panel) return;
        var self=this, labels=JSON.parse(panel.dataset.labels), status=panel.querySelector('[data-knowmap-course-status]'),
            previewButton=panel.querySelector('[data-knowmap-course-preview]'), form=panel.querySelector('[data-knowmap-course-create]'),
            output=panel.querySelector('[data-knowmap-course-outline]'), dialog=panel.querySelector('[data-knowmap-course-dialog]'), previewRevision=null, previewVersion=null, busy=false;
        panel.querySelector('[data-knowmap-course-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('close', function () { previewButton.focus(); });
        function saved() { return !self.saving && (self.changeVersion || 0) === (self.savedVersion || 0); }
        async function request(url, values) {
            var data=new FormData(); data.append('csrf_token',panel.dataset.csrf); data.append('mapid',self.graph.map.id);
            Object.keys(values).forEach(function (key) { data.append(key,values[key]); });
            var response=await fetch(url,{method:'POST',body:data,credentials:'same-origin'}), result=await response.json();
            if (result.courseCsrf) panel.dataset.csrf=result.courseCsrf;
            if (!result.ok) throw new Error(result.message || labels.failed);
            return result;
        }
        function renderItem(item) {
            var li=document.createElement('li'), title=document.createElement('span');
            title.textContent=(self.roleLabels[item.role] || item.role)+': '+item.title+(item.generated?' ('+labels.container+')':''); li.appendChild(title);
            [item.description,item.body].filter(Boolean).forEach(function (text) { var p=document.createElement('p'); p.textContent=text; li.appendChild(p); });
            if (item.quizQuestionCount) { var sourceInfo=document.createElement('p'); sourceInfo.textContent=labels.quiz_summary+' '+item.quizQuestionCount+'; '+labels.draw_count+': '+item.quizDrawCount+'; '+labels[item.quizSelection]; li.appendChild(sourceInfo); }
            if (item.children.length) { var list=document.createElement('ol'); item.children.forEach(function (child) { list.appendChild(renderItem(child)); }); li.appendChild(list); }
            return li;
        }
        function setBusy(value) { busy=value; previewButton.disabled=value; form.querySelector('button').disabled=value; panel.setAttribute('aria-busy',String(value)); }
        previewButton.addEventListener('click', async function () {
            if (busy) return; form.hidden=true; if (!dialog.open) dialog.showModal();
            if (!saved()) { status.textContent=labels.save_first; return; }
            setBusy(true); status.textContent=labels.working;
            var version=self.changeVersion || 0;
            try {
                var result=await request(panel.dataset.previewUrl,{revision:self.graph.map.revision}); output.replaceChildren();
                if (!saved() || version !== (self.changeVersion || 0)) { status.textContent=labels.save_first; return; }
                result.preview.errors.forEach(function (error) { var p=document.createElement('p'); p.textContent=(labels['error_'+error[0]] || labels.failed)+' '+error[1]; output.appendChild(p); });
                if (result.preview.outline) { var list=document.createElement('ol'); list.appendChild(renderItem(result.preview.outline)); output.appendChild(list); }
                if (result.preview.excluded.length) { var p=document.createElement('p'); p.textContent=labels.excluded+': '+result.preview.excluded.join(', '); output.appendChild(p); }
                previewRevision=result.revision; previewVersion=version;
                if (result.linkedCode) form.elements.contextcode.value=result.linkedCode;
                form.elements.contextcode.readOnly=!!result.linkedCode;
                form.hidden=!result.preview.valid; status.textContent=result.message;
            } catch (error) { status.textContent=error instanceof SyntaxError?labels.failed:error.message; }
            finally { setBusy(false); }
        });
        form.addEventListener('submit', async function (event) {
            event.preventDefault(); if (busy) return;
            if (!saved() || previewVersion !== (self.changeVersion || 0) || previewRevision !== self.graph.map.revision) { form.hidden=true; status.textContent=labels.save_first; return; }
            setBusy(true); status.textContent=labels.working;
            try {
                var result=await request(panel.dataset.createUrl,{revision:previewRevision,contextcode:form.elements.contextcode.value});
                status.textContent=result.message; form.hidden=true; var link=document.createElement('a'); link.href=result.url; link.textContent=labels.open; link.className='button'; output.appendChild(link); if (result.quizJobsUrl) { var jobs=document.createElement('a'); jobs.href=result.quizJobsUrl; jobs.textContent=labels.quiz_jobs; jobs.className='button chisimba-button-secondary'; var actions=document.createElement('div'); actions.className='chisimba-form-actions'; actions.append(link,jobs); output.appendChild(actions); }
            } catch (error) { status.textContent=error instanceof SyntaxError?labels.failed:error.message; }
            finally { setBusy(false); }
        });
    };

    ReadOnlyKnowledgeMap.prototype.bindIconControls = function () { var self = this, button = this.root.querySelector('[data-knowmap-action="icon"]'), popover = this.root.querySelector('[data-knowmap-icon-popover]'); if (!button || !popover) return; button.addEventListener('click', function () { var opening = popover.hidden, node = self.nodes.get(self.selectedId), current = node && node.presentation && node.presentation.icon || ''; popover.hidden = !opening; button.setAttribute('aria-expanded', opening ? 'true' : 'false'); if (opening) popover.querySelectorAll('[data-knowmap-icon]').forEach(function (choice) { choice.setAttribute('aria-pressed', choice.dataset.knowmapIcon === current ? 'true' : 'false'); }); }); popover.querySelectorAll('[data-knowmap-icon]').forEach(function (choice) { choice.addEventListener('click', function () { var node = self.nodes.get(self.selectedId); if (!node) return; node.presentation = node.presentation || {}; node.presentation.icon = choice.dataset.knowmapIcon; if (choice.dataset.knowmapMediaIntent) node.presentation.mediaIntent = choice.dataset.knowmapMediaIntent; popover.hidden = true; button.setAttribute('aria-expanded', 'false'); self.render(); self.select(node, self.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]')); self.dirty(); button.focus(); }); }); document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !popover.hidden) { popover.hidden = true; button.setAttribute('aria-expanded', 'false'); button.focus(); } }); };
    ReadOnlyKnowledgeMap.prototype.bindCanvas = function () { var self = this; this.viewport.addEventListener('wheel', function (event) { if (event.ctrlKey) { event.preventDefault(); var rect = self.viewport.getBoundingClientRect(), oldZoom = self.zoom, pointX = (event.clientX - rect.left + self.viewport.scrollLeft) / oldZoom, pointY = (event.clientY - rect.top + self.viewport.scrollTop) / oldZoom; self.setZoom(oldZoom + (event.deltaY < 0 ? .1 : -.1)); self.viewport.scrollLeft = pointX * self.zoom - (event.clientX - rect.left); self.viewport.scrollTop = pointY * self.zoom - (event.clientY - rect.top); return; } if (event.shiftKey) { event.preventDefault(); self.viewport.scrollLeft += event.deltaY || event.deltaX; } }, {passive: false}); this.viewport.addEventListener('pointerdown', function (event) { if (event.button !== 0 || event.target.closest('.knowmap-node')) return; self.panning = {x: event.clientX, y: event.clientY, left: self.viewport.scrollLeft, top: self.viewport.scrollTop}; self.viewport.classList.add('is-panning'); self.viewport.setPointerCapture(event.pointerId); }); this.viewport.addEventListener('pointermove', function (event) { if (!self.panning) return; self.viewport.scrollLeft = self.panning.left - (event.clientX - self.panning.x); self.viewport.scrollTop = self.panning.top - (event.clientY - self.panning.y); }); function endPan(event) { if (!self.panning) return; self.panning = null; self.viewport.classList.remove('is-panning'); if (self.viewport.hasPointerCapture(event.pointerId)) self.viewport.releasePointerCapture(event.pointerId); } this.viewport.addEventListener('pointerup', endPan); this.viewport.addEventListener('pointercancel', endPan); this.viewport.addEventListener('lostpointercapture', endPan); window.addEventListener('blur', function () { self.panning = null; self.viewport.classList.remove('is-panning'); self.clearDrag(); }); document.addEventListener('dragend', function () { self.clearDrag(); }); document.addEventListener('keydown', function (event) { if (event.key === 'Escape') self.clearDrag(); }); if (!this.editable) return; this.viewport.addEventListener('dragover', function (event) { if (self.draggedId && !event.target.closest('.knowmap-node')) event.preventDefault(); }); this.viewport.addEventListener('drop', function (event) { if (!self.draggedId || event.target.closest('.knowmap-node')) return; event.preventDefault(); var rect = self.viewport.getBoundingClientRect(), position = self.positions.get(self.draggedId), node = self.nodes.get(self.draggedId); if (!position || !node) return; var desiredX = (event.clientX - rect.left + self.viewport.scrollLeft) / self.zoom, desiredY = (event.clientY - rect.top + self.viewport.scrollTop) / self.zoom; node.presentation = node.presentation || {}; if (self.parentOf(node.id) === self.graph.rootId) { self.placeMainBranch(node.id, desiredX, desiredY); } else { node.presentation.offsetX = Number(node.presentation.offsetX || 0) + desiredX - (self.dragAnchor ? self.dragAnchor.x : 0) - position.x; node.presentation.offsetY = Number(node.presentation.offsetY || 0) + desiredY - (self.dragAnchor ? self.dragAnchor.y : 0) - position.y; } self.clearDrag(); self.layout(); self.render(); self.select(node, self.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]')); self.dirty(); }); };
    ReadOnlyKnowledgeMap.prototype.bindNodeReparentDrop = function () { var self = this; if (!this.editable) return; this.viewport.addEventListener('dragover', function (event) { var target = event.target.closest && event.target.closest('.knowmap-node'), targetId = target && target.dataset.nodeId; if (!targetId || !self.canReparent(targetId)) return; event.preventDefault(); target.classList.add('is-drop-target'); }); this.viewport.addEventListener('dragleave', function (event) { var target = event.target.closest && event.target.closest('.knowmap-node'); if (target) target.classList.remove('is-drop-target'); }); this.viewport.addEventListener('drop', function (event) { var target = event.target.closest && event.target.closest('.knowmap-node'), targetId = target && target.dataset.nodeId; if (!targetId || !self.canReparent(targetId)) return; event.preventDefault(); self.reparent(self.draggedId, targetId); self.clearDrag(); }); };
    ReadOnlyKnowledgeMap.prototype.linkFor = function (id) { var relationship = (this.graph.relationships || []).find(function (item) { return item.type === 'links_to' && item.from === id && item.externalTarget; }); return relationship ? relationship.externalTarget : ''; };
    ReadOnlyKnowledgeMap.prototype.setLink = function (id, link) { this.graph.relationships = this.graph.relationships.filter(function (item) { return !(item.type === 'links_to' && item.from === id); }); if (!link) return; if (!/^(https?:\/\/|\/|#|mailto:|tel:)/i.test(link)) link = 'https://' + link; this.graph.relationships.push({id: 'rel-' + uniqueId(), type: 'links_to', from: id, to: '', externalTarget: link, properties: {target: '_blank'}, order: this.graph.relationships.length}); };
    ReadOnlyKnowledgeMap.prototype.toggleCollapse = function (id) { var node = this.nodes.get(id); if (!node || !(this.children.get(id) || []).length) return; node.presentation = node.presentation || {}; node.presentation.collapsed = !node.presentation.collapsed; this.layout(); this.render(); this.select(node, this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]')); this.dirty(); };
    // Disclosure icons use the same state as the accessible expansion attribute.
    ReadOnlyKnowledgeMap.prototype.setVisibilityControl = function (button, closed) {
        button.setAttribute('aria-expanded', closed ? 'false' : 'true');
        button.querySelectorAll('[data-knowmap-visibility-icon]').forEach(function (icon) {
            icon.hidden = icon.dataset.knowmapVisibilityIcon !== (closed ? 'show' : 'hide');
        });
    };
    ReadOnlyKnowledgeMap.prototype.normaliseColour = function (colour) { colour = String(colour || '').trim(); if (colour && colour.charAt(0) !== '#') colour = '#' + colour; return /^#[0-9a-f]{6}$/i.test(colour) ? colour.toLowerCase() : ''; };
    ReadOnlyKnowledgeMap.prototype.recentColours = function () { try { var saved = JSON.parse(window.localStorage.getItem('chisimba.knowledgemap.recentColours') || '[]'); return Array.isArray(saved) ? saved.map(this.normaliseColour).filter(Boolean).slice(0, 12) : []; } catch (error) { return []; } };
    ReadOnlyKnowledgeMap.prototype.rememberColour = function (colour) { try { var colours = [colour].concat(this.recentColours().filter(function (value) { return value !== colour; })).slice(0, 12); window.localStorage.setItem('chisimba.knowledgemap.recentColours', JSON.stringify(colours)); } catch (error) {} };
    ReadOnlyKnowledgeMap.prototype.renderRecentColours = function () { var self = this, host = this.root.querySelector('[data-knowmap-recent-colours]'); if (!host || !document.createElement) return; host.innerHTML = ''; this.recentColours().forEach(function (colour) { var button = document.createElement('button'); button.type = 'button'; button.className = 'knowmap-recent-colour'; button.style.backgroundColor = colour; button.dataset.knowmapRecentColour = colour; button.setAttribute('aria-label', 'Use ' + colour); button.title = colour; button.addEventListener('click', function () { self.setNodeColour(colour); }); host.appendChild(button); }); host.hidden = !host.children.length; };
    // Change colour immediately without resetting other pending inspector fields.
    ReadOnlyKnowledgeMap.prototype.setNodeColour = function (colour, remember) {
        colour = this.normaliseColour(colour); var node = this.nodes.get(this.selectedId); if (!node || !colour) return;
        if (remember !== false) remember = true;
        node.presentation = node.presentation || {}; var changed = node.presentation.color !== colour;
        node.presentation.color = colour; if (remember) this.rememberColour(colour); var form = this.root && this.root.querySelector ? this.root.querySelector('[data-knowmap-node-form]') : null; if (form && form.elements.color) form.elements.color.value = colour; if (remember && this.root) this.renderRecentColours(); if (changed) { this.render(); this.dirty(); }
    };
    ReadOnlyKnowledgeMap.prototype.togglePanel = function (button) { if (!this.panel) return; var closed = this.panel.getAttribute('aria-hidden') !== 'true'; this.panel.setAttribute('aria-hidden', closed ? 'true' : 'false'); this.root.classList.toggle('is-panel-closed', closed); this.setVisibilityControl(button, closed); button.setAttribute('aria-label', closed ? 'Show details panel' : 'Hide details panel'); button.title = closed ? 'Show details panel' : 'Hide details panel'; var self = this; window.setTimeout(function () { self.fit(); }, 190); };
    ReadOnlyKnowledgeMap.prototype.toggleChrome = function (button) {
        var closed = !this.root.classList.contains('is-chrome-collapsed');
        this.root.classList.toggle('is-chrome-collapsed', closed);
        document.body.classList.toggle('knowmap-banner-hidden', closed);
        this.setVisibilityControl(button, closed);
        button.title = this.labels[closed ? 'show_banner' : 'hide_banner'];
        button.setAttribute('aria-label', button.title);
        var self = this; window.setTimeout(function () { self.fit(); }, 190);
    };
    ReadOnlyKnowledgeMap.prototype.openNodeField = function (field) {
        if (this.panel && this.panel.getAttribute('aria-hidden') === 'true') this.togglePanel(this.root.querySelector('[data-knowmap-action="panel"]'));
        var form = this.root.querySelector('[data-knowmap-node-form]');
        if (form && form.elements[field]) form.elements[field].focus();
    };
    ReadOnlyKnowledgeMap.prototype.addLinkNode = function () {
        this.addChild(this.selectedId);
        var node = this.nodes.get(this.selectedId); if (!node) return;
        node.type = 'reference'; node.title = this.labels.link_node; node.presentation.icon = 'lucide:link-2';
        this.render(); this.select(node, this.nodeLayer.querySelector('[data-node-id="' + cssEscape(node.id) + '"]'));
        this.openNodeField('link');
    };
    ReadOnlyKnowledgeMap.prototype.toggleFullscreen = function () { if (document.fullscreenElement === this.root) { document.exitFullscreen(); return; } if (this.root.requestFullscreen) this.root.requestFullscreen(); };
    ReadOnlyKnowledgeMap.prototype.search = function (query) { query = String(query || '').trim().toLowerCase(); if (query.length < 2) return; var hit = Array.from(this.nodes.values()).find(function (node) { return String(node.title || '').toLowerCase().includes(query) || String(node.description || '').toLowerCase().includes(query); }); if (!hit) return; var parent = this.parentOf(hit.id); while (parent) { var parentNode = this.nodes.get(parent); if (parentNode && parentNode.presentation) parentNode.presentation.collapsed = false; parent = this.parentOf(parent); } this.layout(); this.render(); var button = this.nodeLayer.querySelector('[data-node-id="' + cssEscape(hit.id) + '"]'); this.select(hit, button); var position = this.positions.get(hit.id); if (position) { this.viewport.scrollLeft = Math.max(0, position.x * this.zoom - this.viewport.clientWidth / 2); this.viewport.scrollTop = Math.max(0, position.y * this.zoom - this.viewport.clientHeight / 2); } };
    ReadOnlyKnowledgeMap.prototype.parentOf = function (id) { var relationship = (this.graph.relationships || []).find(function (item) { return item.type === 'contains' && item.to === id; }); return relationship ? relationship.from : null; };
    ReadOnlyKnowledgeMap.prototype.descendants = function (id) { var self = this, found = []; (this.children.get(id) || []).forEach(function (child) { found.push(child); found = found.concat(self.descendants(child)); }); return found; };
    ReadOnlyKnowledgeMap.prototype.applyBranchColour = function (id) { var self = this, node = this.nodes.get(id), colour = node && node.presentation && node.presentation.color; if (!node || !/^#[0-9a-f]{6}$/i.test(colour || '')) return; [id].concat(this.descendants(id)).forEach(function (nodeId) { var branchNode = self.nodes.get(nodeId); if (!branchNode) return; branchNode.presentation = branchNode.presentation || {}; branchNode.presentation.color = colour; }); this.render(); this.select(node, this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]')); this.dirty(); };
    // Keep an immutable branch snapshot; pastes never share node IDs or mutable objects.
    ReadOnlyKnowledgeMap.prototype.copyBranch = function (writeClipboard) {
        if (!this.nodes.has(this.selectedId)) return;
        var ids = new Set([this.selectedId].concat(this.descendants(this.selectedId))), self = this;
        this.branchClipboard = JSON.parse(JSON.stringify({rootId: this.selectedId,
            nodes: Array.from(ids).map(function (id) { return self.nodes.get(id); }),
            relationships: this.graph.relationships.filter(function (r) { return ids.has(r.from) && (ids.has(r.to) || (r.type === 'links_to' && r.externalTarget)); })}));
        if (writeClipboard !== false && typeof navigator !== 'undefined' && navigator.clipboard) navigator.clipboard.writeText('Chisimba Knowledge Map branch').catch(function () {});
        var paste = this.root.querySelector('[data-knowmap-action="paste"]'); if (paste) paste.disabled = false;
        var status = this.root.querySelector('[data-knowmap-clipboard-status]'); if (status) status.textContent = this.labels.copied;
    };
    ReadOnlyKnowledgeMap.prototype.pasteBranch = function () {
        if (!this.branchClipboard || !this.nodes.has(this.selectedId)) return;
        var branch = JSON.parse(JSON.stringify(this.branchClipboard)), parentId = this.selectedId, ids = new Map(), self = this;
        branch.nodes.forEach(function (node) { ids.set(node.id, 'node-' + uniqueId()); });
        branch.nodes.forEach(function (node) { node.id = ids.get(node.id); node.presentation = node.presentation || {}; delete node.presentation.offsetX; delete node.presentation.offsetY; self.graph.nodes.push(node); self.nodes.set(node.id, node); });
        branch.relationships.forEach(function (r) { r.id = 'rel-' + uniqueId(); r.from = ids.get(r.from); r.to = ids.get(r.to) || ''; self.graph.relationships.push(r); });
        var pastedId = ids.get(branch.rootId), pasted = this.nodes.get(pastedId), siblings = (this.children.get(parentId) || []).slice();
        siblings.push(pastedId); pasted.presentation.side = parentId === this.graph.rootId ? (siblings.length % 2 ? 'right' : 'left') : (this.nodes.get(parentId).presentation || {}).side;
        this.nodes.get(parentId).presentation = this.nodes.get(parentId).presentation || {}; this.nodes.get(parentId).presentation.collapsed = false;
        this.graph.relationships.push({id: 'rel-' + uniqueId(), type: 'contains', from: parentId, to: pastedId, externalTarget: '', properties: {}, order: siblings.length - 1});
        this.orderChildren(parentId, siblings); this.selectedId = pastedId; this.layout(); this.render();
        var button = this.nodeLayer.querySelector('[data-node-id="' + cssEscape(pastedId) + '"]'); this.select(pasted, button); if (button) button.focus(); this.dirty();
        var status = this.root.querySelector('[data-knowmap-clipboard-status]'); if (status) status.textContent = this.labels.pasted;
    };
    ReadOnlyKnowledgeMap.prototype.addChild = function (parentId, afterId) { if (!this.nodes.has(parentId)) return; var id = 'node-' + uniqueId(), parent = this.nodes.get(parentId), node = {id: id, type: 'standard', title: 'New idea', description: '', presentation: {color: (parent.presentation || {}).color || '#f3f8ef'}, order: this.graph.relationships.length}; this.graph.nodes.push(node); this.nodes.set(id, node); this.graph.relationships.push({id: 'rel-' + uniqueId(), type: 'contains', from: parentId, to: id, externalTarget: '', properties: {}, order: this.graph.relationships.length}); var ids = (this.children.get(parentId) || []).slice(); ids.splice(afterId && ids.includes(afterId) ? ids.indexOf(afterId) + 1 : ids.length, 0, id); if (parentId === this.graph.rootId) node.presentation.side = afterId ? this.nodes.get(afterId).presentation.side : (ids.length % 2 ? 'right' : 'left'); parent.presentation = parent.presentation || {}; parent.presentation.collapsed = false; this.selectedId = id; this.orderChildren(parentId, ids); this.layout(); this.render(); this.select(node, this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]')); var added = this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]'); if (added) added.focus(); this.dirty(); };
    ReadOnlyKnowledgeMap.prototype.addSibling = function (id) { var parent = this.parentOf(id); if (parent) this.addChild(parent, id); };
    ReadOnlyKnowledgeMap.prototype.deleteSelected = function () { var id = this.selectedId; if (!id || id === this.graph.rootId) return; var node = this.nodes.get(id), removed = new Set([id].concat(this.descendants(id))); if (!window.confirm('Delete “' + (node.title || 'this node') + '” and its contained nodes?')) return; this.graph.nodes = this.graph.nodes.filter(function (item) { return !removed.has(item.id); }); this.graph.relationships = this.graph.relationships.filter(function (item) { return !removed.has(item.from) && !removed.has(item.to); }); removed.forEach(function (removedId) { this.nodes.delete(removedId); }, this); this.selectedId = this.graph.rootId; this.reindex(); this.layout(); this.render(); this.select(this.nodes.get(this.selectedId), this.nodeLayer.querySelector('[data-node-id="' + cssEscape(this.selectedId) + '"]')); this.dirty(); };
    ReadOnlyKnowledgeMap.prototype.wouldNestCourse = function (id, parentId) {
        var self = this, carriesCourse = [id].concat(this.descendants(id)).some(function (child) { return (self.nodes.get(child) || {}).type === 'course'; });
        return carriesCourse && ((this.nodes.get(parentId) || {}).type === 'course' || this.hasCourseAncestor(parentId));
    };
    ReadOnlyKnowledgeMap.prototype.canReparent = function (targetId) { return this.draggedId && targetId !== this.draggedId && !this.descendants(this.draggedId).includes(targetId) && !this.wouldNestCourse(this.draggedId, targetId); };
    ReadOnlyKnowledgeMap.prototype.reparent = function (id, parentId) { if (!id || id === this.graph.rootId || !this.nodes.has(id) || !this.nodes.has(parentId) || id === parentId || this.descendants(id).includes(parentId) || this.parentOf(id) === parentId) return; if (this.wouldNestCourse(id, parentId)) { this.roleMessage('nested_course'); return; } var ids = (this.children.get(parentId) || []).concat(id), target = this.nodes.get(parentId), moved = this.nodes.get(id); target.presentation = target.presentation || {}; target.presentation.collapsed = false; moved.presentation = moved.presentation || {}; delete moved.presentation.offsetX; delete moved.presentation.offsetY; this.graph.relationships = this.graph.relationships.filter(function (item) { return !(item.type === 'contains' && item.to === id); }); this.graph.relationships.push({id: 'rel-' + uniqueId(), type: 'contains', from: parentId, to: id, externalTarget: '', properties: {}, order: ids.length - 1}); this.orderChildren(parentId, ids); this.pinBranchSides(); this.layout(); this.render(); this.select(this.nodes.get(id), this.nodeLayer.querySelector('[data-node-id="' + cssEscape(id) + '"]')); this.dirty(); };
    ReadOnlyKnowledgeMap.prototype.setSaveState = function (state, message) { var button = this.root.querySelector('[data-knowmap-action="save"]'), status = this.root.querySelector('[data-knowmap-save-status]'); if (status) status.textContent = message; if (!button) return; button.classList.toggle('is-unsaved', state === 'unsaved' || state === 'error'); button.classList.toggle('is-saving', state === 'saving'); button.setAttribute('aria-label', state === 'saved' ? 'Save map; no unsaved changes' : message); button.title = message; };
    // Persist shortly after every edit. A single in-flight save is retained and
    // a later edit schedules the next revision once it completes.
    ReadOnlyKnowledgeMap.prototype.scheduleAutosave = function () {
        var self = this;
        if (!this.editable || !window.setTimeout || !this.root.dataset.knowmapSaveUrl || this.root.dataset.knowmapSaveUrl === '#') return;
        if (this.autosaveTimer) window.clearTimeout(this.autosaveTimer);
        this.autosaveTimer = window.setTimeout(function () { self.autosaveTimer = null; if (self.saving) { self.scheduleAutosave(); return; } self.save(); }, 1200);
    };
    ReadOnlyKnowledgeMap.prototype.dirty = function () { this.changeVersion = (this.changeVersion || 0) + 1; this.setSaveState('unsaved', 'Unsaved changes'); this.scheduleAutosave(); };
    ReadOnlyKnowledgeMap.prototype.save = function () { if (this.saving) return; var self = this, version = this.changeVersion || 0, data = new FormData(), saveUrl = this.root.dataset.knowmapSaveUrl; if (!saveUrl || saveUrl === '#') { this.graph.map.revision += 1; this.setSaveState('saved', 'Preview saved locally'); return; } this.saving = true; this.setSaveState('saving', 'Saving…'); data.append('csrf_token', this.root.dataset.knowmapCsrf); data.append('mapid', this.graph.map.id); data.append('revision', this.graph.map.revision); data.append('document', JSON.stringify(this.graph)); fetch(saveUrl, {method: 'POST', body: data, credentials: 'same-origin'}).then(function (response) { return response.json().then(function (body) { return {status: response.status, body: body}; }); }).then(function (result) { if (result.body.csrfToken) self.root.dataset.knowmapCsrf = result.body.csrfToken; if (!result.body.ok) throw new Error(result.body.message || 'Save failed.'); self.graph.map.revision = result.body.revision; self.savedVersion = version; self.saving = false; if ((self.changeVersion || 0) === version) self.setSaveState('saved', 'Saved'); else { self.setSaveState('unsaved', 'Unsaved changes'); self.scheduleAutosave(); } }).catch(function (error) { self.saving = false; self.setSaveState('error', error.message); self.scheduleAutosave(); }); };
    function escapeHtml(value) { var element = document.createElement('span'); element.textContent = String(value); return element.innerHTML; }
    function branchLineColour(value) { var match = String(value).match(/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i); if (!match) return value; var anchor = [31,41,51], ratio = .55; return '#' + [1,2,3].map(function (index) { return Math.round(parseInt(match[index],16) * (1-ratio) + anchor[index-1] * ratio).toString(16).padStart(2,'0'); }).join(''); }
    function uniqueId() { return (window.crypto && crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Date.now().toString(16) + Math.random().toString(16).slice(2)).slice(0, 32); }
    function cssEscape(value) { return window.CSS && CSS.escape ? CSS.escape(value) : String(value).replace(/[^A-Za-z0-9_-]/g, '\\$&'); }
    boot();
}());
