<?php

namespace App\Http\Controllers;

use App\Services\CompanyNotificationService;
use App\Services\DatabaseBackupService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class CompanyGovernanceController extends Controller
{
    private function company(Request $request): object
    {
        CompanyAuthorizer::requireCompanyWideAccess($request);
        $company = $request->attributes->get('activeCompany');
        abort_unless($company, 403);
        return $company;
    }

    private function role(Request $request, int $companyId): string
    {
        return (string) DB::table('company_user')
            ->where('company_id', $companyId)->where('user_id', $request->user()->id)
            ->where('is_active', true)->value('role_code');
    }

    private function requireSystemAdmin(Request $request, int $companyId): void
    {
        abort_unless(in_array($this->role($request, $companyId), ['owner', 'admin', 'company_admin'], true), 403,
            'Only the Company System Administrator can change company-wide security and role settings.');
    }

    public function index(Request $request)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        $role = $this->role($request, $companyId);
        abort_unless(in_array($role, ['owner', 'admin', 'company_admin', 'hr_hod', 'hr_manager', 'hr_staff',
            'sales_rsm', 'sales_manager', 'finance_hod', 'finance_manager_gl', 'finance_manager_ap', 'finance_manager_ar',
            'payroll_hod', 'payroll_manager', 'merchandising_hod', 'merchandising_manager',
            'warehouse_hod', 'warehouse_manager', 'procurement_hod', 'procurement_manager'], true), 403);

        return view('companies.governance', [
            'company' => $company,
            'role' => $role,
            'departments' => DB::table('company_departments')->where('company_id', $companyId)->orderBy('name')->get(),
            'printers' => DB::table('company_printers')->where('company_id', $companyId)->orderBy('name')->get(),
            'sessionPolicies' => DB::table('company_user_session_policies')
                ->join('users', 'users.id', '=', 'company_user_session_policies.user_id')
                ->where('company_user_session_policies.company_id', $companyId)
                ->select('company_user_session_policies.*', 'users.name', 'users.email')->orderBy('users.name')->get(),
            'customizationRequests' => DB::table('company_customization_requests')
                ->where('company_id', $companyId)->orderByDesc('created_at')->limit(100)->get(),
            'priceRequests' => DB::table('company_product_change_requests as r')
                ->join('products as p', 'p.id', '=', 'r.product_id')
                ->where('r.company_id', $companyId)
                ->select('r.*', 'p.name as product_name')->orderByDesc('r.created_at')->limit(100)->get(),
            'deletionRequests' => DB::table('company_employee_deletion_requests as r')
                ->join('employees as e', 'e.id', '=', 'r.employee_id')
                ->where('r.company_id', $companyId)
                ->select('r.*', 'e.employee_number', 'e.first_name', 'e.last_name')->orderByDesc('r.created_at')->limit(100)->get(),
            'employees' => DB::table('employees')->where('company_id', $companyId)->orderBy('last_name')->get(),
            'users' => DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.company_id', $companyId)->where('company_user.is_active', true)
                ->select('users.id', 'users.name', 'users.email')->orderBy('users.name')->get(),
        ]);
    }

    public function uploadEmployeeAttachment(Request $request, int $employee)
    {
        $company = $this->company($request);
        $role = $this->role($request, (int) $company->id);
        abort_unless(in_array($role, ['owner', 'admin', 'company_admin', 'hr_hod', 'hr_manager', 'hr_staff'], true), 403);
        $record = DB::table('employees')->where('company_id', $company->id)->where('id', $employee)->first();
        abort_unless($record, 404);

        $data = $request->validate([
            'attachment' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf'],
            'description' => ['nullable', 'string', 'max:160'],
        ]);
        $file = $data['attachment'];
        $name = Str::uuid()->toString() . '.' . strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('employee-attachments/' . $company->id . '/' . $employee, $name, 'local');
        if (!$path) throw ValidationException::withMessages(['attachment' => 'The attachment could not be stored securely.']);

        DB::table('company_record_attachments')->insert([
            'company_id' => $company->id, 'entity_type' => 'employee', 'entity_id' => $employee,
            'storage_path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => (string) $file->getMimeType(), 'size_bytes' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('status', 'Employee attachment uploaded to private company storage.');
    }

    public function uploadEntityAttachment(Request $request, string $entityType, int $entityId)
    {
        $company = $this->company($request);
        $entityType = str_replace('-', '_', $entityType);
        $map = [
            'product' => ['table' => 'products', 'permission' => 'inventory.manage'],
            'supplier' => ['table' => 'suppliers', 'permission' => 'procurement.create'],
            'purchase_order' => ['table' => 'purchase_orders', 'permission' => 'procurement.create'],
            'customer_invoice' => ['table' => 'customer_invoices', 'permission' => 'finance.create'],
        ];
        abort_unless(isset($map[$entityType]), 404);
        CompanyAuthorizer::requirePermission($request, $map[$entityType]['permission']);
        $record = DB::table($map[$entityType]['table'])->where('company_id', $company->id)->where('id', $entityId)->first();
        abort_unless($record, 404);
        $data = $request->validate([
            'attachment' => ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv'],
        ]);
        $file = $data['attachment'];
        $name = Str::uuid()->toString() . '.' . strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs($entityType . '-attachments/' . $company->id . '/' . $entityId, $name, 'local');
        if (!$path) throw ValidationException::withMessages(['attachment' => 'The attachment could not be stored securely.']);
        DB::table('company_record_attachments')->insert([
            'company_id' => $company->id, 'entity_type' => $entityType, 'entity_id' => $entityId,
            'storage_path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => (string) $file->getMimeType(), 'size_bytes' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('status', 'Attachment uploaded to private company storage.');
    }

    public function downloadAttachment(Request $request, int $attachment)
    {
        $company = $this->company($request);
        $row = DB::table('company_record_attachments')->where('company_id', $company->id)
            ->where('id', $attachment)->first();
        abort_unless($row, 404);
        $role = $this->role($request, (int) $company->id);
        if ($row->entity_type === 'employee') {
            abort_unless(in_array($role, ['owner', 'admin', 'company_admin', 'hr_hod', 'hr_manager', 'hr_staff'], true), 403);
        } else {
            $permission = match ($row->entity_type) {
                'product' => 'inventory.view', 'supplier', 'purchase_order' => 'procurement.view',
                'customer_invoice' => 'finance.view', default => null,
            };
            abort_unless($permission && CompanyAuthorizer::hasPermission($request, $permission), 403);
        }
        abort_unless(Storage::disk('local')->exists($row->storage_path), 404);
        return Storage::disk('local')->download($row->storage_path, $row->original_name, [
            'Content-Type' => $row->mime_type, 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function requestCustomField(Request $request, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        $role = $this->role($request, $companyId);
        $data = $request->validate([
            'scope_type' => ['required', Rule::in(['employee', 'department'])],
            'scope_key' => ['required', 'string', 'max:80'],
            'change_type' => ['required', Rule::in(['add', 'rename', 'update', 'deactivate'])],
            'field_key' => ['nullable', 'regex:/^[a-z][a-z0-9_]{1,63}$/'],
            'new_field_key' => ['nullable', 'regex:/^[a-z][a-z0-9_]{1,63}$/'],
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'data_type' => ['required', Rule::in(['text', 'number', 'date', 'boolean', 'email'])],
            'is_required' => ['nullable', 'boolean'],
        ]);
        if ($data['scope_type'] === 'employee') {
            abort_unless($role === 'hr_manager', 403,
                'Only HR Managers may request employee table customisation.');
            $hodRoles = ['hr_hod'];
            $data['scope_key'] = 'employees';
        } else {
            abort_unless(in_array($role, ['owner', 'admin', 'company_admin', 'hr_manager', 'sales_manager',
                'merchandising_manager', 'warehouse_manager', 'procurement_manager', 'finance_manager_gl', 'finance_manager_ap', 'finance_manager_ar', 'payroll_manager'], true), 403);
            $hodRoles = match (strtolower($data['scope_key'])) {
                'hr' => ['hr_hod'], 'finance' => ['finance_hod'], 'sales' => ['sales_rsm'],
                'warehouse', 'logistics' => ['warehouse_hod'], 'procurement', 'purchasing' => ['procurement_hod'],
                'payroll' => ['payroll_hod'], 'merchandising', 'retail' => ['merchandising_hod'],
                default => [],
            };
            abort_if($hodRoles === [], 422, 'The selected department has no configured HOD approval role.');
        }

        if ($data['change_type'] === 'add') {
            abort_if(!$data['field_key'], 422, 'A new field key is required.');
            $exists = DB::table('company_custom_field_definitions')->where('company_id', $companyId)
                ->where('scope_type', $data['scope_type'])->where('scope_key', $data['scope_key'])
                ->where('field_key', $data['field_key'])->exists();
            abort_if($exists, 409, 'That field already exists.');
        } else {
            abort_if(!$data['field_key'], 422, 'Select the existing field to change.');
            $field = DB::table('company_custom_field_definitions')->where('company_id', $companyId)
                ->where('scope_type', $data['scope_type'])->where('scope_key', $data['scope_key'])
                ->where('field_key', $data['field_key'])->where('is_active', true)->first();
            abort_unless($field, 404);
            if ($data['scope_type'] === 'employee') {
                $hasValues = DB::table('employees')->where('company_id', $companyId)
                    ->whereRaw("jsonb_exists(custom_fields, ?)", [$data['field_key']])
                    ->whereRaw("custom_fields ->> ? IS NOT NULL", [$data['field_key']])->exists();
                abort_if($hasValues, 409,
                    'This column contains data. Export and remove every value first; only an empty column can be renamed, changed or deactivated.');
            }
            if ($data['change_type'] === 'rename') abort_unless($data['new_field_key'], 422, 'Enter the replacement field key.');
        }

        $requestId = DB::table('company_customization_requests')->insertGetId([
            'company_id' => $companyId, 'scope_type' => $data['scope_type'], 'scope_key' => $data['scope_key'],
            'change_type' => $data['change_type'], 'field_key' => $data['field_key'] ?? null,
            'new_field_key' => $data['new_field_key'] ?? null, 'label' => $data['label'],
            'data_type' => $data['data_type'], 'is_required' => (bool) ($data['is_required'] ?? false),
            'status' => 'pending', 'requested_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $notifications->notifyRole($companyId, $hodRoles, 'table_customization_approval',
            'Table customisation requires HOD approval',
            'A table customisation request is awaiting your review. No table definition has changed yet.',
            ['request_id' => $requestId, 'scope_type' => $data['scope_type'], 'scope_key' => $data['scope_key']]);

        return back()->with('status', 'Customisation submitted. It will not be applied until the department HOD approves it.');
    }

    public function decideCustomField(Request $request, int $customization, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        $row = DB::table('company_customization_requests')->where('company_id', $companyId)->where('id', $customization)->first();
        abort_unless($row && $row->status === 'pending', 404);
        $role = $this->role($request, $companyId);
        $hodRoles = match ($row->scope_key) {
            'employees', 'hr' => ['hr_hod'], 'finance' => ['finance_hod'], 'sales' => ['sales_rsm'],
            'warehouse', 'logistics' => ['warehouse_hod'], 'procurement', 'purchasing' => ['procurement_hod'],
            'payroll' => ['payroll_hod'], 'merchandising', 'retail' => ['merchandising_hod'], default => [],
        };
        abort_unless(in_array($role, $hodRoles, true), 403, 'Only the relevant department HOD can approve this table change.');
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'decision_note' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($row, $companyId, $request, $data): void {
            $locked = DB::table('company_customization_requests')->where('id', $row->id)->where('company_id', $companyId)->lockForUpdate()->first();
            abort_unless($locked && $locked->status === 'pending', 409);
            if ($data['decision'] === 'approve') {
                if ($locked->change_type === 'add') {
                    DB::table('company_custom_field_definitions')->insert([
                        'company_id' => $companyId, 'scope_type' => $locked->scope_type, 'scope_key' => $locked->scope_key,
                        'field_key' => $locked->field_key, 'label' => $locked->label, 'data_type' => $locked->data_type,
                        'is_required' => $locked->is_required, 'is_active' => true, 'created_by' => $locked->requested_by,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $hasValues = $locked->scope_type === 'employee' && DB::table('employees')->where('company_id', $companyId)
                        ->whereRaw("jsonb_exists(custom_fields, ?)", [$locked->field_key])
                        ->whereRaw("custom_fields ->> ? IS NOT NULL", [$locked->field_key])->exists();
                    abort_if($hasValues, 409, 'Column data was added after submission. Clear all values and resubmit the change.');
                    $query = DB::table('company_custom_field_definitions')->where('company_id', $companyId)
                        ->where('scope_type', $locked->scope_type)->where('scope_key', $locked->scope_key)
                        ->where('field_key', $locked->field_key);
                    if ($locked->change_type === 'deactivate') $query->update(['is_active' => false, 'updated_at' => now()]);
                    else $query->update([
                        'field_key' => $locked->change_type === 'rename' ? $locked->new_field_key : $locked->field_key,
                        'label' => $locked->label, 'data_type' => $locked->data_type,
                        'is_required' => $locked->is_required, 'updated_at' => now(),
                    ]);
                }
            }
            DB::table('company_customization_requests')->where('id', $locked->id)->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id, 'decision_note' => $data['decision_note'] ?? null,
                'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $companyId, 'user_id' => $request->user()->id,
                'event' => 'TABLE CUSTOMISATION ' . strtoupper($data['decision']),
                'auditable_type' => 'company_customization_requests', 'auditable_id' => $locked->id,
                'before_data' => null, 'after_data' => json_encode(['scope_type' => $locked->scope_type, 'scope_key' => $locked->scope_key, 'change_type' => $locked->change_type]),
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        }, 3);
        $notifications->notifyUser($companyId, (int) $row->requested_by,
            (string) DB::table('users')->where('id', $row->requested_by)->value('email'),
            'table_customization_decision', 'Table customisation ' . $data['decision'],
            'Your table customisation request has been ' . $data['decision'] . '.',
            ['request_id' => $row->id]);
        return back()->with('status', 'Table customisation decision recorded.');
    }

    public function storeDepartment(Request $request)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        $data = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9_-]{2,40}$/'], 'name' => ['required', 'string', 'max:120']]);
        $alreadyUsed = DB::table('employees')->where('company_id', $company->id)
            ->whereRaw('LOWER(department) = LOWER(?)', [$data['name']])->exists();
        abort_if($alreadyUsed, 409, 'A department with employee data already exists. Existing data-bearing departments cannot be re-created or restructured.');
        DB::table('company_departments')->insert([
            'company_id' => $company->id, 'code' => $data['code'], 'name' => $data['name'],
            'is_system' => false, 'is_active' => true, 'created_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('status', 'New department created.');
    }

    public function updateDepartment(Request $request, int $department)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        $row = DB::table('company_departments')->where('company_id', $company->id)->where('id', $department)->first();
        abort_unless($row && !$row->is_system, 404);
        $used = DB::table('employees')->where('company_id', $company->id)->where('department', $row->name)->exists();
        abort_if($used, 409, 'This department has employee data. Its name and structure are locked; create a new department instead.');
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        DB::table('company_departments')->where('id', $department)->update(['name' => $data['name'], 'updated_at' => now()]);
        return back()->with('status', 'Empty department updated.');
    }

    public function destroyDepartment(Request $request, int $department)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        $row = DB::table('company_departments')->where('company_id', $company->id)->where('id', $department)->first();
        abort_unless($row && !$row->is_system, 404);
        $used = DB::table('employees')->where('company_id', $company->id)->where('department', $row->name)->exists();
        abort_if($used, 409, 'This department contains employee data and cannot be deleted.');
        DB::table('company_departments')->where('id', $department)->delete();
        return back()->with('status', 'Empty department deleted.');
    }

    public function storePrinter(Request $request)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'hostname' => ['required', 'string', 'max:253'],
            'ip_address' => ['required', 'ip'], 'gateway' => ['nullable', 'ip'],
            'dns_primary' => ['nullable', 'ip'], 'dns_secondary' => ['nullable', 'ip'],
            'subnet_mask' => ['nullable', 'string', 'max:45'], 'port' => ['required', 'integer', 'between:1,65535'],
            'protocol' => ['required', Rule::in(['ipp', 'socket', 'lpd'])],
        ]);
        DB::table('company_printers')->insert($data + [
            'company_id' => $company->id, 'created_by' => $request->user()->id,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('status', 'Network printer saved. Printing still uses the workstation print dialog and does not expose printer ports to the web server.');
    }

    public function updatePrinter(Request $request, int $printer)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        abort_unless(DB::table('company_printers')->where('company_id', $company->id)->where('id', $printer)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'hostname' => ['required', 'string', 'max:253'],
            'ip_address' => ['required', 'ip'], 'gateway' => ['nullable', 'ip'],
            'dns_primary' => ['nullable', 'ip'], 'dns_secondary' => ['nullable', 'ip'],
            'subnet_mask' => ['nullable', 'string', 'max:45'], 'port' => ['required', 'integer', 'between:1,65535'],
            'protocol' => ['required', Rule::in(['ipp', 'socket', 'lpd'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['updated_at'] = now();
        DB::table('company_printers')->where('company_id', $company->id)->where('id', $printer)->update($data);
        return back()->with('status', 'Printer configuration updated.');
    }

    public function destroyPrinter(Request $request, int $printer)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        $deleted = DB::table('company_printers')->where('company_id', $company->id)->where('id', $printer)->delete();
        abort_unless($deleted, 404);
        return back()->with('status', 'Printer configuration removed.');
    }

    public function saveSessionPolicy(Request $request, int $user)
    {
        $company = $this->company($request);
        $this->requireSystemAdmin($request, (int) $company->id);
        abort_unless(DB::table('company_user')->where('company_id', $company->id)->where('user_id', $user)->where('is_active', true)->exists(), 404);
        $data = $request->validate(['max_sessions' => ['required', 'integer', 'between:1,5']]);
        DB::table('company_user_session_policies')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user],
            ['max_sessions' => $data['max_sessions'], 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]
        );
        return back()->with('status', 'Concurrent-session policy saved. The enforcement middleware is required before this limit is effective.');
    }

    public function requestProductChange(Request $request, int $product, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        abort_unless(CompanyAuthorizer::hasPermission($request, 'sales.pricing.manage')
            || CompanyAuthorizer::hasPermission($request, 'merchandising.manage'), 403,
            'Your role must explicitly grant Sales pricing or Merchandising management before requesting SKU, price or fee changes.');
        $record = DB::table('products')->where('company_id', $companyId)->where('id', $product)->first();
        abort_unless($record, 404);
        $data = $request->validate([
            'sku' => ['nullable', 'string', 'max:80'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'fee' => ['nullable', 'numeric', 'min:0'],
        ]);
        abort_if(!array_filter($data, fn ($v) => $v !== null && $v !== ''), 422, 'Enter at least one catalogue change.');
        $id = DB::table('company_product_change_requests')->insertGetId([
            'company_id' => $companyId, 'product_id' => $product, 'change_type' => 'catalogue',
            'old_sku' => $record->sku, 'new_sku' => $data['sku'] ?? $record->sku,
            'old_selling_price' => $record->selling_price, 'new_selling_price' => $data['selling_price'] ?? $record->selling_price,
            'old_fee' => $record->fee ?? 0, 'new_fee' => $data['fee'] ?? ($record->fee ?? 0),
            'status' => 'pending', 'requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $notifications->notifyRole($companyId, ['sales_rsm', 'merchandising_hod'], 'product_change_approval',
            'Product pricing or SKU change requires approval', 'A product catalogue change is awaiting department HOD approval.',
            ['request_id' => $id, 'product_id' => $product]);
        return back()->with('status', 'Product change submitted for department HOD approval. Existing product values remain unchanged.');
    }

    public function decideProductChange(Request $request, int $change, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        $role = $this->role($request, $companyId);
        abort_unless(in_array($role, ['sales_rsm', 'merchandising_hod'], true), 403, 'Only the relevant Sales or Merchandising HOD can approve product price, fee or SKU changes.');
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'decision_note' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($companyId, $change, $request, $data): void {
            $row = DB::table('company_product_change_requests')->where('company_id', $companyId)->where('id', $change)->lockForUpdate()->first();
            abort_unless($row && $row->status === 'pending', 404);
            if ($data['decision'] === 'approve') {
                DB::table('products')->where('company_id', $companyId)->where('id', $row->product_id)->update([
                    'sku' => $row->new_sku, 'selling_price' => $row->new_selling_price,
                    'fee' => $row->new_fee, 'updated_at' => now(),
                ]);
            }
            DB::table('company_product_change_requests')->where('id', $change)->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id, 'decision_note' => $data['decision_note'] ?? null,
                'reviewed_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('status', 'Product change decision recorded.');
    }

    public function requestEmployeeDeletion(Request $request, int $employee, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        abort_unless($this->role($request, $companyId) === 'hr_hod', 403, 'Only the HR HOD can request employee deletion.');
        $record = DB::table('employees')->where('company_id', $companyId)->where('id', $employee)->first();
        abort_unless($record && $record->status === 'active', 404);
        $id = DB::table('company_employee_deletion_requests')->insertGetId([
            'company_id' => $companyId, 'employee_id' => $employee, 'target_user_id' => $record->user_id,
            'requested_by' => $request->user()->id, 'status' => 'pending_admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $notifications->notifyRole($companyId, ['owner', 'admin', 'company_admin'], 'employee_deletion_approval',
            'Employee deletion requires Company Admin approval',
            'HR HOD submitted an employee deletion request. No records have been deleted.',
            ['request_id' => $id, 'employee_id' => $employee]);
        return back()->with('status', 'Deletion request sent to the Company System Administrator. No employee data has been deleted.');
    }

    public function decideEmployeeDeletion(Request $request, int $deletion, DatabaseBackupService $backups, CompanyNotificationService $notifications)
    {
        $company = $this->company($request);
        $companyId = (int) $company->id;
        $this->requireSystemAdmin($request, $companyId);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reassigned_to' => ['nullable', 'integer', Rule::exists('company_user', 'user_id')->where(fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $row = DB::table('company_employee_deletion_requests')->where('company_id', $companyId)->where('id', $deletion)->first();
        abort_unless($row && $row->status === 'pending_admin', 404);
        if ($data['decision'] === 'reject') {
            DB::table('company_employee_deletion_requests')->where('id', $deletion)->update([
                'status' => 'rejected', 'approved_by' => $request->user()->id,
                'decision_note' => $data['decision_note'] ?? null, 'approved_at' => now(), 'updated_at' => now(),
            ]);
            return back()->with('status', 'Employee deletion request rejected.');
        }

        $employee = DB::table('employees')->where('company_id', $companyId)->where('id', $row->employee_id)->first();
        abort_unless($employee, 404);
        $responsibilityRole = $row->target_user_id
            ? DB::table('company_user')->where('company_id', $companyId)->where('user_id', $row->target_user_id)
                ->where('is_active', true)->value('role_code')
            : null;
        abort_if(in_array($responsibilityRole, ['owner', 'admin', 'company_admin'], true), 409,
            'A Company System Administrator account cannot be removed through the employee offboarding workflow.');
        abort_if((int) ($data['reassigned_to'] ?? 0) === (int) ($row->target_user_id ?? -1), 422,
            'The replacement approver must be a different employee.');
        $pendingApprovals = $row->target_user_id && DB::table('approval_requests')->where('company_id', $companyId)
            ->where('initiator_user_id', $row->target_user_id)->where('status', 'pending')->exists();
        $pendingRoleApprovals = $responsibilityRole && DB::table('approval_requests')->where('company_id', $companyId)
            ->where('status', 'pending')
            ->whereRaw('approver_role_codes @> ?::jsonb', [json_encode([$responsibilityRole])])->exists();
        $customRolePermissions = $responsibilityRole
            ? DB::table('company_roles')->where('company_id', $companyId)->where('role_code', $responsibilityRole)->value('permissions')
            : null;
        $rolePermissions = $customRolePermissions
            ? (json_decode((string) $customRolePermissions, true) ?: [])
            : (CompanyPermissionMap::matrix()[$responsibilityRole] ?? []);
        $hasApprovalAuthority = in_array('approval.inbox', $rolePermissions, true)
            || collect($rolePermissions)->contains(fn ($permission) => is_string($permission) && str_starts_with($permission, 'approval.manage.'));
        $needsReassignment = (bool) ($pendingApprovals || $pendingRoleApprovals || $hasApprovalAuthority);
        abort_if($needsReassignment && empty($data['reassigned_to']), 409,
            'This employee has pending approval responsibilities. Assign another active employee before proceeding.');
        if ($needsReassignment) {
            $replacementRole = DB::table('company_user')->where('company_id', $companyId)
                ->where('user_id', $data['reassigned_to'])->where('is_active', true)->value('role_code');
            abort_unless($replacementRole === $responsibilityRole, 422,
                'The replacement employee must hold the same approval role so pending approvals remain actionable.');
        }

        // The verified full-database snapshot protects payroll, audit, ledger,
        // inventory and all employee-linked records before any account action.
        $backup = $backups->backup('pre-employee-deletion request #' . $deletion);
        DB::transaction(function () use ($companyId, $deletion, $row, $employee, $request, $data, $backup, $responsibilityRole): void {
            $locked = DB::table('company_employee_deletion_requests')->where('id', $deletion)->lockForUpdate()->first();
            abort_unless($locked && $locked->status === 'pending_admin', 409);
            // Keep the employee row and all historical payroll/audit references.
            // Deactivation is the only safe default until retention/legal policy
            // explicitly authorises physical erasure.
            DB::table('employees')->where('id', $employee->id)->where('company_id', $companyId)->update([
                'status' => 'inactive', 'termination_date' => now()->toDateString(), 'updated_at' => now(),
            ]);
            if ($row->target_user_id) {
                DB::table('company_user')->where('company_id', $companyId)->where('user_id', $row->target_user_id)
                    ->update(['is_active' => false, 'updated_at' => now()]);
            }
            DB::table('company_employee_deletion_requests')->where('id', $deletion)->update([
                'status' => 'executed', 'approved_by' => $request->user()->id,
                'reassigned_to' => $data['reassigned_to'] ?? null,
                'backup_filename' => $backup['filename'], 'backup_sha256' => hash_file('sha256', $backup['path']),
                'backup_record_counts' => json_encode(['full_database_backup' => true, 'approval_responsibility_role' => $responsibilityRole]),
                'decision_note' => $data['decision_note'] ?? 'Approved; employee deactivated and historical records retained.',
                'approved_at' => now(), 'executed_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $companyId, 'user_id' => $request->user()->id,
                'event' => 'EMPLOYEE DELETION APPROVED AND DEACTIVATED',
                'auditable_type' => 'employees', 'auditable_id' => $employee->id,
                'before_data' => json_encode(['status' => $employee->status]),
                'after_data' => json_encode(['status' => 'inactive', 'backup_filename' => $backup['filename']]),
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        }, 3);
        $notifications->notifyRole($companyId, ['hr_hod'], 'employee_deletion_completed',
            'Employee deletion request completed', 'The employee record was deactivated after a verified database backup. Historical records were retained.',
            ['request_id' => $deletion, 'employee_id' => $employee->id, 'backup' => $backup['filename']]);
        return back()->with('status', 'Verified database backup created. Employee access record was safely deactivated; historical records were retained.');
    }
}
