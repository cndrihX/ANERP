<?php

namespace App\Http\Controllers;

use App\Services\CompanyApprovalPolicyService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MerchandisingCampaignController extends Controller
{
    public function index(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.view');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $campaigns = DB::table('merchandising_campaigns')
            ->where('company_id', $companyId)
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->orderByDesc('starts_on')->paginate(25);

        $items = DB::table('merchandising_campaign_items as items')
            ->join('merchandising_campaigns as campaigns', 'campaigns.id', '=', 'items.campaign_id')
            ->join('products', 'products.id', '=', 'items.product_id')
            ->where('items.company_id', $companyId)
            ->select('items.*', 'campaigns.campaign_code', 'products.sku', 'products.name as product_name')
            ->orderBy('campaigns.campaign_code')->orderBy('items.display_order')->get()
            ->groupBy('campaign_id');

        return view('merchandising.campaigns.index', [
            'campaigns' => $campaigns,
            'itemsByCampaign' => $items,
            'products' => DB::table('products')->where('company_id', $companyId)->where('is_active', true)->orderBy('sku')->get(),
            'assignedBranchId' => $branchId,
            'currentUserId' => (int) $request->user()->id,
            'canCreate' => CompanyAuthorizer::hasPermission($request, 'merchandising.create'),
            'canManage' => CompanyAuthorizer::hasPermission($request, 'merchandising.manage'),
            'canDelete' => CompanyAuthorizer::hasPermission($request, 'crud.merchandising.campaigns.delete'),
            'canApprove' => CompanyAuthorizer::hasPermission($request, 'merchandising.approve')
                && CompanyAuthorizer::hasPermission($request, 'approval.manage.merchandising'),
        ]);
    }

    private function auditSnapshot(Request $request, string $action, int $campaignId, mixed $before, mixed $after): void
    {
        $snapshots = $request->attributes->get('anerp.audit.domain_write_snapshots', []);
        $snapshots[] = [
            'module_key' => 'merchandising',
            'submodule_key' => 'campaigns',
            'entity' => 'merchandising_campaigns',
            'record_id' => $campaignId,
            'action' => $action,
            'before' => $before,
            'after' => $after,
        ];
        $request->attributes->set('anerp.audit.domain_write_snapshots', $snapshots);
    }

    private function campaignSnapshot(int $companyId, int $campaignId): array
    {
        $campaign = DB::table('merchandising_campaigns')->where('company_id', $companyId)->where('id', $campaignId)->first();
        $items = DB::table('merchandising_campaign_items')->where('company_id', $companyId)->where('campaign_id', $campaignId)
            ->orderBy('display_order')->get()->map(static fn ($item) => (array) $item)->all();
        return ['campaign' => $campaign ? (array) $campaign : null, 'items' => $items];
    }

    public function edit(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $row = $this->campaign($companyId, $campaign);
        $this->assertBranchScope($request, $row);
        abort_unless($row->status === 'draft', 409, 'Only draft campaigns can be edited.');
        return view('merchandising.campaigns.edit', [
            'campaign' => $row,
            'items' => DB::table('merchandising_campaign_items')->where('company_id', $companyId)->where('campaign_id', $campaign)->orderBy('display_order')->get(),
            'products' => DB::table('products')->where('company_id', $companyId)->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function cancel(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        DB::transaction(function () use ($request, $companyId, $campaign) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            $this->assertBranchScope($request, $row);
            abort_unless(in_array($row->status, ['draft', 'rejected'], true), 409, 'Only draft or rejected campaigns can be cancelled.');
            DB::table('merchandising_campaigns')->where('company_id', $companyId)->where('id', $campaign)
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->auditSnapshot($request, 'cancel', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });
        return back()->with('status', 'Campaign cancelled and retained in the audit history.');
    }

    public function store(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.create');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);
        $data = $this->validatedCampaign($request, $companyId);

        $id = DB::transaction(function () use ($data, $companyId, $branchId, $request) {
            $campaignId = DB::table('merchandising_campaigns')->insertGetId([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'campaign_code' => $data['campaign_code'],
                'name' => $data['name'],
                'campaign_type' => $data['campaign_type'],
                'objective' => $data['objective'] ?? null,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'budget' => $data['budget'],
                'discount_percent' => $data['discount_percent'],
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->syncItems($companyId, $campaignId, $data['items']);
            $this->auditSnapshot($request, 'create', $campaignId, null, $this->campaignSnapshot($companyId, $campaignId));
            return $campaignId;
        });

        return redirect()->route('merchandising.campaigns.index')->with('status', 'Merchandising campaign draft created (#'.$id.').');
    }

    public function update(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $data = $this->validatedCampaign($request, $companyId, $campaign);

        DB::transaction(function () use ($companyId, $campaign, $data, $request) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            abort_unless($row->status === 'draft', 409, 'Only draft campaigns can be edited.');
            $this->assertBranchScope($request, $row);
            DB::table('merchandising_campaigns')->where('id', $campaign)->where('company_id', $companyId)->update([
                'campaign_code' => $data['campaign_code'],
                'name' => $data['name'],
                'campaign_type' => $data['campaign_type'],
                'objective' => $data['objective'] ?? null,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'budget' => $data['budget'],
                'discount_percent' => $data['discount_percent'],
                'updated_at' => now(),
            ]);
            DB::table('merchandising_campaign_items')->where('company_id', $companyId)->where('campaign_id', $campaign)->delete();
            $this->syncItems($companyId, $campaign, $data['items']);
            $this->auditSnapshot($request, 'update', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });

        return back()->with('status', 'Merchandising campaign draft updated.');
    }

    public function submit(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.create');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        DB::transaction(function () use ($request, $companyId, $campaign) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            $this->assertBranchScope($request, $row);
            abort_unless($row->status === 'draft', 409, 'Only draft campaigns can be submitted.');
            abort_if(!DB::table('merchandising_campaign_items')->where('company_id', $companyId)->where('campaign_id', $campaign)->exists(), 422, 'Add at least one product before submitting.');
            abort_if($row->ends_on < now()->toDateString(), 422, 'A campaign cannot be submitted after its end date.');

            $policy = app(CompanyApprovalPolicyService::class)->policyFor($companyId, 'merchandising', 'campaigns', 'create');
            $membership = $request->user()->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
            $role = (string) ($membership?->pivot?->role_code ?? '');
            $needsApproval = $policy['approval_required'] ?? true;
            if (!$needsApproval) {
                DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                    'status' => 'approved', 'submitted_by' => $request->user()->id,
                    'submitted_at' => now(), 'approved_by' => $request->user()->id,
                    'approved_at' => now(), 'approval_note' => 'Direct approval under company policy.',
                    'updated_at' => now(),
                ]);
                $this->auditSnapshot($request, 'direct_approve', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
                return;
            }

            DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                'status' => 'submitted', 'submitted_by' => $request->user()->id,
                'submitted_at' => now(), 'approval_stage_index' => 0,
                'approval_stage_role_codes' => json_encode($policy['approval_stage_role_codes'] ?? []),
                'updated_at' => now(),
            ]);
            $this->auditSnapshot($request, 'submit', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });

        return back()->with('status', 'Campaign submitted to the Merchandising approval workflow.');
    }

    public function approve(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.approve');
        CompanyAuthorizer::requirePermission($request, 'approval.manage.merchandising');
        $companyId = CompanyAuthorizer::activeCompanyId($request);

        DB::transaction(function () use ($request, $companyId, $campaign) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            $this->assertBranchScope($request, $row);
            abort_unless($row->status === 'submitted', 409, 'Only submitted campaigns can be approved.');
            abort_unless((int) $row->submitted_by !== (int) $request->user()->id, 403, 'A campaign cannot be approved by its submitter.');

            $membership = $request->user()->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
            $role = (string) ($membership?->pivot?->role_code ?? '');
            $stages = is_array($row->approval_stage_role_codes) ? $row->approval_stage_role_codes : (json_decode((string) $row->approval_stage_role_codes, true) ?: []);
            if ($stages !== []) {
                $expectedRole = $stages[(int) $row->approval_stage_index] ?? null;
                abort_unless($expectedRole && $role === $expectedRole, 403, 'This campaign is awaiting a different approval stage.');
                $next = (int) $row->approval_stage_index + 1;
                if ($next < count($stages)) {
                    DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                        'approval_stage_index' => $next, 'approval_note' => 'Stage '.$next.' approved by '.$role,
                        'updated_at' => now(),
                    ]);
                    $this->auditSnapshot($request, 'approve_stage', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
                    return;
                }
            } else {
                $policy = app(CompanyApprovalPolicyService::class)->policyFor($companyId, 'merchandising', 'campaigns', 'create');
                $allowed = $policy['approver_role_codes'] ?? ['merchandising_hod'];
                abort_unless(in_array($role, $allowed, true), 403, 'Your role is not an approver for this campaign.');
            }

            DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                'status' => 'approved', 'approved_by' => $request->user()->id,
                'approved_at' => now(), 'approval_note' => $request->input('approval_note'),
                'updated_at' => now(),
            ]);
            $this->auditSnapshot($request, 'approve', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });

        return back()->with('status', 'Merchandising approval stage recorded.');
    }

    public function reject(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.approve');
        CompanyAuthorizer::requirePermission($request, 'approval.manage.merchandising');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $data = $request->validate(['approval_note' => ['required', 'string', 'min:5', 'max:2000']]);

        DB::transaction(function () use ($request, $companyId, $campaign, $data) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            $this->assertBranchScope($request, $row);
            abort_unless($row->status === 'submitted', 409, 'Only submitted campaigns can be rejected.');
            abort_unless((int) $row->submitted_by !== (int) $request->user()->id, 403, 'A campaign cannot be rejected by its submitter.');
            $membership = $request->user()->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
            $role = (string) ($membership?->pivot?->role_code ?? '');
            $stages = is_array($row->approval_stage_role_codes) ? $row->approval_stage_role_codes : (json_decode((string) $row->approval_stage_role_codes, true) ?: []);
            if ($stages !== []) {
                abort_unless(($stages[(int) $row->approval_stage_index] ?? null) === $role, 403, 'This campaign is awaiting a different approval stage.');
            } else {
                $policy = app(CompanyApprovalPolicyService::class)->policyFor($companyId, 'merchandising', 'campaigns', 'create');
                abort_unless(in_array($role, $policy['approver_role_codes'] ?? ['merchandising_hod'], true), 403);
            }
            DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                'status' => 'rejected', 'approval_note' => $data['approval_note'], 'updated_at' => now(),
            ]);
            $this->auditSnapshot($request, 'reject', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });

        return back()->with('status', 'Merchandising campaign rejected with a recorded reason.');
    }

    public function activate(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        DB::transaction(function () use ($request, $companyId, $campaign) {
            $row = $this->campaign($companyId, $campaign, true);
            $before = $this->campaignSnapshot($companyId, $campaign);
            $this->assertBranchScope($request, $row);
            abort_unless($row->status === 'approved', 409, 'Only approved campaigns can be activated.');
            abort_if($row->starts_on > now()->toDateString(), 409, 'The campaign start date has not arrived.');
            abort_if($row->ends_on < now()->toDateString(), 409, 'The campaign has already ended.');
            DB::table('merchandising_campaigns')->where('id', $campaign)->update([
                'status' => 'active', 'activated_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditSnapshot($request, 'activate', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        });
        return back()->with('status', 'Approved campaign activated.');
    }

    public function destroy(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'crud.merchandising.campaigns.delete');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        DB::transaction(function () use ($request, $companyId, $campaign) {
            $row = $this->campaign($companyId, $campaign, true);
            $this->assertBranchScope($request, $row);
            abort_unless(in_array($row->status, ['draft', 'cancelled'], true), 409, 'Only draft or cancelled campaigns can be deleted.');
            $before = $this->campaignSnapshot($companyId, $campaign);
            DB::table('merchandising_campaign_items')->where('company_id', $companyId)->where('campaign_id', $campaign)->delete();
            DB::table('merchandising_campaigns')->where('company_id', $companyId)->where('id', $campaign)->delete();
            $this->auditSnapshot($request, 'delete', $campaign, $before, null);
        });
        return back()->with('status', 'Draft campaign deleted. The before-state remains in the audit trail.');
    }

    public function complete(Request $request, int $campaign)
    {
        CompanyAuthorizer::requirePermission($request, 'merchandising.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $row = $this->campaign($companyId, $campaign);
        $before = $this->campaignSnapshot($companyId, $campaign);
        $this->assertBranchScope($request, $row);
        abort_unless($row->status === 'active', 409, 'Only active campaigns can be completed.');
        DB::table('merchandising_campaigns')->where('id', $campaign)->where('company_id', $companyId)->update([
            'status' => 'completed', 'completed_at' => now(), 'updated_at' => now(),
        ]);
        $this->auditSnapshot($request, 'complete', $campaign, $before, $this->campaignSnapshot($companyId, $campaign));
        return back()->with('status', 'Campaign marked completed.');
    }

    private function validatedCampaign(Request $request, int $companyId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'campaign_code' => ['required', 'string', 'max:60', Rule::unique('merchandising_campaigns', 'campaign_code')->where(fn ($query) => $query->where('company_id', $companyId))->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:180'],
            'campaign_type' => ['required', Rule::in(['promotion', 'seasonal', 'launch', 'clearance', 'bundle', 'display'])],
            'objective' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'budget' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where(fn ($query) => $query->where('company_id', $companyId)->where('is_active', true))],
            'items.*.placement' => ['nullable', 'string', 'max:80'],
            'items.*.target_quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'items.*.promotional_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
    }

    private function syncItems(int $companyId, int $campaignId, array $items): void
    {
        foreach (array_values($items) as $index => $item) {
            DB::table('merchandising_campaign_items')->insert([
                'company_id' => $companyId, 'campaign_id' => $campaignId,
                'product_id' => $item['product_id'], 'placement' => $item['placement'] ?? null,
                'target_quantity' => $item['target_quantity'],
                'promotional_price' => $item['promotional_price'] ?? null,
                'display_order' => $index, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function campaign(int $companyId, int $id, bool $lock = false): object
    {
        $query = DB::table('merchandising_campaigns')->where('company_id', $companyId)->where('id', $id);
        if ($lock) $query->lockForUpdate();
        $row = $query->first();
        abort_unless($row, 404);
        return $row;
    }

    private function assertBranchScope(Request $request, object $row): void
    {
        $branchId = CompanyAuthorizer::activeBranchId($request);
        abort_if($branchId !== null && (int) $row->branch_id !== $branchId, 404);
    }
}
