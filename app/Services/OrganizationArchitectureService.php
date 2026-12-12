<?php

namespace App\Services;

use App\Domain\Organization\OrgGraphValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OrganizationArchitectureService
{
    public function __construct(private readonly OrgGraphValidator $validator) {}

    public function load(int $companyId): array
    {
        $row = DB::table('company_org_architectures')->where('company_id',$companyId)->first();
        if (!$row) {
            $graph = $this->starterGraph($companyId);
            DB::table('company_org_architectures')->insert([
                'company_id'=>$companyId,'draft_graph'=>json_encode($graph,JSON_THROW_ON_ERROR),
                'revision'=>1,'created_at'=>now(),'updated_at'=>now(),
            ]);
            return ['graph'=>$graph,'revision'=>1,'published_version_id'=>null];
        }
        return ['graph'=>is_array($row->draft_graph) ? $row->draft_graph : (json_decode((string)$row->draft_graph,true) ?: []),
            'revision'=>(int)$row->revision,'published_version_id'=>$row->published_version_id];
    }

    public function saveDraft(int $companyId, int $userId, int $revision, array $graph): array
    {
        $validation = $this->validator->validate($companyId,$graph);
        if (!$validation['valid']) throw ValidationException::withMessages(['graph'=>$validation['errors'][0]['message']]);
        $updated = DB::table('company_org_architectures')->where('company_id',$companyId)->where('revision',$revision)->update([
            'draft_graph'=>json_encode($graph,JSON_THROW_ON_ERROR),'revision'=>DB::raw('revision + 1'),
            'updated_by'=>$userId,'updated_at'=>now(),
        ]);
        if (!$updated) throw ValidationException::withMessages(['revision'=>'The architecture changed in another session. Reload before saving.']);
        return $this->load($companyId);
    }

    public function validateGraph(int $companyId, array $graph): array
    {
        return $this->validator->validate($companyId,$graph);
    }

    public function publish(int $companyId, int $userId, int $revision, array $graph): array
    {
        $validation = $this->validator->validate($companyId,$graph);
        if (!$validation['valid']) throw ValidationException::withMessages(['graph'=>$validation['errors'][0]['message']]);

        return DB::transaction(function () use ($companyId,$userId,$revision,$graph,$validation): array {
            $architecture = DB::table('company_org_architectures')->where('company_id',$companyId)->lockForUpdate()->first();
            abort_unless($architecture && (int)$architecture->revision === $revision,409,'The draft changed. Reload and preview again.');
            $manifest = $this->compileEntities($companyId,$userId,$graph);
            $version = (int)DB::table('company_org_architecture_versions')->where('company_id',$companyId)->max('version_number') + 1;
            $versionId = DB::table('company_org_architecture_versions')->insertGetId([
                'company_id'=>$companyId,'version_number'=>$version,'schema_version'=>1,
                'graph_json'=>json_encode($graph,JSON_THROW_ON_ERROR),
                'validation_report'=>json_encode($validation,JSON_THROW_ON_ERROR),
                'compiler_manifest'=>json_encode($manifest,JSON_THROW_ON_ERROR),
                'published_by'=>$userId,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('company_org_architectures')->where('id',$architecture->id)->update([
                'published_version_id'=>$versionId,'updated_by'=>$userId,'updated_at'=>now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id'=>$companyId,'user_id'=>$userId,'event'=>'COMPANY ORGANIZATION ARCHITECTURE PUBLISHED',
                'auditable_type'=>'company_org_architecture_versions','auditable_id'=>$versionId,
                'before_data'=>null,'after_data'=>json_encode(['version'=>$version,'manifest'=>$manifest],JSON_THROW_ON_ERROR),
                'ip_address'=>request()->ip(),'created_at'=>now(),
            ]);
            return ['version_id'=>$versionId,'version_number'=>$version,'manifest'=>$manifest,'validation'=>$validation];
        });
    }

    private function compileEntities(int $companyId, int $userId, array $graph): array
    {
        $manifest = ['created'=>[],'updated'=>[],'unchanged'=>[],'deferred'=>[]];
        $nodeIds = [];
        foreach ($graph['nodes'] as $node) $nodeIds[$node['id']] = $node;
        $orderedNodes = $graph['nodes'];
        $priority = ['branch'=>0,'retail_store'=>0,'warehouse'=>1,'department'=>2,'sub_department'=>2,'cost_center'=>3,'role'=>4];
        $depth = function (string $id, array $seen = []) use (&$depth, $nodeIds, $graph): int {
            if (isset($seen[$id])) return 0;
            $seen[$id] = true;
            foreach ($graph['edges'] as $edge) {
                if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $id) {
                    $parent = $nodeIds[$edge['source']] ?? null;
                    if ($parent && in_array($parent['type'] ?? '', ['department','sub_department'], true)) return 1 + $depth((string)$parent['id'], $seen);
                }
            }
            return 0;
        };
        usort($orderedNodes, static function (array $a, array $b) use ($priority, $depth): int {
            $rank = ($priority[$a['type']] ?? 9) <=> ($priority[$b['type']] ?? 9);
            return $rank !== 0 ? $rank : (($a['type'] === 'department' || $a['type'] === 'sub_department') ? ($depth((string)$a['id']) <=> $depth((string)$b['id'])) : 0);
        });
        foreach ($orderedNodes as $node) {
            $type = $node['type'];
            $data = $node['data'] ?? $node;
            $entityId = $node['entity_id'] ?? null;
            if (in_array($type,['branch','retail_store'],true)) {
                $code=strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name=trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $existing=DB::table('branches')->where('company_id',$companyId)->where('code',$code)->first();
                $values=['name'=>$name,'province'=>$data['province'] ?? null,'district'=>$data['district'] ?? null,
                    'address'=>$data['address'] ?? null,'site_type'=>$type === 'retail_store' ? 'retail_store' : 'branch','is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('branches')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('branches')->insertGetId($values+['company_id'=>$companyId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } elseif ($type === 'warehouse') {
                $code=strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name=trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $branchId=$data['branch_id'] ?? null;
                if (!$branchId) foreach ($graph['edges'] as $edge) {
                    if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $node['id']) {
                        $parent=$nodeIds[$edge['source']] ?? null;
                        if ($parent && in_array($parent['type'],['branch','retail_store'],true)) {
                            $parentCode=strtoupper((string)($parent['data']['code'] ?? $parent['code'] ?? ''));
                            $branchId=DB::table('branches')->where('company_id',$companyId)->where('code',$parentCode)->value('id');
                        }
                    }
                }
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Warehouse {$code} references a branch outside the active company."]);
                }
                $existing=DB::table('warehouses')->where('company_id',$companyId)->where('code',$code)->first();
                $values=['name'=>$name,'branch_id'=>$branchId,'location'=>$data['location'] ?? null,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('warehouses')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('warehouses')->insertGetId($values+['company_id'=>$companyId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } elseif (in_array($type,['department','sub_department'],true)) {
                $code = strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name = trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $parentId = null;
                foreach ($graph['edges'] as $edge) {
                    if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $node['id']) {
                        $parentNode = $nodeIds[$edge['source']] ?? null;
                        if ($parentNode && in_array($parentNode['type'],['department','sub_department'],true)) {
                            $parentCode = strtoupper((string)($parentNode['data']['code'] ?? $parentNode['code'] ?? ''));
                            $parentId = DB::table('company_departments')->where('company_id',$companyId)->where('code',$parentCode)->value('id');
                        }
                    }
                }
                $branchId = $data['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Department {$code} references a branch outside the active company."]);
                }
                if ($parentId !== null && !DB::table('company_departments')->where('company_id',$companyId)->where('id',$parentId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Department {$code} references a parent outside the active company."]);
                }
                $existing = DB::table('company_departments')->where('company_id',$companyId)->where('code',$code)->first();
                $values = ['name'=>$name,'parent_id'=>$parentId,'branch_id'=>$branchId,'description'=>$data['description'] ?? null,'node_color'=>$data['color'] ?? null,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('company_departments')->where('id',$existing->id)->update($values);
                    $entityId = $existing->id; $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$entityId];
                } else {
                    $entityId = DB::table('company_departments')->insertGetId($values + ['company_id'=>$companyId,'created_by'=>$userId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$entityId];
                }
            } elseif ($type === 'cost_center') {
                $code = strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name = trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $branchId = $data['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Cost centre {$code} references a branch outside the active company."]);
                }
                $existing = DB::table('company_cost_centers')->where('company_id',$companyId)->where('code',$code)->first();
                $values = ['name'=>$name,'branch_id'=>$branchId,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('company_cost_centers')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('company_cost_centers')->insertGetId($values+['company_id'=>$companyId,'created_by'=>$userId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } else {
                $manifest['deferred'][]=['type'=>$type,'node'=>$node['id'],'reason'=>'Existing operational entities and protected user/role assignments are linked in a later compiler stage; no existing records were changed.'];
            }
        }
        return $manifest;
    }

    private function starterGraph(int $companyId): array
    {
        $company=DB::table('companies')->where('id',$companyId)->first();
        $nodes=[['id'=>'company-'.$companyId,'type'=>'company','label'=>$company?->name ?? 'Company','position'=>['x'=>360,'y'=>60],'data'=>[]]];
        foreach(DB::table('branches')->where('company_id',$companyId)->where('is_active',true)->get() as $i=>$branch) {
            $nodes[]=['id'=>'branch-'.$branch->id,'type'=>'branch','entity_id'=>$branch->id,'label'=>$branch->name,'position'=>['x'=>100+($i*300),'y'=>230],'data'=>['code'=>$branch->code]];
        }
        $edges=[];
        foreach($nodes as $node) if($node['type']==='branch') $edges[]=['id'=>'edge-'.$node['id'],'source'=>'company-'.$companyId,'target'=>$node['id'],'type'=>'CONTAINS'];
        return ['schema_version'=>1,'nodes'=>$nodes,'edges'=>$edges];
    }
}
