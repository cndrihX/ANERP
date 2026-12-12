<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Organization Architecture · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8">
<main class="mx-auto max-w-7xl space-y-5">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm">
<div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← ANERP workspace</a><h1 class="mt-2 text-2xl font-bold">Organization Architecture</h1><p class="text-sm text-slate-500">{{ $company->name }} · Visual organization builder · Draft revision {{ $architecture['revision'] }}</p></div>
<div class="flex flex-wrap gap-2"><button id="addDepartment" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold">+ Department</button><button id="addCostCenter" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold">+ Cost centre</button><button id="saveDraft" class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold">Save draft</button><button id="validateGraph" class="rounded-full bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700">Validate</button><button id="publishGraph" class="rounded-full bg-blue-600 px-5 py-2 text-sm font-semibold text-white">Publish / Apply</button></div>
</header>
<div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_300px]">
<section class="overflow-hidden rounded-3xl bg-white shadow-sm">
<div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4"><div><h2 class="font-semibold">Organization canvas</h2><p class="text-xs text-slate-500">Drag nodes to arrange them. Select two nodes and connect them using the inspector.</p></div><div class="flex gap-2"><button id="zoomOut" class="rounded-full bg-slate-100 px-3 py-1">−</button><button id="zoomIn" class="rounded-full bg-slate-100 px-3 py-1">+</button><button id="fitGraph" class="rounded-full bg-slate-100 px-3 py-1 text-xs">Fit</button></div></div>
<div id="canvasViewport" class="relative h-[680px] overflow-auto bg-slate-50" style="background-image:radial-gradient(#cbd5e1 1px,transparent 1px);background-size:20px 20px">
<div id="canvasStage" class="relative min-h-[1000px] min-w-[1400px] origin-top-left" style="transform:scale(1)">
<svg id="edgeLayer" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible"></svg><div id="nodeLayer" class="absolute inset-0"></div>
</div></div>
<div id="statusPanel" class="border-t border-slate-100 p-4 text-sm text-slate-600">Draft loaded. No changes have been published.</div>
</section>
<aside class="space-y-4">
<section class="rounded-3xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Selected node</h2><p class="mt-1 text-xs text-slate-500">Edit the selected node's label and stable code.</p>
<label class="mt-4 block text-xs font-semibold text-slate-600">Label<input id="nodeLabel" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm"></label>
<label class="mt-3 block text-xs font-semibold text-slate-600">Code<input id="nodeCode" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm"></label>
<label class="mt-3 block text-xs font-semibold text-slate-600">Relationship type<select id="edgeType" class="mt-1 w-full rounded-xl bg-slate-100 px-3 py-2 text-sm"><option>CONTAINS</option><option>REPORTS_TO</option><option>ESCALATES_TO</option><option>APPROVAL_ROUTE</option><option>TRANSFER_ROUTE</option><option>ASSIGNED_TO</option></select></label>
<button id="connectNodes" class="mt-3 w-full rounded-full bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Connect selected nodes</button><button id="deleteNode" class="mt-2 w-full rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700">Remove from draft</button>
</section>
<section class="rounded-3xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Validation results</h2><div id="validationResults" class="mt-3 space-y-2 text-sm text-slate-600">Run Validate to check the graph.</div></section>
<section class="rounded-3xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Publishing safeguards</h2><ul class="mt-2 list-disc space-y-2 pl-5 text-xs leading-5 text-slate-600"><li>Draft edits do not change ERP records.</li><li>Only authorized company-wide administrators can publish.</li><li>Published snapshots are immutable and versioned.</li><li>Employee, login and role records are never deleted by graph removal.</li><li>Changes to existing roles, users, branches and warehouses are deferred for explicit mapping/preview.</li></ul></section>
</aside></div>
</main>
<script>
const csrf=document.querySelector('meta[name="csrf-token"]').content;
let graph=@json($architecture['graph']), revision={{ (int)$architecture['revision'] }}, selected=[], scale=1;
const nodeLayer=document.getElementById('nodeLayer'), edgeLayer=document.getElementById('edgeLayer'), stage=document.getElementById('canvasStage');
const statusPanel=document.getElementById('statusPanel');
const labelOf=n=>n.label||n.data?.name||n.type;
function render(){
 nodeLayer.innerHTML=''; edgeLayer.innerHTML='';
 graph.edges.forEach(e=>{const a=graph.nodes.find(n=>n.id===e.source),b=graph.nodes.find(n=>n.id===e.target);if(!a||!b)return;const ax=(a.position?.x||0)+105,ay=(a.position?.y||0)+42,bx=(b.position?.x||0)+105,by=(b.position?.y||0)+42;const line=document.createElementNS('http://www.w3.org/2000/svg','path');line.setAttribute('d',`M ${ax} ${ay} C ${(ax+bx)/2} ${ay}, ${(ax+bx)/2} ${by}, ${bx} ${by}`);line.setAttribute('fill','none');line.setAttribute('stroke',e.type==='CONTAINS'?'#94a3b8':'#2563eb');line.setAttribute('stroke-width','2');if(e.type!=='CONTAINS')line.setAttribute('stroke-dasharray','6 5');edgeLayer.appendChild(line);});
 graph.nodes.forEach(n=>{const el=document.createElement('div');el.className='absolute w-[210px] cursor-move rounded-2xl border bg-white p-3 shadow-sm '+(selected.includes(n.id)?'border-blue-500 ring-2 ring-blue-100':'border-slate-200');el.style.left=(n.position?.x||80)+'px';el.style.top=(n.position?.y||80)+'px';el.dataset.id=n.id;
 const kind=document.createElement('div');kind.className='text-[10px] font-semibold uppercase tracking-wide text-blue-600';kind.textContent=n.type.replace('_',' ');
 const title=document.createElement('div');title.className='mt-1 text-sm font-semibold text-slate-800';title.textContent=labelOf(n);
 const code=document.createElement('div');code.className='mt-1 text-[11px] text-slate-500';code.textContent=n.data?.code||n.code||'Select to inspect';
 el.append(kind,title,code);el.addEventListener('click',e=>{e.stopPropagation();selected=selected.includes(n.id)?selected.filter(x=>x!==n.id):[...selected,n.id].slice(-2);syncInspector();render();});makeDraggable(el,n);nodeLayer.appendChild(el);});
}
function makeDraggable(el,node){let start=null;el.addEventListener('pointerdown',e=>{if(e.button!==0)return;start={x:e.clientX,y:e.clientY,nx:node.position?.x||0,ny:node.position?.y||0};el.setPointerCapture(e.pointerId);});el.addEventListener('pointermove',e=>{if(!start)return;node.position={x:Math.max(0,start.nx+(e.clientX-start.x)/scale),y:Math.max(0,start.ny+(e.clientY-start.y)/scale)};el.style.left=node.position.x+'px';el.style.top=node.position.y+'px';});el.addEventListener('pointerup',()=>{if(start){start=null;renderEdgesOnly();}});}
function renderEdgesOnly(){const saved=selected;render();selected=saved;syncInspector();}
function syncInspector(){const n=graph.nodes.find(x=>x.id===selected[selected.length-1]);document.getElementById('nodeLabel').value=n?labelOf(n):'';document.getElementById('nodeCode').value=n?(n.data?.code||n.code||''):'';}
function addNode(type){const id=type+'-'+crypto.randomUUID();const n={id,type,label:type.replace('_',' ').replace(/\b\w/g,x=>x.toUpperCase()),position:{x:180+graph.nodes.length%4*250,y:180+Math.floor(graph.nodes.length/4)*140},data:{}};if(type==='department'||type==='sub_department'||type==='cost_center'){n.data.code=type.toUpperCase().replace('_','').slice(0,5)+'-'+String(graph.nodes.length).padStart(3,'0');n.data.name=n.label;}graph.nodes.push(n);selected=[id];syncInspector();render();}
async function post(url,payload){const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},body:JSON.stringify(payload)});const data=await r.json();if(!r.ok)throw new Error(data.message||data.errors?.graph?.[0]||'Request failed');return data;}
document.getElementById('nodeLabel').addEventListener('change',e=>{const n=graph.nodes.find(x=>x.id===selected[selected.length-1]);if(n){n.label=e.target.value;if(n.data)n.data.name=e.target.value;render();}});
document.getElementById('nodeCode').addEventListener('change',e=>{const n=graph.nodes.find(x=>x.id===selected[selected.length-1]);if(n){n.data=n.data||{};n.data.code=e.target.value;n.code=e.target.value;render();}});
document.getElementById('addDepartment').onclick=()=>addNode('department');document.getElementById('addCostCenter').onclick=()=>addNode('cost_center');
document.getElementById('connectNodes').onclick=()=>{if(selected.length!==2){alert('Select two nodes first.');return;}graph.edges.push({id:'edge-'+crypto.randomUUID(),source:selected[0],target:selected[1],type:document.getElementById('edgeType').value});render();};
document.getElementById('deleteNode').onclick=()=>{if(!selected.length)return;graph.nodes=graph.nodes.filter(n=>!selected.includes(n.id));graph.edges=graph.edges.filter(e=>!selected.includes(e.source)&&!selected.includes(e.target));selected=[];syncInspector();render();};
document.getElementById('saveDraft').onclick=async()=>{try{const d=await post(@json(route('company.organization-architecture.save')),{revision,graph});revision=d.revision;statusPanel.textContent='Draft saved. Revision '+revision+'.';}catch(e){statusPanel.textContent=e.message;}};
document.getElementById('validateGraph').onclick=async()=>{try{const d=await post(@json(route('company.organization-architecture.validate')),{graph});const box=document.getElementById('validationResults');box.innerHTML='';(d.errors||[]).concat(d.warnings||[]).forEach(x=>{const p=document.createElement('p');p.className='rounded-xl '+(d.errors.includes(x)?'bg-red-50 text-red-700':'bg-amber-50 text-amber-800')+' p-2 text-xs';p.textContent=x.message;box.appendChild(p);});if(!box.childNodes.length)box.textContent='No validation issues found.';statusPanel.textContent=d.valid?'Graph is valid.':'Graph has validation errors.';}catch(e){statusPanel.textContent=e.message;}};
document.getElementById('publishGraph').onclick=async()=>{if(!confirm('Publish this organization architecture? This applies supported department and cost-centre changes and creates an immutable version snapshot.'))return;try{const d=await post(@json(route('company.organization-architecture.publish')),{revision,graph,confirmed:true});statusPanel.textContent='Published version '+d.version_number+'.';alert('Architecture published as version '+d.version_number+'.');}catch(e){statusPanel.textContent=e.message;}};
document.getElementById('zoomIn').onclick=()=>{scale=Math.min(1.5,scale+.1);stage.style.transform='scale('+scale+')';};document.getElementById('zoomOut').onclick=()=>{scale=Math.max(.5,scale-.1);stage.style.transform='scale('+scale+')';};document.getElementById('fitGraph').onclick=()=>{scale=.85;stage.style.transform='scale(.85)';document.getElementById('canvasViewport').scrollTo(0,0);};
render();syncInspector();
</script></body></html>
