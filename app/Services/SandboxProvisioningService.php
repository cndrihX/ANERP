<?php
namespace App\Services;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;
use App\Http\Middleware\CompanyRlsContext;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

final class SandboxProvisioningService
{
    public const ACTIVE_SANDBOX_LIMIT = 5;
    public function provision(array $input, string $portalSubject, string $portalCompanyRef): array
    {
        $portalSubject = trim($portalSubject); $portalCompanyRef = trim($portalCompanyRef);
        if ($portalSubject === '' || $portalCompanyRef === '') throw ValidationException::withMessages(['owner' => 'Validated portal identity references are required.']);
        return DB::transaction(function () use ($input, $portalSubject, $portalCompanyRef): array {
            if (DB::connection()->getDriverName() === 'pgsql') { DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['sandbox-owner:' . $portalCompanyRef]); DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['sandbox-domain-allocation']); }
            DB::table('companies')->where('portal_owner_company_ref', $portalCompanyRef)->lockForUpdate()->get(['id']);
            $active = Company::where('is_sandbox', true)->where('portal_owner_subject', $portalSubject)->where('portal_owner_company_ref', $portalCompanyRef)->where('sandbox_status', 'active')->where('is_active', true)->whereNull('promoted_at')->where('sandbox_expires_at', '>', now())->count();
            if ($active >= self::ACTIVE_SANDBOX_LIMIT) throw ValidationException::withMessages(['sandbox' => 'This portal client already has five active sandboxes.']);
            $name = trim((string)($input['name'] ?? ''));
            if ($name === '') throw ValidationException::withMessages(['name' => 'A display name is required.']);
            $domain = $this->allocateDomain((string)($input['slug'] ?? $name));
            $expires = now()->addDays(max(1, min(30, (int)($input['ttl_days'] ?? 14))));
            $company = Company::create(['name'=>$name,'currency'=>'PGK','country'=>'PG','timezone'=>'Pacific/Port_Moresby','is_active'=>true,'is_sandbox'=>true,'preview_domain'=>$domain,'sandbox_expires_at'=>$expires,'sandbox_status'=>'active','portal_owner_subject'=>$portalSubject,'portal_owner_company_ref'=>$portalCompanyRef]);
            return app(CompanyRlsContext::class)->runForCompany(
                (int) $company->id,
                null,
                function () use ($input, $company, $domain, $expires, $name): array {
                    $credentials = [];
                    $adminPassword = $this->initialPassword();
            $admin = User::create(['name'=>trim((string)($input['admin_name'] ?? 'Sandbox Administrator')),'email'=>'admin@'.$domain,'password'=>$adminPassword]);
            $admin->forceFill(['must_change_password'=>true,'password_expires_at'=>now()->addDays(7),'is_sandbox_user'=>true])->save();
            $credentials[] = ['name'=>$admin->name,'email'=>$admin->email,'password'=>$adminPassword];
            $this->membership((int)$company->id,(int)$admin->id,'owner');
            $graph = $input['graph'] ?? [
                'schema_version' => 1,
                'nodes' => [
                    ['id' => 'company', 'type' => 'company', 'label' => $name],
                    ['id' => 'headquarters', 'type' => 'headquarters', 'label' => 'Headquarters', 'data' => ['code' => 'HQ', 'name' => 'Headquarters']],
                ],
                'edges' => [
                    ['source' => 'company', 'target' => 'headquarters', 'type' => 'CONTAINS'],
                ],
            ];
            if (!is_array($graph) || !is_array($graph['nodes'] ?? null) || !is_array($graph['edges'] ?? null)) throw ValidationException::withMessages(['graph'=>'Invalid organization graph.']);
            foreach ($graph['nodes'] as &$node) {
                if (($node['type'] ?? null) !== 'employee') continue;
                $data = is_array($node['data'] ?? null) ? $node['data'] : [];
                $first = trim((string)($data['first_name'] ?? $data['name'] ?? 'Employee'));
                $last = trim((string)($data['last_name'] ?? ''));
                $number = strtoupper(trim((string)($data['employee_number'] ?? ('EMP-'.Str::upper(Str::random(8))))));
                $email = strtolower(trim((string)($data['email'] ?? ($number.'@'.$domain))));
                if (!str_ends_with($email, '@'.$domain)) throw ValidationException::withMessages(['graph'=>'Employee emails must use the allocated .test domain.']);
                $password = $this->initialPassword();
                $employeeUser = User::create(['name'=>trim($first.' '.$last),'email'=>$email,'password'=>$password]);
                $employeeUser->forceFill(['must_change_password'=>true,'password_expires_at'=>now()->addDays(7),'is_sandbox_user'=>true])->save();
                $this->membership((int)$company->id,(int)$employeeUser->id,'staff');
                $employee = Employee::create(['company_id'=>$company->id,'user_id'=>$employeeUser->id,'employee_number'=>$number,'first_name'=>$first,'last_name'=>$last,'email'=>$email,'work_email'=>$email,'department'=>$data['department'] ?? null,'job_title'=>$data['job_title'] ?? null,'status'=>'active']);
                $node['entity_id'] = (int)$employee->id;
                $credentials[] = ['name'=>$employeeUser->name,'email'=>$employeeUser->email,'password'=>$password];
            }
            unset($node);
            DB::table('company_org_architectures')->insert(['company_id'=>$company->id,'draft_graph'=>json_encode($graph,JSON_THROW_ON_ERROR),'revision'=>1,'updated_by'=>$admin->id,'created_at'=>now(),'updated_at'=>now()]);
            $published = app(OrganizationArchitectureService::class)->publish((int)$company->id,(int)$admin->id,1,$graph);
                    return ['company_id'=>(int)$company->id,'preview_domain'=>$domain,'expires_at'=>$expires->toIso8601String(),'published_version'=>$published['version_number'],'initial_credentials'=>$credentials];
                }
            );
        }, 3);
    }
    public function allocateDomain(string $requested): string
    {
        $slug = substr(Str::slug(Str::before(trim($requested),'.test')),0,180);
        if ($slug === '') throw ValidationException::withMessages(['slug'=>'A valid slug is required.']);
        for ($i=1;$i<=10000;$i++) {
            $domain = $slug.($i===1?'':'-'.$i).'.test';
            if (!DB::table('companies')->where('preview_domain',$domain)->exists()) return $domain;
        }
        throw ValidationException::withMessages(['slug'=>'No available preview domain could be allocated.']);
    }
    public function authenticate(string $email,string $password): ?string
    {
        $user=User::where('email',strtolower(trim($email)))->first();
        if (!$user || !Hash::check($password,$user->password)) return null;
        if ($user->password_expires_at && Carbon::parse($user->password_expires_at)->isPast()) return null;
        $membership=DB::table('company_user')->join('companies','companies.id','=','company_user.company_id')->where('company_user.user_id',$user->id)->where('company_user.is_active',true)->where('companies.is_sandbox',true)->where('companies.sandbox_status','active')->where('companies.is_active',true)->whereNull('companies.promoted_at')->where('companies.sandbox_expires_at','>',now())->select('company_user.company_id')->first();
        if (!$membership) return null;
        $company=Company::whereKey($membership->company_id)->where('is_sandbox',true)->where('sandbox_status','active')->where('is_active',true)->whereNull('promoted_at')->where('sandbox_expires_at','>',now())->first();
        return $company ? $this->issuePreviewSession((int)$company->id,(int)$user->id) : null;
    }
    public function issuePreviewSession(int $companyId,int $userId,int $ttlMinutes=60): string
    {
        $company=Company::whereKey($companyId)->where('is_sandbox',true)->where('sandbox_status','active')->where('is_active',true)->whereNull('promoted_at')->where('sandbox_expires_at','>',now())->firstOrFail();
        abort_unless(DB::table('company_user')->where('company_id',$companyId)->where('user_id',$userId)->where('is_active',true)->exists(),403);
        $token=Crypt::encryptString($companyId.':'.rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'='));
        app(CompanyRlsContext::class)->runForCompany($companyId,null,function () use ($companyId,$userId,$token,$ttlMinutes): void {
            DB::table('sandbox_preview_sessions')->insert(['company_id'=>$companyId,'user_id'=>$userId,'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addMinutes(max(1,min(480,$ttlMinutes))),'created_at'=>now(),'updated_at'=>now()]);
        });
        return $token;
    }
    public function validatePreviewSession(string $token): ?array
    {
        if ($token==='' || strlen($token)>2048) return null;
        try { $payload=Crypt::decryptString($token); } catch (\Illuminate\Contracts\Encryption\DecryptException) { return null; }
        $companyId=(int)strtok($payload,':');
        if ($companyId<1) return null;
        return app(CompanyRlsContext::class)->runForCompany($companyId,null,function () use ($companyId,$token): ?array {
            $s=DB::table('sandbox_preview_sessions')->where('company_id',$companyId)->where('token_hash',hash('sha256',$token))->whereNull('revoked_at')->where('expires_at','>',now())->first();
            if (!$s) return null;
            $company=Company::whereKey($companyId)->where('is_sandbox',true)->where('sandbox_status','active')->where('is_active',true)->whereNull('promoted_at')->where('sandbox_expires_at','>',now())->first();
            if (!$company || !DB::table('company_user')->where('company_id',$companyId)->where('user_id',$s->user_id)->where('is_active',true)->exists()) return null;
            DB::table('sandbox_preview_sessions')->where('id',$s->id)->update(['last_used_at'=>now(),'updated_at'=>now()]);
                    $membership = DB::table('company_user')
                ->where('company_id', $companyId)
                ->where('user_id', $s->user_id)
                ->where('is_active', true)
                ->first(['role_code']);
            $user = User::query()->find($s->user_id);

            return [
                'company_id' => $companyId,
                'company_name' => $company->name,
                'user_id' => (int) $s->user_id,
                'name' => $user?->name,
                'email' => $user?->email,
                'role_code' => $membership?->role_code ?? 'staff',
                'expires_at' => $s->expires_at,
                'must_change_password' => (bool) ($user?->must_change_password ?? false),
            ];
        });
    }
    public function revokePreviewSession(string $token): void
    {
        if ($token==='') return;
        try { $payload=Crypt::decryptString($token); } catch (\Illuminate\Contracts\Encryption\DecryptException) { return; }
        $companyId=(int)strtok($payload,':');
        if ($companyId<1) return;
        app(CompanyRlsContext::class)->runForCompany($companyId,null,function () use ($companyId,$token): void {
            DB::table('sandbox_preview_sessions')->where('company_id',$companyId)->where('token_hash',hash('sha256',$token))->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function changeInitialPassword(int $userId,string $password): void
    {
        if (strlen($password)<12) throw ValidationException::withMessages(['password'=>'Use at least 12 characters.']);
        $user=User::whereKey($userId)->where('must_change_password',true)->firstOrFail();
        if ($user->password_expires_at && Carbon::parse($user->password_expires_at)->isPast()) throw ValidationException::withMessages(['password'=>'The initial credential has expired.']);
        $user->forceFill(['password'=>$password,'must_change_password'=>false,'password_expires_at'=>null])->save();
    }
    private function membership(int $companyId,int $userId,string $role): void
    {
        DB::table('company_user')->insert(['company_id'=>$companyId,'user_id'=>$userId,'role_code'=>$role,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
    }
    private function initialPassword(): string { return rtrim(strtr(base64_encode(random_bytes(24)),'+/','-_'),'='); }
}