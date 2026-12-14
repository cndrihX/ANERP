<?php
namespace App\Http\Controllers;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class WarehouseController extends Controller {
    public function index(Request $request) {
        CompanyAuthorizer::requirePermission($request,'inventory.view');
        $companyId=CompanyAuthorizer::activeCompanyId($request);
        $branchId=CompanyAuthorizer::activeBranchId($request);
        $warehouses=Warehouse::where('company_id',$companyId)->when($branchId,fn($q)=>$q->where('branch_id',$branchId))->with('branch')->orderBy('name')->get();
        $branches=Branch::where('company_id',$companyId)->where('is_active',true)->when($branchId,fn($q)=>$q->where('id',$branchId))->orderBy('name')->get();
        return view('inventory.warehouses.index',compact('warehouses','branches'));
    }
    public function store(Request $request) {
        CompanyAuthorizer::requirePermission($request,'inventory.manage');
        $companyId=CompanyAuthorizer::activeCompanyId($request);
        app(\App\Services\LicenseEntitlementGuard::class)->assertWarehouseCapacityFor($request,$companyId);
        $branchId=CompanyAuthorizer::activeBranchId($request);
        $data=$request->validate([
            'code'=>['required','string','max:40',Rule::unique('warehouses')->where(fn($q)=>$q->where('company_id',$companyId))],
            'name'=>['required','string','max:160'],'location'=>['nullable','string','max:255'],
            'branch_id'=>['nullable','integer',Rule::exists('branches','id')->where(fn($q)=>$q->where('company_id',$companyId)->where('is_active',true)->when($branchId,fn($b)=>$b->whereKey($branchId)))],
        ]);
        if($branchId!==null) $data['branch_id']=$branchId;
        $data['company_id']=$companyId;
        Warehouse::create($data);
        return back()->with('status','Warehouse created.');
    }
    public function update(Request $request, Warehouse $warehouse) {
        CompanyAuthorizer::requirePermission($request,'inventory.manage');
        $companyId=CompanyAuthorizer::activeCompanyId($request);
        $branchId=CompanyAuthorizer::activeBranchId($request);
        abort_unless((int)$warehouse->company_id===$companyId,404);

        $data=$request->validate([
            'code'=>['required','string','max:40',Rule::unique('warehouses')->where(fn($q)=>$q->where('company_id',$companyId))->ignore($warehouse->id)],
            'name'=>['required','string','max:160'],
            'location'=>['nullable','string','max:255'],
            'branch_id'=>['nullable','integer',Rule::exists('branches','id')->where(fn($q)=>$q->where('company_id',$companyId)->where('is_active',true)->when($branchId,fn($b)=>$b->whereKey($branchId)))],
            'is_active'=>['sometimes','boolean'],
        ]);
        if($branchId!==null) $data['branch_id']=$branchId;
        $data['is_active']=$request->boolean('is_active');
        $warehouse->fill($data)->save();

        return back()->with('status','Warehouse details updated.');
    }

}
