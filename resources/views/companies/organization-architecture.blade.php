<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Organization Architecture · ANERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
<div data-org-architecture class="min-h-screen p-3 md:p-6">
    <main class="mx-auto max-w-[1700px] space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-white p-5 shadow-sm md:p-6">
            <div class="min-w-[240px]">
                <a href="{{ route('dashboard') }}" class="text-sm font-medium text-blue-700 hover:underline">← ANERP workspace</a>
                <h1 class="mt-2 text-2xl font-bold tracking-tight">Organization Architecture</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $company->name }} · Revision {{ $architecture['revision'] }} · Company structure and provisioning</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button id="addNode" type="button" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">+ Add node</button>
                <button id="transferShortcut" type="button" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">Branch transfer route</button>
                <button id="saveDraft" type="button" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">Save draft</button>
                <button id="validateGraph" type="button" class="rounded-full bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">Validate</button>
                <button id="previewGraph" type="button" class="rounded-full bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">Preview changes</button>
                <button id="publishGraph" type="button" disabled class="rounded-full bg-blue-700 px-5 py-2 text-sm font-semibold text-white shadow-sm disabled:cursor-not-allowed disabled:opacity-50">Publish / Apply</button>
            </div>
        </header>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section class="min-w-0 overflow-hidden rounded-3xl bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <button id="backLayer" type="button" disabled class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 disabled:opacity-40">← Back</button>
                            <nav id="breadcrumbs" aria-label="Organization layer" class="flex min-w-0 flex-wrap items-center"></nav>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">Double-click or open a node to drill down. Right-click / overflow opens node actions. Drag to arrange the structure.</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button id="zoomOut" type="button" class="rounded-full bg-slate-100 px-3 py-1.5 text-sm text-slate-700" aria-label="Zoom out">−</button>
                        <button id="zoomIn" type="button" class="rounded-full bg-slate-100 px-3 py-1.5 text-sm text-slate-700" aria-label="Zoom in">+</button>
                        <button id="fitGraph" type="button" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">Fit</button>
                    </div>
                </div>

                <div id="canvasViewport" class="relative h-[640px] overflow-auto bg-slate-50" style="background-image:radial-gradient(#cbd5e1 1px,transparent 1px);background-size:20px 20px">
                    <div id="canvasStage" class="relative min-h-[1100px] min-w-[1500px] origin-top-left" style="transform:scale(.85)">
                        <svg id="edgeLayer" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible"></svg>
                        <div id="nodeLayer" class="absolute inset-0"></div>
                    </div>
                </div>
                <div id="statusPanel" class="border-t border-slate-100 px-4 py-3 text-sm text-slate-600">Draft loaded. No changes have been published.</div>
            </section>

            <aside class="space-y-4">
                <section id="nodeInspector" class="rounded-3xl bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold">Selected node</h2>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Inspector</span>
                    </div>
                    <p id="selectedNodeTitle" class="mt-1 text-sm text-slate-500">No node selected</p>
                    <div class="mt-4 space-y-3">
                        <label class="block text-xs font-semibold text-slate-600">Label
                            <input id="nodeLabel" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Stable code / role code
                            <input id="nodeCode" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Node colour
                            <input id="nodeColor" type="color" value="#2563eb" class="mt-1 h-9 w-full rounded-lg bg-slate-100 p-1" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Linked HR employee ID
                            <input id="employeeRecordId" inputmode="numeric" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800" placeholder="Existing employee record ID" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Branch scope ID
                            <input id="branchScope" inputmode="numeric" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800" placeholder="Optional company branch ID" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Role / user permissions (JSON array)
                            <textarea id="permissionList" rows="4" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 font-mono text-xs font-normal text-slate-800" disabled>[]</textarea>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Approval amount limit (PGK)
                            <input id="approvalLimit" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800" placeholder="Optional limit" disabled>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Explicit role removals (employee JSON array)
                            <textarea id="roleRemovals" rows="2" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 font-mono text-xs font-normal text-slate-800" disabled>[]</textarea>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Explicit department removals (employee JSON array)
                            <textarea id="departmentRemovals" rows="2" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 font-mono text-xs font-normal text-slate-800" disabled>[]</textarea>
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Explicit permission removals (user JSON array)
                            <textarea id="permissionRemovals" rows="2" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 font-mono text-xs font-normal text-slate-800" disabled>[]</textarea>
                        </label>
                    </div>
                </section>

                <section class="rounded-3xl bg-white p-5 shadow-sm">
                    <h2 class="font-semibold">Connect nodes</h2>
                    <p class="mt-1 text-xs text-slate-500">Select two nodes, then define the relationship. Endpoints are validated before publishing.</p>
                    <label class="mt-3 block text-xs font-semibold text-slate-600">Relationship type
                        <select id="edgeType" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal text-slate-800">
                            <option>CONTAINS</option>
                            <option>ASSIGNED_TO</option>
                            <option>REPORTS_TO</option>
                            <option>ESCALATES_TO</option>
                            <option>APPROVAL_ROUTE</option>
                            <option>TRANSFER_ROUTE</option>
                        </select>
                    </label>
                    <div id="approvalEdgeFields" class="mt-3 hidden space-y-2">
                        <label class="block text-xs font-semibold text-slate-600">Module key
                            <input id="approvalModule" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal" placeholder="finance / payroll / procurement">
                        </label>
                        <label class="block text-xs font-semibold text-slate-600">Submodule key
                            <input id="approvalSubmodule" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal" placeholder="journals / runs / orders">
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block text-xs font-semibold text-slate-600">Action
                                <select id="approvalAction" class="mt-1 w-full rounded-xl bg-slate-100 px-2 py-2 text-xs font-normal">
                                    <option>create</option><option selected>update</option><option>delete</option>
                                </select>
                            </label>
                            <label class="block text-xs font-semibold text-slate-600">Stage order
                                <input id="approvalStageOrder" type="number" min="1" value="1" class="mt-1 w-full rounded-xl bg-slate-100 px-2 py-2 text-xs font-normal">
                            </label>
                        </div>
                    </div>
                    <div id="transferEdgeFields" class="mt-3 hidden">
                        <label class="block text-xs font-semibold text-slate-600">Estimated transfer days
                            <input id="estimatedTransferDays" type="number" min="0" value="0" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal">
                        </label>
                    </div>
                    <div id="escalationEdgeFields" class="mt-3 hidden">
                        <label class="block text-xs font-semibold text-slate-600">Escalation delay (minutes)
                            <input id="escalationDelay" type="number" min="0" value="0" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal">
                        </label>
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-xs text-slate-600">
                        <input id="primaryRoleAssignment" type="checkbox" class="rounded border-slate-300 text-blue-600" disabled>
                        Make assigned role the employee's primary company role
                    </label>
                    <button id="connectNodes" type="button" class="mt-3 w-full rounded-full bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Connect selected nodes</button>
                    <button id="deleteNode" type="button" disabled class="mt-2 w-full rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 disabled:opacity-40">Remove selected node from draft</button>
                </section>

                <section class="rounded-3xl bg-white p-5 shadow-sm">
                    <h2 class="font-semibold">Validation results</h2>
                    <div id="validationResults" class="mt-3 space-y-2 text-sm text-slate-600">Run Validate or Preview changes before publishing.</div>
                </section>

                <section class="rounded-3xl bg-white p-5 shadow-sm">
                    <h2 class="font-semibold">Provisioning preview</h2>
                    <p class="mt-1 text-xs text-slate-500">Removed records require a reviewed retain, reassign or deactivate decision. Historical transactions are preserved.</p>
                    <div id="provisioningPlan" class="mt-3 space-y-4 text-sm text-slate-600">Preview changes to calculate the graph-to-ERP plan.</div>
                </section>

                <section class="rounded-3xl bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold">Version history</h2>
                        <button id="loadVersions" type="button" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">Refresh</button>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Compare immutable published snapshots or restore an earlier graph as a new version.</p>
                    <div id="versionHistory" class="mt-3 space-y-2 text-xs text-slate-600">Loading published versions…</div>
                    <div id="versionDiff" class="mt-3 hidden rounded-xl bg-slate-50 p-3 text-xs text-slate-700"></div>
                </section>

                <section class="rounded-3xl bg-white p-5 shadow-sm">
                    <h2 class="font-semibold">Publishing safeguards</h2>
                    <ul class="mt-2 list-disc space-y-2 pl-5 text-xs leading-5 text-slate-600">
                        <li>Draft edits do not change ERP records.</li>
                        <li>Only authorized company-wide administrators can publish.</li>
                        <li>Published snapshots are immutable and versioned.</li>
                        <li>Removing a node never hard-deletes an ERP record.</li>
                        <li>Branch, role and approval changes are checked before compilation.</li>
                    </ul>
                </section>
            </aside>
        </div>
    </main>
