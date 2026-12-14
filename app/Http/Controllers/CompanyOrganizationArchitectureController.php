<?php

namespace App\Http\Controllers;

use App\Services\OrganizationArchitectureService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;

final class CompanyOrganizationArchitectureController extends Controller
{
    private function authorize(Request $request): array
    {
        CompanyAuthorizer::requirePermission($request,'company.settings.manage');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        $membership=$request->user()->companies()
            ->where('companies.id',CompanyAuthorizer::activeCompanyId($request))
            ->wherePivot('is_active',true)->first();
        abort_unless(in_array($membership?->pivot?->role_code,['owner','admin','company_admin'],true),403,
            'Only the Company Owner, Administrator or explicitly assigned Company System Administrator can manage organization architecture.');
        return [(int)$membership->id,CompanyAuthorizer::activeCompanyId($request)];
    }

    public function index(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId]=$this->authorize($request);
        return view('companies.organization-architecture',[
            'company'=>$request->attributes->get('activeCompany'),
            'architecture'=>$service->load($companyId),
            'departments'=>\Illuminate\Support\Facades\DB::table('company_departments')->where('company_id',$companyId)->where('is_active',true)->orderBy('name')->get(),
            'branches'=>\Illuminate\Support\Facades\DB::table('branches')->where('company_id',$companyId)->where('is_active',true)->orderBy('name')->get(),
            'warehouses'=>\Illuminate\Support\Facades\DB::table('warehouses')->where('company_id',$companyId)->where('is_active',true)->orderBy('name')->get(),
        ]);
    }

    public function versions(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId] = $this->authorize($request);
        return response()->json(['versions' => $service->versions($companyId)]);
    }

    public function versionDiff(Request $request, int $version, OrganizationArchitectureService $service)
    {
        [, $companyId] = $this->authorize($request);
        $data = $request->validate(['from_version_id' => ['nullable', 'integer', 'min:1']]);
        return response()->json($service->reverseDiff(
            $companyId,
            $version,
            isset($data['from_version_id']) ? (int) $data['from_version_id'] : null
        ));
    }

    public function previewRestore(Request $request, int $version, OrganizationArchitectureService $service)
    {
        [, $companyId] = $this->authorize($request);
        return response()->json($service->previewRestore($companyId, $version));
    }

    public function restoreVersion(Request $request, int $version, OrganizationArchitectureService $service)
    {
        [, $companyId] = $this->authorize($request);
        $data = $request->validate([
            'confirmed' => ['required', 'accepted'],
            'removal_decisions' => ['sometimes', 'array', 'max:500'],
            'removal_decisions.*.node_id' => ['required_with:removal_decisions', 'string', 'max:120'],
            'removal_decisions.*.action' => ['required_with:removal_decisions', 'in:retain,reassign,deactivate'],
            'removal_decisions.*.target_node_id' => ['nullable', 'string', 'max:120'],
        ]);
        return response()->json($service->restoreVersion(
            $companyId,
            (int) $request->user()->id,
            $version,
            $data['removal_decisions'] ?? []
        ));
    }

    public function save(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId]=$this->authorize($request);
        $data=$request->validate(['revision'=>['required','integer','min:1'],'graph'=>['required','array'],'graph.nodes'=>['required','array','max:500'],'graph.edges'=>['required','array','max:1000']]);
        return response()->json($service->saveDraft($companyId,(int)$request->user()->id,(int)$data['revision'],$data['graph']));
    }

    public function validateGraph(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId]=$this->authorize($request);
        $data=$request->validate(['graph'=>['required','array'],'graph.nodes'=>['required','array','max:500'],'graph.edges'=>['required','array','max:1000']]);
        return response()->json($service->validateGraph($companyId,$data['graph']));
    }

    public function preview(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId] = $this->authorize($request);
        $data = $request->validate([
            'graph' => ['required', 'array'],
            'graph.nodes' => ['required', 'array', 'max:500'],
            'graph.edges' => ['required', 'array', 'max:1000'],
        ]);

        return response()->json($service->preview($companyId, $data['graph']));
    }

    public function publish(Request $request, OrganizationArchitectureService $service)
    {
        [, $companyId]=$this->authorize($request);
        $data=$request->validate([
            'revision'=>['required','integer','min:1'],
            'graph'=>['required','array'],
            'graph.nodes'=>['required','array','max:500'],
            'graph.edges'=>['required','array','max:1000'],
            'confirmed'=>['required','accepted'],
            'removal_decisions'=>['sometimes','array','max:500'],
            'removal_decisions.*.node_id'=>['required_with:removal_decisions','string','max:120'],
            'removal_decisions.*.action'=>['required_with:removal_decisions','in:retain,reassign,deactivate'],
            'removal_decisions.*.target_node_id'=>['nullable','string','max:120'],
        ]);

        return response()->json($service->publish(
            $companyId,
            (int)$request->user()->id,
            (int)$data['revision'],
            $data['graph'],
            $data['removal_decisions'] ?? []
        ));
    }
}
