const app = document.querySelector('[data-org-architecture]');
if (app) {
    const config = window.ANERP_ORG_CONFIG ?? {};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let graph = JSON.parse(JSON.stringify(config.graph ?? { schema_version: 1, nodes: [], edges: [] }));
    let revision = Number(config.revision ?? 1);
    let currentScopeId = graph.nodes.find((node) => node.type === 'company')?.id ?? null;
    let scopeStack = [];
    let selected = [];
    let scale = 1;
    let lastPreview = null;
    let removalDecisions = new Map();
    let dragState = null;

    const byId = (id) => graph.nodes.find((node) => node.id === id);
    const labelOf = (node) => node?.label ?? node?.data?.name ?? node?.type ?? 'Node';
    const dataOf = (node) => (node.data && typeof node.data === 'object' ? node.data : (node.data = {}));
    const idFor = (prefix) => prefix + '-' + crypto.randomUUID();
    const el = (id) => document.getElementById(id);
    const status = (message, tone = 'slate') => {
        const panel = el('statusPanel');
        panel.textContent = message;
        panel.dataset.tone = tone;
        panel.className = 'border-t border-slate-100 px-4 py-3 text-sm ' + (
            tone === 'red' ? 'text-red-700' : tone === 'green' ? 'text-blue-700' : 'text-slate-600'
        );
    };

    function invalidatePreview() {
        lastPreview = null;
        removalDecisions = new Map();
        const publish = el('publishGraph');
        publish.disabled = true;
        publish.classList.add('opacity-50');
    }

    async function post(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                Accept: 'application/json',
            },
            body: JSON.stringify(payload),
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const validation = body.errors ? Object.values(body.errors).flat().join(' ') : '';
            throw new Error(validation || body.message || 'The organization request failed.');
        }
        return body;
    }

    function outgoingContains(parentId) {
        return graph.edges.filter((edge) => edge.type === 'CONTAINS' && edge.source === parentId).map((edge) => edge.target);
    }

    function nodesInCurrentLayer() {
        const parent = byId(currentScopeId);
        if (!parent) return graph.nodes;
        const childIds = new Set(outgoingContains(parent.id));
        // Employees assigned to the department or role being inspected are
        // children in the drill-down layer even though ASSIGNED_TO points back.
        graph.edges.filter((edge) => edge.type === 'ASSIGNED_TO' && edge.target === parent.id)
            .forEach((edge) => childIds.add(edge.source));
        if (parent.type === 'employee') {
            graph.edges.filter((edge) => edge.type === 'ASSIGNED_TO' && edge.source === parent.id)
                .forEach((edge) => childIds.add(edge.target));
        }
        return [parent, ...graph.nodes.filter((node) => childIds.has(node.id))];
    }

    function visibleEdges(visible) {
        const ids = new Set(visible.map((node) => node.id));
        return graph.edges.filter((edge) => ids.has(edge.source) && ids.has(edge.target));
    }

    function edgePath(source, target) {
        const x1 = Number(source.position?.x ?? 80) + 110;
        const y1 = Number(source.position?.y ?? 80) + 42;
        const x2 = Number(target.position?.x ?? 340) + 110;
        const y2 = Number(target.position?.y ?? 180) + 42;
        const middle = (x1 + x2) / 2;
        return `M ${x1} ${y1} C ${middle} ${y1}, ${middle} ${y2}, ${x2} ${y2}`;
    }

    function renderEdges(visible) {
        const svg = el('edgeLayer');
        svg.replaceChildren();
        visibleEdges(visible).forEach((edge) => {
            const source = byId(edge.source);
            const target = byId(edge.target);
            if (!source || !target) return;
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', edgePath(source, target));
            path.setAttribute('fill', 'none');
            path.setAttribute('stroke', edge.type === 'CONTAINS' ? '#94a3b8' : '#2563eb');
            path.setAttribute('stroke-width', edge.type === 'CONTAINS' ? '2' : '2.5');
            if (['REPORTS_TO', 'ESCALATES_TO', 'TRANSFER_ROUTE'].includes(edge.type)) {
                path.setAttribute('stroke-dasharray', edge.type === 'TRANSFER_ROUTE' ? '3 5' : '7 5');
            }
            svg.appendChild(path);
        });
    }

    function defaultNodeColor(node) {
        const palette = {
            company: '#1d4ed8',
            headquarters: '#1e40af',
            branch: '#2563eb',
            retail_store: '#0369a1',
            warehouse: '#475569',
            department: '#0f766e',
            sub_department: '#0d9488',
            cost_center: '#64748b',
            role: '#334155',
            employee: '#1d4ed8',
            user: '#475569',
        };
        const color = dataOf(node).color;
        return typeof color === 'string' && /^#[0-9a-f]{6}$/i.test(color) ? color : (palette[node.type] ?? '#475569');
    }

    function selectNode(nodeId, additive = false) {
        selected = additive ? [...selected.filter((id) => id !== nodeId), nodeId].slice(-2) : [nodeId];
        // Do not replace the canvas on a click: doing so cancels the browser's
        // native double-click sequence before openScope can run.
        el('nodeLayer').querySelectorAll('[data-node-id]').forEach((card) => {
            const active = selected.includes(card.dataset.nodeId);
            card.style.borderColor = active ? '#2563eb' : '#e2e8f0';
            card.style.boxShadow = active ? '0 0 0 2px rgba(37,99,235,.15)' : '';
        });
        syncInspector();
    }

    function createNodeElement(node) {
        const card = document.createElement('div');
        card.className = 'absolute w-[220px] cursor-grab select-none rounded-2xl border bg-white p-3 shadow-sm transition hover:shadow-md';
        card.style.left = (Number(node.position?.x ?? 80)) + 'px';
        card.style.top = (Number(node.position?.y ?? 80)) + 'px';
        card.style.borderLeft = '4px solid ' + defaultNodeColor(node);
        card.style.borderColor = selected.includes(node.id) ? '#2563eb' : '#e2e8f0';
        card.dataset.nodeId = node.id;
        if (selected.includes(node.id)) card.style.boxShadow = '0 0 0 2px rgba(37,99,235,.15)';

        const type = document.createElement('div');
        type.className = 'text-[10px] font-semibold uppercase tracking-[.14em] text-blue-700';
        type.textContent = String(node.type).replaceAll('_', ' ');
        const name = document.createElement('div');
        name.className = 'mt-1 text-sm font-semibold text-slate-800';
        name.textContent = labelOf(node);
        const meta = document.createElement('div');
        meta.className = 'mt-1 text-[11px] text-slate-500';
        const code = dataOf(node).code ?? dataOf(node).role_code ?? '';
        meta.textContent = code ? String(code) : 'Select to inspect';
        const menuButton = document.createElement('button');
        menuButton.type = 'button';
        menuButton.className = 'absolute right-2 top-2 z-10 grid h-7 w-7 place-items-center rounded-full text-lg leading-none text-slate-500 hover:bg-slate-100 hover:text-slate-900';
        menuButton.textContent = '⋮';
        menuButton.setAttribute('aria-label', 'More actions for ' + labelOf(node));
        menuButton.title = 'More actions';
        menuButton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            selectNode(node.id);
            const rect = card.getBoundingClientRect();
            openContextMenu(rect.right - 8, rect.bottom, node.id);
        });
        card.append(menuButton, type, name, meta);

        card.addEventListener('click', (event) => {
            event.stopPropagation();
            selectNode(node.id, event.ctrlKey || event.metaKey || selected.length === 1 && selected[0] !== node.id);
        });
        card.addEventListener('dblclick', (event) => {
            event.stopPropagation();
            openScope(node.id);
        });
        card.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            event.stopPropagation();
            selectNode(node.id);
            openContextMenu(event.clientX, event.clientY, node.id);
        });
        card.addEventListener('pointerdown', (event) => {
            if (event.button !== 0 || event.target.closest('button')) return;
            dragState = {
                nodeId: node.id,
                x: event.clientX,
                y: event.clientY,
                left: Number(node.position?.x ?? 80),
                top: Number(node.position?.y ?? 80),
                moved: false,
            };
            card.setPointerCapture(event.pointerId);
        });
        card.addEventListener('pointermove', (event) => {
            if (!dragState || dragState.nodeId !== node.id) return;
            const dx = (event.clientX - dragState.x) / scale;
            const dy = (event.clientY - dragState.y) / scale;
            if (Math.abs(dx) + Math.abs(dy) > 3) dragState.moved = true;
            node.position = { x: Math.max(10, dragState.left + dx), y: Math.max(10, dragState.top + dy) };
            card.style.left = node.position.x + 'px';
            card.style.top = node.position.y + 'px';
        });
        card.addEventListener('pointerup', () => {
            if (dragState?.nodeId === node.id) {
                const moved = dragState.moved;
                dragState = null;
                if (moved) {
                    invalidatePreview();
                    renderEdges(nodesInCurrentLayer());
                }
            }
        });
        return card;
    }

    function renderCanvas() {
        const layer = el('nodeLayer');
        layer.replaceChildren();
        const visible = nodesInCurrentLayer();
        visible.forEach((node) => layer.appendChild(createNodeElement(node)));
        renderEdges(visible);
        renderBreadcrumbs();
    }

    function renderBreadcrumbs() {
        const host = el('breadcrumbs');
        host.replaceChildren();
        const path = [...scopeStack, currentScopeId].filter(Boolean);
        path.forEach((id, index) => {
            const node = byId(id);
            if (!node) return;
            if (index > 0) {
                const divider = document.createElement('span');
                divider.className = 'px-2 text-slate-400';
                divider.textContent = '/';
                host.appendChild(divider);
            }
            const button = document.createElement('button');
            button.className = 'text-sm ' + (index === path.length - 1 ? 'font-semibold text-slate-800' : 'text-blue-700 hover:underline');
            button.textContent = labelOf(node);
            button.addEventListener('click', () => {
                scopeStack = path.slice(0, index);
                currentScopeId = id;
                selected = [];
                syncInspector();
                renderCanvas();
            });
            host.appendChild(button);
        });
        el('backLayer').disabled = scopeStack.length === 0;
    }

    function openScope(nodeId) {
        const node = byId(nodeId);
        if (!node) return;
        scopeStack.push(currentScopeId);
        currentScopeId = nodeId;
        selected = [];
        syncInspector();
        renderCanvas();
        status('Opened ' + labelOf(node) + '.');
    }

    function openContextMenu(x, y, nodeId) {
        const menu = el('nodeContextMenu');
        menu.replaceChildren();
        const node = byId(nodeId);
        const actions = [
            ['Open', () => openScope(nodeId), ['company', 'headquarters', 'branch', 'retail_store', 'warehouse', 'department', 'sub_department', 'role', 'employee'].includes(node?.type)],
            ['Edit node', () => { syncInspector(); el('nodeLabel').focus(); }, true],
            ['Assign / Change User', () => assignUser(nodeId), node?.type === 'employee'],
            ['Edit Permissions', () => editPermissions(nodeId), ['role', 'user'].includes(node?.type)],
            ['Set Approval Limit', () => setApprovalLimit(nodeId), ['role', 'employee'].includes(node?.type)],
            ['User Details', () => userDetails(nodeId), node?.type === 'user'],
            ['Connect selected nodes', connectSelected, selected.length === 2],
            ['Remove from draft', () => removeNodes([nodeId]), true],
        ];
        actions.filter(([, , enabled]) => enabled).forEach(([label, callback]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'block w-full rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100';
            button.textContent = label;
            button.addEventListener('click', () => {
                menu.classList.add('hidden');
                callback();
            });
            menu.appendChild(button);
        });
        menu.style.left = Math.max(8, Math.min(window.innerWidth - 230, x)) + 'px';
        menu.style.top = Math.max(8, Math.min(window.innerHeight - 340, y)) + 'px';
        menu.classList.remove('hidden');
    }

    function syncInspector() {
        const node = byId(selected[selected.length - 1]);
        el('selectedNodeTitle').textContent = node ? labelOf(node) : 'No node selected';
        el('nodeLabel').value = node ? labelOf(node) : '';
        el('nodeCode').value = node ? String(dataOf(node).code ?? dataOf(node).role_code ?? '') : '';
        el('nodeColor').value = node ? defaultNodeColor(node) : '#2563eb';
        el('employeeRecordId').value = node?.type === 'employee' ? String(node.entity_id ?? '') : '';
        el('permissionList').value = node ? JSON.stringify(dataOf(node).permissions ?? [], null, 2) : '[]';
        el('approvalLimit').value = node ? String(dataOf(node).amount_limit ?? '') : '';
        el('roleRemovals').value = node ? JSON.stringify(dataOf(node).role_removals ?? [], null, 2) : '[]';
        el('departmentRemovals').value = node ? JSON.stringify(dataOf(node).department_removals ?? [], null, 2) : '[]';
        el('permissionRemovals').value = node ? JSON.stringify(dataOf(node).permission_removals ?? [], null, 2) : '[]';
        el('branchScope').value = node ? String(dataOf(node).branch_id ?? '') : '';
        el('nodeInspector').classList.toggle('opacity-50', !node);
        el('nodeInspector').querySelectorAll('input,textarea,button').forEach((control) => { control.disabled = !node; });
        el('deleteNode').disabled = !node;
    }

    function applyInspector() {
        const node = byId(selected[selected.length - 1]);
        if (!node) return;
        node.label = el('nodeLabel').value.trim() || node.type;
        const data = dataOf(node);
        const code = el('nodeCode').value.trim();
        if (code) {
            if (node.type === 'role') data.role_code = code.toLowerCase();
            else data.code = code.toUpperCase();
            data.name = node.label;
        }
        data.color = el('nodeColor').value;
        if (el('branchScope').value !== '') data.branch_id = Number(el('branchScope').value);
        else delete data.branch_id;
        if (el('employeeRecordId').value !== '' && node.type === 'employee') node.entity_id = Number(el('employeeRecordId').value);
        try {
            const permissions = JSON.parse(el('permissionList').value || '[]');
            if (!Array.isArray(permissions) || !permissions.every((item) => typeof item === 'string')) throw new Error();
            data.permissions = permissions;
        } catch {
            status('Permissions must be a JSON array of registered permission codes.', 'red');
            return;
        }
        if (el('approvalLimit').value !== '') data.amount_limit = Number(el('approvalLimit').value);
        else delete data.amount_limit;
        for (const [inputId, field] of [
            ['roleRemovals', 'role_removals'],
            ['departmentRemovals', 'department_removals'],
            ['permissionRemovals', 'permission_removals'],
        ]) {
            try {
                const values = JSON.parse(el(inputId).value || '[]');
                if (!Array.isArray(values) || !values.every((value) => typeof value === 'string' || typeof value === 'number')) throw new Error();
                data[field] = values.map(String);
            } catch {
                status(field + ' must be a JSON array of codes or IDs.', 'red');
                return;
            }
        }
        invalidatePreview();
        renderCanvas();
        status('Node details updated in the draft. Save the draft to persist these changes.');
    }

    function defaultChildTypes(parent) {
        if (!parent) return ['headquarters', 'branch', 'retail_store'];
        if (parent.type === 'company') return ['headquarters', 'branch', 'retail_store'];
        if (['headquarters', 'branch', 'retail_store'].includes(parent.type)) return ['warehouse', 'department', 'cost_center'];
        if (['department', 'sub_department'].includes(parent.type)) return ['sub_department', 'role', 'employee'];
        if (parent.type === 'role') return ['employee'];
        return [];
    }

    function nextCode(prefix) {
        const count = graph.nodes.filter((node) => {
            const value = String(dataOf(node).code ?? dataOf(node).role_code ?? '');
            return value.startsWith(prefix);
        }).length + 1;
        return prefix + '-' + String(count).padStart(3, '0');
    }

    function addNode(type) {
        const parent = byId(currentScopeId);
        const labelDefaults = {
            headquarters: 'Headquarters',
            branch: 'New Branch',
            retail_store: 'New Retail Store',
            warehouse: 'New Warehouse',
            department: 'New Department',
            sub_department: 'New Sub-department',
            cost_center: 'New Cost Centre',
            role: 'New Role',
            employee: 'Employee',
        };
        const label = window.prompt('Name for the new ' + String(type).replaceAll('_', ' ') + ':', labelDefaults[type] ?? 'New Node');
        if (!label) return;
        const prefixes = { headquarters: 'HQ', branch: 'BR', retail_store: 'STORE', warehouse: 'WH', department: 'DEPT', sub_department: 'SUB', cost_center: 'CC', role: 'ROLE' };
        const node = {
            id: idFor(type),
            type,
            label: label.trim(),
            position: { x: 100 + (graph.nodes.length % 4) * 270, y: 170 + Math.floor(graph.nodes.length / 4) * 150 },
            data: {},
        };
        if (prefixes[type]) {
            const code = window.prompt('Stable code:', type === 'headquarters' ? 'HQ' : nextCode(prefixes[type]));
            if (!code) return;
            node.data.code = code.trim().toUpperCase();
            node.data.name = node.label;
        }
        if (type === 'role') {
            node.data.role_code = (node.data.code ?? nextCode('ROLE')).toLowerCase().replaceAll('-', '_');
            node.data.permissions = [];
        }
        if (type === 'employee') {
            const entityId = window.prompt('Existing HR employee record ID (leave blank to link later):', '');
            if (entityId && /^\d+$/.test(entityId)) node.entity_id = Number(entityId);
        }
        graph.nodes.push(node);
        invalidatePreview();
        if (parent && ['headquarters', 'branch', 'retail_store', 'warehouse', 'department', 'sub_department', 'cost_center', 'role'].includes(type)) {
            graph.edges.push({ id: idFor('edge'), source: parent.id, target: node.id, type: 'CONTAINS' });
        } else if (parent && type === 'employee' && ['department', 'sub_department'].includes(parent.type)) {
            graph.edges.push({ id: idFor('edge'), source: node.id, target: parent.id, type: 'ASSIGNED_TO', data: { is_primary: true } });
        } else if (parent && type === 'employee' && parent.type === 'role') {
            graph.edges.push({ id: idFor('edge'), source: node.id, target: parent.id, type: 'ASSIGNED_TO', data: { is_primary: false } });
        }
        selectNode(node.id);
        status('Added ' + node.label + ' to the draft.');
    }

    function connectSelected() {
        if (selected.length !== 2) {
            status('Select two nodes, then connect them.', 'red');
            return;
        }
        const type = el('edgeType').value;
        const source = byId(selected[0]);
        const target = byId(selected[1]);
        if (!source || !target) return;
        const data = {};
        if (type === 'APPROVAL_ROUTE') {
            data.module_key = el('approvalModule').value.trim();
            data.submodule_key = el('approvalSubmodule').value.trim();
            data.action_key = el('approvalAction').value;
            data.stage_order = Number(el('approvalStageOrder').value || 1);
            if (el('approvalLimit').value) data.amount_limit = Number(el('approvalLimit').value);
            data.currency = 'PGK';
        }
        if (type === 'TRANSFER_ROUTE') data.estimated_days = Math.max(0, Number(el('estimatedTransferDays').value || 0));
        if (type === 'ASSIGNED_TO') data.is_primary = el('primaryRoleAssignment').checked;
        if (type === 'ESCALATES_TO') {
            data.module_key = el('approvalModule').value.trim() || undefined;
            data.submodule_key = el('approvalSubmodule').value.trim() || undefined;
            data.action_key = el('approvalAction').value || undefined;
            data.after_minutes = Number(el('escalationDelay').value || 0);
        }
        graph.edges.push({ id: idFor('edge'), source: source.id, target: target.id, type, data });
        invalidatePreview();
        selectNode(target.id);
        status(type.replaceAll('_', ' ') + ' relationship added to the draft.');
    }

    function removeNodes(nodeIds) {
        const removing = new Set(nodeIds);
        graph.nodes = graph.nodes.filter((node) => !removing.has(node.id));
        graph.edges = graph.edges.filter((edge) => !removing.has(edge.source) && !removing.has(edge.target));
        if (removing.has(currentScopeId)) {
            currentScopeId = graph.nodes.find((node) => node.type === 'company')?.id ?? null;
            scopeStack = [];
        }
        selected = [];
        invalidatePreview();
        syncInspector();
        renderCanvas();
        status('Node removed from the draft only. Existing ERP records are not deleted; preview their dependency and deactivation/reassignment proposal before publishing.');
    }

    function assignUser(nodeId) {
        const employee = byId(nodeId);
        if (!employee) return;
        const id = window.prompt('Existing linked user ID:');
        if (!id || !/^\d+$/.test(id)) return;
        const userNode = graph.nodes.find((node) => node.type === 'user' && Number(node.entity_id ?? node.data?.user_id) === Number(id));
        const target = userNode ?? { id: idFor('user'), type: 'user', entity_id: Number(id), label: 'User ' + id, data: { user_id: Number(id) } };
        if (!userNode) graph.nodes.push(target);
        graph.edges.push({ id: idFor('edge'), source: employee.id, target: target.id, type: 'ASSIGNED_TO' });
        invalidatePreview();
        renderCanvas();
        status('Employee-to-user link added. The user must already belong to the active company.');
    }

    function editPermissions(nodeId) {
        const node = byId(nodeId);
        if (!node) return;
        const raw = window.prompt('Enter a JSON array of registered permissions:', JSON.stringify(dataOf(node).permissions ?? [], null, 2));
        if (raw === null) return;
        try {
            const permissions = JSON.parse(raw);
            if (!Array.isArray(permissions) || !permissions.every((item) => typeof item === 'string')) throw new Error();
            dataOf(node).permissions = permissions;
            invalidatePreview();
            syncInspector();
            status('Permission list updated in the draft. The compiler will reject unknown or protected grants.');
        } catch {
            status('Invalid permissions JSON. Use an array of permission-code strings.', 'red');
        }
    }

    function setApprovalLimit(nodeId) {
        const node = byId(nodeId);
        if (!node) return;
        const raw = window.prompt('Maximum approval amount in PGK:', String(dataOf(node).amount_limit ?? ''));
        if (raw === null) return;
        const amount = Number(raw);
        if (!Number.isFinite(amount) || amount < 0) {
            status('Approval limit must be a non-negative amount.', 'red');
            return;
        }
        dataOf(node).amount_limit = amount;
        invalidatePreview();
        syncInspector();
        status('Approval limit stored on the node. Connect it with an APPROVAL_ROUTE to select its module/action scope.');
    }

    function userDetails(nodeId) {
        const node = byId(nodeId);
        if (!node) return;
        window.alert('User reference: ' + String(node.entity_id ?? dataOf(node).user_id ?? 'Not linked') + '\n' + labelOf(node));
    }

    async function getJson(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(body.message || 'Unable to load architecture history.');
        return body;
    }

    async function loadVersionHistory() {
        const host = el('versionHistory');
        host.replaceChildren();
        try {
            const result = await getJson(config.versionsUrl);
            const versions = result.versions ?? [];
            if (versions.length === 0) {
                host.textContent = 'No published versions yet.';
                return;
            }
            versions.forEach((version) => {
                const card = document.createElement('div');
                card.className = 'rounded-xl bg-slate-50 p-3';
                const title = document.createElement('div');
                title.className = 'font-semibold text-slate-800';
                title.textContent = 'Version ' + version.version_number;
                const date = document.createElement('div');
                date.className = 'mt-1 text-slate-500';
                date.textContent = version.published_at ? new Date(version.published_at).toLocaleString() : 'Publication date unavailable';
                const actions = document.createElement('div');
                actions.className = 'mt-2 flex flex-wrap gap-2';
                const diff = document.createElement('button');
                diff.type = 'button';
                diff.className = 'rounded-full bg-white px-3 py-1.5 font-semibold text-blue-700';
                diff.textContent = 'Compare to current';
                diff.addEventListener('click', () => showVersionDiff(version.id));
                const restore = document.createElement('button');
                restore.type = 'button';
                restore.className = 'rounded-full bg-white px-3 py-1.5 font-semibold text-slate-700';
                restore.textContent = 'Restore as new version';
                restore.addEventListener('click', () => restoreVersion(version.id));
                actions.append(diff, restore);
                card.append(title, date, actions);
                host.appendChild(card);
            });
        } catch (error) {
            host.textContent = error.message;
        }
    }

    async function showVersionDiff(versionId) {
        const host = el('versionDiff');
        try {
            const result = await getJson(config.versionDiffBaseUrl + '/' + encodeURIComponent(versionId) + '/diff');
            const nodes = result.nodes ?? {};
            const edges = result.edges ?? {};
            host.replaceChildren();
            const heading = document.createElement('div');
            heading.className = 'font-semibold';
            heading.textContent = 'Version ' + result.to_version_number + ' compared with the current published graph';
            const summary = document.createElement('p');
            summary.className = 'mt-2 leading-5 text-slate-600';
            summary.textContent = [
                'Nodes: +' + (nodes.added?.length ?? 0) + ' added, ' + (nodes.removed?.length ?? 0) + ' removed, ' + (nodes.modified?.length ?? 0) + ' modified.',
                'Relationships: +' + (edges.added?.length ?? 0) + ' added, ' + (edges.removed?.length ?? 0) + ' removed, ' + (edges.modified?.length ?? 0) + ' modified.',
            ].join(' ');
            host.append(heading, summary);
            host.classList.remove('hidden');
        } catch (error) {
            host.textContent = error.message;
            host.classList.remove('hidden');
        }
    }

    async function restoreVersion(versionId) {
        try {
            const baseUrl = config.versionRestoreBaseUrl + '/' + encodeURIComponent(versionId);
            const previewResponse = await fetch(baseUrl + '/restore-preview', {
                headers: { Accept: 'application/json' },
            });
            const previewBody = await previewResponse.json().catch(() => ({}));
            if (!previewResponse.ok) {
                throw new Error(previewBody.message ?? Object.values(previewBody.errors ?? {}).flat()[0] ?? 'Unable to preview snapshot restore.');
            }

            const plan = previewBody.plan ?? {};
            const removed = plan.nodes?.removed ?? [];
            const targets = plan.reassignable_targets ?? [];
            const removalDecisions = [];
            for (const item of removed) {
                const available = item.available_actions ?? ['retain'];
                const description = (item.label ?? item.node_id) + ' (' + item.type + ')';
                const chosen = window.prompt(
                    'The restored snapshot omits ' + description + '. Dependencies: ' +
                    Object.entries(item.dependencies ?? {}).map(([key, count]) => key + ' ' + count).join(', ') +
                    '. Choose one action: ' + available.join(', ') + '.',
                    available[0]
                );
                if (chosen === null) return;
                const action = chosen.trim().toLowerCase();
                if (!available.includes(action)) {
                    throw new Error('Invalid restore decision for ' + item.node_id + '. Choose: ' + available.join(', ') + '.');
                }
                const decision = { node_id: item.node_id, action };
                if (action === 'reassign') {
                    const compatible = targets.filter((target) => target.type === item.type);
                    const choices = compatible.map((target) => target.id + ' — ' + labelOf(target));
                    const targetNodeId = window.prompt(
                        'Enter the replacement node ID for ' + item.node_id + ':\n' + choices.join('\n'),
                        compatible[0]?.id ?? ''
                    );
                    if (targetNodeId === null) return;
                    if (!compatible.some((target) => target.id === targetNodeId.trim())) {
                        throw new Error('Choose a valid active replacement node of the same ERP type.');
                    }
                    decision.target_node_id = targetNodeId.trim();
                }
                removalDecisions.push(decision);
            }

            if (!window.confirm('Restore this snapshot as a new published version? Each removed ERP record will use the approved retain/reassign/deactivate decision. Historical records will not be hard-deleted.')) return;
            await post(baseUrl + '/restore', { confirmed: true, removal_decisions: removalDecisions });
            status('Architecture restored as a new immutable version. Reloading the editor…', 'green');
            window.location.reload();
        } catch (error) {
            status(error.message, 'red');
        }
    }

    async function saveDraft() {
        try {
            const saved = await post(config.saveUrl, { revision, graph });
            revision = Number(saved.revision ?? revision + 1);
            lastPreview = null;
            status('Draft saved at revision ' + revision + '.', 'green');
        } catch (error) {
            status(error.message, 'red');
        }
    }

    function showValidation(validation) {
        const host = el('validationResults');
        host.replaceChildren();
        const items = [
            ...(validation.errors ?? []).map((item) => ({ ...item, kind: 'error' })),
            ...(validation.warnings ?? []).map((item) => ({ ...item, kind: 'warning' })),
        ];
        if (items.length === 0) {
            const p = document.createElement('p');
            p.className = 'text-sm text-blue-700';
            p.textContent = 'No graph validation errors or warnings.';
            host.appendChild(p);
            return;
        }
        items.forEach((item) => {
            const p = document.createElement('p');
            p.className = 'rounded-xl p-3 text-xs ' + (item.kind === 'error' ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-800');
            p.textContent = item.message ?? item.code ?? 'Validation finding';
            host.appendChild(p);
        });
    }

    async function validateGraph() {
        try {
            const result = await post(config.validateUrl, { graph });
            showValidation(result);
            status(result.valid ? 'Graph validation passed.' : 'Graph contains publish-blocking errors.', result.valid ? 'green' : 'red');
            return result;
        } catch (error) {
            status(error.message, 'red');
            return null;
        }
    }

    function renderPlan(plan) {
        const host = el('provisioningPlan');
        host.replaceChildren();
        removalDecisions = new Map();
        const summaries = [
            ['New nodes', plan.nodes?.added ?? []],
            ['Modified nodes', plan.nodes?.modified ?? []],
            ['Removed provisioned records', plan.nodes?.removed ?? []],
        ];
        summaries.forEach(([title, items]) => {
            const section = document.createElement('section');
            section.className = 'space-y-2';
            const heading = document.createElement('h3');
            heading.className = 'text-xs font-semibold uppercase tracking-wide text-slate-500';
            heading.textContent = title + ' (' + items.length + ')';
            section.appendChild(heading);
            items.forEach((item) => {
                const card = document.createElement('div');
                card.className = 'rounded-xl bg-slate-50 p-3 text-xs text-slate-700';
                const titleText = document.createElement('div');
                titleText.className = 'font-semibold';
                titleText.textContent = item.label ?? item.node_id;
                card.appendChild(titleText);
                if (item.dependencies) {
                    const details = document.createElement('div');
                    details.className = 'mt-1 text-slate-500';
                    details.textContent = Object.entries(item.dependencies).map(([key, count]) => key + ': ' + count).join(' · ') || 'No known live dependencies';
                    card.appendChild(details);
                    const controls = document.createElement('div');
                    controls.className = 'mt-3 grid gap-2';
                    const action = document.createElement('select');
                    action.className = 'w-full rounded-lg bg-white px-3 py-2 text-xs';
                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = 'Choose required action';
                    action.appendChild(placeholder);
                    (item.available_actions ?? []).forEach((choice) => {
                        const option = document.createElement('option');
                        option.value = choice;
                        option.textContent = choice === 'retain' ? 'Retain existing ERP record' : choice === 'reassign' ? 'Reassign current structural references' : 'Deactivate record (no dependencies)';
                        action.appendChild(option);
                    });
                    action.addEventListener('change', () => {
                        const decision = { node_id: item.node_id, action: action.value };
                        if (!action.value) {
                            removalDecisions.delete(item.node_id);
                        } else if (action.value === 'reassign') {
                            targetSelect.classList.remove('hidden');
                        } else {
                            targetSelect.classList.add('hidden');
                            removalDecisions.set(item.node_id, decision);
                        }
                    });
                    const targetSelect = document.createElement('select');
                    targetSelect.className = 'hidden w-full rounded-lg bg-white px-3 py-2 text-xs';
                    const targetPlaceholder = document.createElement('option');
                    targetPlaceholder.value = '';
                    targetPlaceholder.textContent = 'Select replacement node';
                    targetSelect.appendChild(targetPlaceholder);
                    const matching = (plan.reassignable_targets ?? []).filter((node) => {
                        const sourceNodeType = item.type;
                        const sourceFamily = ['branch', 'headquarters', 'retail_store'].includes(sourceNodeType) ? 'branches' : sourceNodeType === 'sub_department' ? 'company_departments' : sourceNodeType;
                        const targetFamily = ['branch', 'headquarters', 'retail_store'].includes(node.type) ? 'branches' : node.type === 'sub_department' ? 'company_departments' : node.type;
                        return sourceFamily === targetFamily && node.id !== item.node_id;
                    });
                    matching.forEach((node) => {
                        const option = document.createElement('option');
                        option.value = node.id;
                        option.textContent = labelOf(node) + ' · ' + (node.data?.code ?? node.data?.role_code ?? node.id);
                        targetSelect.appendChild(option);
                    });
                    targetSelect.addEventListener('change', () => {
                        if (!targetSelect.value) {
                            removalDecisions.delete(item.node_id);
                        } else {
                            removalDecisions.set(item.node_id, { node_id: item.node_id, action: 'reassign', target_node_id: targetSelect.value });
                        }
                    });
                    controls.append(action, targetSelect);
                    card.appendChild(controls);
                }
                section.appendChild(card);
            });
            host.appendChild(section);
        });
        if ((plan.nodes?.removed ?? []).length === 0) {
            const p = document.createElement('p');
            p.className = 'text-sm text-blue-700';
            p.textContent = 'No provisioned ERP records are removed by this graph change.';
            host.appendChild(p);
        }
        el('publishGraph').disabled = false;
        el('publishGraph').classList.remove('opacity-50');
    }

    async function previewGraph() {
        try {
            const result = await post(config.previewUrl, { graph });
            lastPreview = result;
            showValidation(result.validation ?? {});
            renderPlan(result.plan ?? {});
            if (!result.validation?.valid) {
                status('Preview found graph validation errors. Resolve them before publishing.', 'red');
                return result;
            }
            status('Provisioning preview ready. Review every removed-record decision before publishing.', 'green');
            return result;
        } catch (error) {
            status(error.message, 'red');
            return null;
        }
    }

    async function publishGraph() {
        if (!lastPreview || !lastPreview.validation?.valid) {
            const preview = await previewGraph();
            if (!preview || !preview.validation?.valid) return;
        }
        const removed = lastPreview?.plan?.nodes?.removed ?? [];
        const decisions = removed.map((item) => removalDecisions.get(item.node_id)).filter(Boolean);
        if (decisions.length !== removed.length) {
            status('Choose an explicit action for every removed ERP record before publishing.', 'red');
            return;
        }
        if (!window.confirm('Publish this validated organization architecture? Existing ERP records will never be hard-deleted.')) return;
        try {
            const result = await post(config.publishUrl, { revision, graph, confirmed: true, removal_decisions: decisions });
            lastPreview = null;
            removalDecisions = new Map();
            status('Architecture published as version ' + result.version_number + '.', 'green');
        } catch (error) {
            status(error.message, 'red');
            await previewGraph();
        }
    }

    function openTransferDialog() {
        const source = el('transferSource');
        const destination = el('transferDestination');
        source.replaceChildren();
        destination.replaceChildren();
        const warehouses = graph.nodes.filter((node) => node.type === 'warehouse');
        warehouses.forEach((node) => {
            [source, destination].forEach((select) => {
                const option = document.createElement('option');
                option.value = node.id;
                option.textContent = labelOf(node) + ' · ' + (node.data?.code ?? node.id);
                select.appendChild(option);
            });
        });
        if (warehouses.length < 2) {
            status('Add or link at least two warehouses before creating a branch transfer route.', 'red');
            return;
        }
        el('transferDialog').showModal();
    }

    function createTransferShortcut(event) {
        event.preventDefault();
        const source = el('transferSource').value;
        const destination = el('transferDestination').value;
        if (!source || !destination || source === destination) {
            status('Select two different warehouses for the transfer route.', 'red');
            return;
        }
        graph.edges.push({
            id: idFor('transfer-route'),
            source,
            target: destination,
            type: 'TRANSFER_ROUTE',
            data: { estimated_days: Math.max(0, Number(el('transferDays').value || 0)) },
        });
        el('transferDialog').close();
        invalidatePreview();
        renderCanvas();
        status('Warehouse transfer route added. The branch-to-branch shortcut explicitly selected both warehouses.');
    }

    function bind() {
        el('addNode').addEventListener('click', () => {
            const parent = byId(currentScopeId);
            const types = defaultChildTypes(parent);
            const chosen = window.prompt('Add node type: ' + types.join(', '), types[0] ?? '');
            if (chosen && types.includes(chosen)) addNode(chosen);
        });
        el('saveDraft').addEventListener('click', saveDraft);
        el('validateGraph').addEventListener('click', validateGraph);
        el('previewGraph').addEventListener('click', previewGraph);
        el('loadVersions').addEventListener('click', loadVersionHistory);
        el('publishGraph').addEventListener('click', publishGraph);
        el('connectNodes').addEventListener('click', connectSelected);
        el('deleteNode').addEventListener('click', () => removeNodes(selected));
        el('transferShortcut').addEventListener('click', openTransferDialog);
        el('transferForm').addEventListener('submit', createTransferShortcut);
        el('backLayer').addEventListener('click', () => {
            if (!scopeStack.length) return;
            currentScopeId = scopeStack.pop();
            selected = [];
            syncInspector();
            renderCanvas();
        });
        el('zoomIn').addEventListener('click', () => {
            scale = Math.min(1.5, scale + 0.1);
            el('canvasStage').style.transform = 'scale(' + scale + ')';
        });
        el('zoomOut').addEventListener('click', () => {
            scale = Math.max(0.5, scale - 0.1);
            el('canvasStage').style.transform = 'scale(' + scale + ')';
        });
        el('fitGraph').addEventListener('click', () => {
            scale = 0.85;
            el('canvasStage').style.transform = 'scale(.85)';
            el('canvasViewport').scrollTo(0, 0);
        });
        ['nodeLabel', 'nodeCode', 'nodeColor', 'employeeRecordId', 'permissionList', 'approvalLimit', 'branchScope', 'roleRemovals', 'departmentRemovals', 'permissionRemovals'].forEach((id) => {
            el(id).addEventListener('change', applyInspector);
        });
        el('edgeType').addEventListener('change', () => {
            el('approvalEdgeFields').classList.toggle('hidden', el('edgeType').value !== 'APPROVAL_ROUTE');
            el('transferEdgeFields').classList.toggle('hidden', el('edgeType').value !== 'TRANSFER_ROUTE');
            el('escalationEdgeFields').classList.toggle('hidden', el('edgeType').value !== 'ESCALATES_TO');
            el('primaryRoleAssignment').disabled = el('edgeType').value !== 'ASSIGNED_TO';
        });
        el('canvasViewport').addEventListener('click', (event) => {
            if (event.target === el('canvasViewport') || event.target === el('canvasStage') || event.target === el('nodeLayer')) {
                selected = [];
                syncInspector();
                renderCanvas();
                el('nodeContextMenu').classList.add('hidden');
            }
        });
        document.addEventListener('click', (event) => {
            if (!event.target.closest('#nodeContextMenu')) el('nodeContextMenu').classList.add('hidden');
        });
        el('publishGraph').disabled = true;
        el('publishGraph').classList.add('opacity-50');
    }

    bind();
    syncInspector();
    renderCanvas();
    loadVersionHistory();
}