</div>

<div id="nodeContextMenu" class="fixed z-50 hidden w-56 rounded-2xl bg-white p-2 shadow-lg ring-1 ring-slate-200"></div>

<dialog id="transferDialog" class="w-full max-w-md rounded-3xl p-0 shadow-xl backdrop:bg-slate-900/30">
    <form id="transferForm" class="space-y-4 p-6">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">Branch-to-branch transfer route</h2>
            <p class="mt-1 text-sm text-slate-500">Choose the actual source and destination warehouses. The resulting edge is warehouse-to-warehouse.</p>
        </div>
        <label class="block text-xs font-semibold text-slate-600">Source warehouse
            <select id="transferSource" required class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal"></select>
        </label>
        <label class="block text-xs font-semibold text-slate-600">Destination warehouse
            <select id="transferDestination" required class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal"></select>
        </label>
        <label class="block text-xs font-semibold text-slate-600">Estimated days
            <input id="transferDays" type="number" min="0" value="0" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm font-normal">
        </label>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('transferDialog').close()" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
            <button type="submit" class="rounded-full bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Add transfer route</button>
        </div>
    </form>
</dialog>

<script>
window.ANERP_ORG_CONFIG = {
    graph: @json($architecture['graph']),
    revision: @json((int) $architecture['revision']),
    saveUrl: @json(route('company.organization-architecture.save')),
    validateUrl: @json(route('company.organization-architecture.validate')),
    previewUrl: @json(route('company.organization-architecture.preview')),
    publishUrl: @json(route('company.organization-architecture.publish')),
    versionsUrl: @json(route('company.organization-architecture.versions')),
    versionDiffBaseUrl: @json(url('/company/organization-architecture/versions')),
    versionRestoreBaseUrl: @json(url('/company/organization-architecture/versions')),
};
</script>
</body>
</html>
