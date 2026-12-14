<?php
namespace App\Http\Controllers;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyPermissionMap;
use App\Support\CompanyRoleService;
use App\Services\CompanyUserArchiveService;
use App\Services\CompanyUserArchiveRestoreService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CompanyAdministrationController extends Controller {
 private function company(Request $r, bool $manage = true): Company {
  if ($manage) {
   CompanyAuthorizer::requirePermission($r,'users.manage');
   CompanyAuthorizer::requirePermission($r,'roles.manage');
  } else {
   CompanyAuthorizer::requirePermission($r,'crud.company.users.read');
  }
  CompanyAuthorizer::requireCompanyWideAccess($r);
  return $r->attributes->get('activeCompany');
 }

 private function assertRoleDelegation(Request $r, object $company, string $targetRoleCode): void {
  $membership=$r->user()->companies()->where('companies.id',$company->id)->wherePivot('is_active',true)->first();
  $actorRole=$membership?->pivot?->role_code;
  abort_unless(
   $actorRole && CompanyRoleService::canDelegateRole((int)$company->id,(string)$actorRole,$targetRoleCode),
   403,
   'You can only assign roles whose permissions are included in your own company role. Ask a Company Owner or Administrator to delegate higher-level access.'
  );
 }

 private function canViewCompanyAudit(Request $r): bool {
  $membership=$r->user()->companies()->where('companies.id',CompanyAuthorizer::activeCompanyId($r))->wherePivot('is_active',true)->first();
  return in_array($membership?->pivot?->role_code,['owner','admin'],true);
 }
 private function isOwner(Request $r): bool {
  return $r->user()->companies()->where('companies.id',CompanyAuthorizer::activeCompanyId($r))->wherePivot('is_active',true)->first()?->pivot?->role_code==='owner';
 }
 public function index(Request $r) {
  $company=$this->company($r,false); CompanyRoleService::ensureDefaults((int)$company->id); $users=$company->users()->orderBy('name')->get();
  $branchNames=Branch::where('company_id',$company->id)->pluck('name','id');
  $invitations=DB::table('company_invitations')->where('company_id',$company->id)->whereNull('accepted_at')->whereNull('revoked_at')->orderByDesc('created_at')->get();
  $overrides=DB::table('company_user_permissions')->where('company_id',$company->id)->whereIn('user_id',$users->pluck('id'))->where('effect','allow')->get()->groupBy('user_id')->map(fn($rows)=>$rows->pluck('permission_code')->values()->all())->all();
  $roles=CompanyRoleService::definitions((int)$company->id);
  return view('companies.administration',['company'=>$company,'users'=>$users,'branchNames'=>$branchNames,'branches'=>Branch::where('company_id',$company->id)->where('is_active',true)->orderBy('name')->get(),'invitations'=>$invitations,'roles'=>$roles,'roleNames'=>collect($roles)->pluck('name','code')->all(),'isOwner'=>$this->isOwner($r),'canViewCompanyAudit'=>$this->canViewCompanyAudit($r),'canDeleteAccounts'=>CompanyAuthorizer::hasPermission($r,'system.users.delete'),'permissionOptions'=>CompanyPermissionMap::userGrantablePermissions(),'memberPermissionOverrides'=>$overrides]);
 }
 public function createAccount(Request $r) {
  $company=$this->company($r);
  $d=$r->validate([
   'name'=>['required','string','min:2','max:255'],
   'email'=>['required','email','max:255'],
   'role_code'=>['required',Rule::in(CompanyRoleService::roleCodes((int)$company->id))],
   'branch_id'=>['nullable','integer',Rule::exists('branches','id')->where(fn($q)=>$q->where('company_id',$company->id)->where('is_active',true))],
  ]);

  $this->assertRoleDelegation($r,$company,$d['role_code']);
  if(in_array($d['role_code'],['admin','owner'],true)&&!$this->isOwner($r)) {
   throw ValidationException::withMessages(['role_code'=>'Only the Company Owner can create another Owner or unrestricted Company Administrator.']);
  }

  $existing=User::where('email',$d['email'])->first();
  if($existing && $company->users()->where('users.id',$existing->id)->exists()) {
   throw ValidationException::withMessages(['email'=>'This account already has a membership in this company. Edit its existing role instead.']);
  }
  app(\App\Services\LicenseEntitlementGuard::class)->assertUserCapacityFor($r,(int)$company->id);

  $isNewAccount=$existing===null;
  $user=null;
  DB::transaction(function() use($company,$d,$r,$existing,&$user):void {
   $user=$existing ?: User::create([
    'name'=>$d['name'],
    'email'=>$d['email'],
    // The user receives a time-limited set-password email. Never reveal or
    // send a generated temporary password to the company administrator.
    'password'=>Str::random(72),
   ]);
   DB::table('company_user')->insert([
    'company_id'=>$company->id,
    'user_id'=>$user->id,
    'branch_id'=>$d['branch_id']??null,
    'role_code'=>$d['role_code'],
    'is_active'=>true,
    'created_at'=>now(),
    'updated_at'=>now(),
   ]);
   DB::table('company_invitations')
    ->where('company_id',$company->id)->where('email',$d['email'])
    ->whereNull('accepted_at')->whereNull('revoked_at')
    ->update(['revoked_at'=>now(),'updated_at'=>now()]);
   DB::table('audit_events')->insert([
    'company_id'=>$company->id,
    'user_id'=>$r->user()->id,
    'event'=>$existing ? 'EXISTING USER ADDED TO COMPANY' : 'COMPANY USER ACCOUNT CREATED BY ADMIN',
    'auditable_type'=>'users',
    'auditable_id'=>$user->id,
    'before_data'=>null,
    'after_data'=>json_encode([
     'name'=>$user->name,
     'email'=>$user->email,
     'role_code'=>$d['role_code'],
     'branch_id'=>$d['branch_id']??null,
     'password_setup_email_required'=>$existing===null,
    ],JSON_THROW_ON_ERROR),
    'ip_address'=>$r->ip(),
    'created_at'=>now(),
   ]);
  });

  try {
   if($isNewAccount) {
    $status=Password::sendResetLink(['email'=>$user->email]);
    if($status!==Password::RESET_LINK_SENT) {
     return redirect()->route('company.users.index')->with('status',
      'The company account was created, but the password setup email could not be queued. The employee can use Forgot password on the ANERP sign-in page after SMTP is corrected.');
    }
    return redirect()->route('company.users.index')->with('status',
     'Company account created. A secure, time-limited password setup link was sent through the company SMTP server.');
   }

   Mail::raw(
    "Your existing ANERP login has been granted access to {$company->name}.\n\nSign in at ".route('login')." using your existing password.\n\nContact your company administrator if you did not expect this access.",
    fn($m)=>$m->to($user->email)->subject("ANERP company access — {$company->name}")
   );
   return redirect()->route('company.users.index')->with('status','Existing account added to this company. A notification email was sent.');
  } catch(Throwable $e) {
   report($e);
   return redirect()->route('company.users.index')->with('status',
    'The company account and role were saved, but email delivery failed. Correct the company SMTP settings; the user can then use Forgot password on the ANERP sign-in page.');
  }
 }
 public function updateMembership(Request $r,int $user) {
  $company=$this->company($r);
  $d=$r->validate(['role_code'=>['required',Rule::in(CompanyRoleService::roleCodes((int)$company->id))],'branch_id'=>['nullable','integer',Rule::exists('branches','id')->where(fn($q)=>$q->where('company_id',$company->id)->where('is_active',true))],'is_active'=>['required','boolean']]);
  $this->assertRoleDelegation($r,$company,$d['role_code']);
  $target=$company->users()->where('users.id',$user)->firstOrFail();
  if (!(bool) $target->pivot->is_active && filter_var($d['is_active'], FILTER_VALIDATE_BOOLEAN)) {
   app(\App\Services\LicenseEntitlementGuard::class)->assertUserCapacityFor($r,(int)$company->id);
  }
  if(in_array($target->pivot->role_code,['owner','admin'],true)&&!$this->isOwner($r)) abort(403,'Only a company owner can change an owner or administrator membership.');
  if(in_array($d['role_code'],['owner','admin'],true)&&!$this->isOwner($r)) abort(403,'Only a company owner can grant owner or administrator access.');
  if($target->pivot->role_code==='owner'&&($d['role_code']!=='owner'||!$d['is_active'])) {
   $others=$company->users()->wherePivot('is_active',true)->wherePivot('role_code','owner')->where('users.id','!=',$target->id)->count();
   abort_if($others===0,409,'A company must retain at least one active owner.');
  }
  if((int)$target->id===(int)$r->user()->id&&!$d['is_active']) abort(409,'You cannot suspend your own active company membership.');
  $before=['role_code'=>$target->pivot->role_code,'branch_id'=>$target->pivot->branch_id,'is_active'=>(bool)$target->pivot->is_active];
  $after=['role_code'=>$d['role_code'],'branch_id'=>$d['branch_id']??null,'is_active'=>(bool)$d['is_active']];
  DB::transaction(function() use($company,$target,$after,$before,$r) {
   DB::table('company_user')->where('company_id',$company->id)->where('user_id',$target->id)->update($after+['updated_at'=>now()]);
   DB::table('audit_events')->insert(['company_id'=>$company->id,'user_id'=>$r->user()->id,'event'=>'COMPANY MEMBERSHIP UPDATED','auditable_type'=>'users','auditable_id'=>$target->id,'before_data'=>json_encode($before),'after_data'=>json_encode($after),'ip_address'=>$r->ip(),'created_at'=>now()]);
  });
  return back()->with('status','Company membership updated.');
 }
 public function resignRole(Request $r,int $user) {
  $company=$this->company($r);
  abort_if((int)$r->user()->id===$user,409,'You cannot resign your own active company role from this screen.');
  $target=$company->users()->where('users.id',$user)->firstOrFail();
  $oldRole=(string)$target->pivot->role_code;
  abort_if($oldRole==='former_employee',409,'This company role has already been resigned.');

  if(in_array($oldRole,['owner','admin'],true)) {
   abort_unless($this->isOwner($r),403,'Only a Company Owner may resign another Owner or Administrator.');
  }
  if($oldRole==='owner') {
   $otherOwners=$company->users()->wherePivot('is_active',true)->wherePivot('role_code','owner')->where('users.id','!=',$user)->count();
   abort_if($otherOwners===0,409,'The company must retain at least one active Company Owner.');
  }

  // Do not resign the final active HOD/approver for a department that has
  // pending requests. The policy may include fallback roles; those are checked
  // for each affected request before accepting the resignation.
  $pending=DB::table('approval_requests')->where('company_id',$company->id)
   ->whereIn('status',['pending','execution_failed'])->get(['id','approver_role_codes']);
  foreach($pending as $requestRow) {
   $allowed=is_array($requestRow->approver_role_codes)
    ? $requestRow->approver_role_codes
    : (json_decode((string)$requestRow->approver_role_codes,true)?:[]);
   if(!in_array($oldRole,$allowed,true)) continue;
   $activeAlternatives=DB::table('company_user')
    ->where('company_id',$company->id)->where('is_active',true)->where('user_id','!=',$user)
    ->whereIn('role_code',$allowed)->count();
   abort_if($activeAlternatives===0,409,
    'This role is the last available approver for a pending approval request. Assign another active approver before resigning it.');
  }

  DB::transaction(function()use($company,$target,$user,$oldRole,$r):void {
   DB::table('company_user')->where('company_id',$company->id)->where('user_id',$user)->update([
    'role_code'=>'former_employee',
    'resigned_from_role_code'=>$oldRole,
    'is_active'=>false,
    'updated_at'=>now(),
   ]);
   DB::table('company_user_permissions')->where('company_id',$company->id)->where('user_id',$user)->delete();
   DB::table('approval_requests')->where('company_id',$company->id)
    ->where('initiator_user_id',$user)->whereIn('status',['pending','execution_failed'])
    ->update([
     'status'=>'cancelled',
     'decision_note'=>'Automatically cancelled because the initiating account resigned its company role.',
     'updated_at'=>now(),
    ]);
   DB::table('audit_events')->insert([
    'company_id'=>$company->id,
    'user_id'=>$r->user()->id,
    'event'=>'COMPANY ROLE RESIGNED BEFORE ACCOUNT OFFBOARDING',
    'auditable_type'=>'users',
    'auditable_id'=>$user,
    'before_data'=>json_encode(['role_code'=>$oldRole,'is_active'=>true],JSON_THROW_ON_ERROR),
    'after_data'=>json_encode(['role_code'=>'former_employee','is_active'=>false],JSON_THROW_ON_ERROR),
    'ip_address'=>$r->ip(),
    'created_at'=>now(),
   ]);
  });

  return back()->with('status','Company role resigned and access revoked. The employee and transaction history remain intact. You may now archive and delete the login account.');
 }

 public function destroyAccount(Request $r,int $user,CompanyUserArchiveService $archives) {
  $company=$this->company($r);
  CompanyAuthorizer::requirePermission($r,'system.users.delete');
  abort_if((int)$r->user()->id===$user,409,'You cannot delete the account you are currently using.');
  $target=$company->users()->where('users.id',$user)->firstOrFail();

  abort_unless(!(bool)$target->pivot->is_active && $target->pivot->role_code==='former_employee',
   409,'This account must first have its company role resigned and access disabled.');
  $formerRole=(string)($target->pivot->resigned_from_role_code ?? '');
  abort_unless($formerRole!=='',409,'The former company role snapshot is missing. Ask an Owner to review this account before deletion.');
  if(in_array($formerRole,['owner','admin'],true)) {
   abort_unless($this->isOwner($r),403,'Only a Company Owner may delete a former Owner or Administrator account.');
  }
  if($formerRole==='owner') {
   $otherOwners=$company->users()->wherePivot('is_active',true)->wherePivot('role_code','owner')->where('users.id','!=',$user)->count();
   abort_if($otherOwners===0,409,'The company must retain at least one active Owner before account deletion.');
  }

  try {
   $archive=$archives->archiveAndDelete((int)$company->id,$user,(int)$r->user()->id);
  } catch(Throwable $exception) {
   report($exception);
   return back()->withErrors(['account'=>'Account deletion was stopped. No login was removed. '.$exception->getMessage()]);
  }

  $message = !empty($archive['identity_tombstone_retained'])
   ? 'The login has been deactivated and its identity anonymised because a preserved historical record requires this user reference: '
   : 'Account deleted after its encrypted company data archive was written: ';
  return redirect()->route('company.users.index')->with('status',
   $message.$archive['filename'].' · SHA-256 '.$archive['sha256'].'. Archived related rows: '.$archive['total_related_rows'].'.');
 }

 public function updatePermissions(Request $r,int $user) {
  $company=$this->company($r);
  $target=$company->users()->where('users.id',$user)->firstOrFail();
  $allowed=CompanyPermissionMap::userGrantablePermissions();
  $d=$r->validate(['permissions'=>['nullable','array','max:100'],'permissions.*'=>['string',Rule::in($allowed)]]);
  $selected=array_values(array_unique($d['permissions']??[]));
  $notDelegable=array_values(array_filter($selected,fn($permission)=>!CompanyAuthorizer::hasPermission($r,$permission)));
  if($notDelegable!==[]) throw ValidationException::withMessages(['permissions'=>'You can only grant permissions already included in your own company role.']);
  if(in_array($target->pivot->role_code,['owner','admin'],true)) {
   throw ValidationException::withMessages(['permissions'=>'Company owners and administrators receive their authority through their company role, not individual overrides.']);
  }
  DB::transaction(function() use($company,$target,$selected,$r) {
   DB::table('company_user_permissions')->where('company_id',$company->id)->where('user_id',$target->id)->delete();
   if($selected!==[]) {
    $now=now();
    DB::table('company_user_permissions')->insert(array_map(fn($permission)=>[
     'company_id'=>$company->id,'user_id'=>$target->id,'permission_code'=>$permission,
     'effect'=>'allow','granted_by'=>$r->user()->id,'created_at'=>$now,'updated_at'=>$now,
    ],$selected));
   }
   DB::table('audit_events')->insert([
    'company_id'=>$company->id,'user_id'=>$r->user()->id,'event'=>'COMPANY USER MODULE PERMISSIONS UPDATED',
    'auditable_type'=>'users','auditable_id'=>$target->id,
    'before_data'=>null,'after_data'=>json_encode(['permissions'=>$selected]),
    'ip_address'=>$r->ip(),'created_at'=>now(),
   ]);
  });
  return back()->with('status','Employee module access has been updated.');
 }
 public function revokeInvitation(Request $r,int $invitation) {
  $company=$this->company($r);
  $n=DB::table('company_invitations')->where('company_id',$company->id)->where('id',$invitation)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
  abort_unless($n===1,404); return back()->with('status','Invitation revoked.');
 }

 public function accountArchives(Request $r) {
  $company=$this->company($r,false);
  CompanyAuthorizer::requirePermission($r,'system.users.delete');
  $archives=DB::table('company_user_account_archives')
   ->where('company_id',$company->id)
   ->orderByDesc('created_at')
   ->paginate(30);
  return view('companies.account-archives',[
   'company'=>$company,
   'archives'=>$archives,
  ]);
 }

 public function downloadAccountArchive(Request $r,int $archive) {
  $company=$this->company($r,false);
  CompanyAuthorizer::requirePermission($r,'system.users.delete');
  $record=DB::table('company_user_account_archives')
   ->where('company_id',$company->id)
   ->where('id',$archive)
   ->first();
  abort_unless($record,404);

  $filename=(string)$record->archive_filename;
  abort_unless(
   basename($filename)===$filename
    && preg_match('/^anerp-user-[0-9]+-[0-9]{8}-[0-9]{6}-[a-z0-9]{6}\\.json\\.gz\\.enc$/',$filename)===1,
   404
  );

  $configuredExternal=(string)config('anerp.account_archive_external_path','');
  $directory=$record->destination==='external'
   ? $configuredExternal
   : storage_path('app/private/account-archives');
  abort_unless($directory!=='' && is_dir($directory) && !is_link($directory),404);
  $realDirectory=realpath($directory);
  abort_unless($realDirectory!==false,404);
  $path=$realDirectory.DIRECTORY_SEPARATOR.$filename;
  abort_unless(is_file($path) && !is_link($path) && is_readable($path),404);
  $realFile=realpath($path);
  abort_unless($realFile!==false && dirname($realFile)===$realDirectory,404);

  $actualHash=hash_file('sha256',$realFile);
  abort_unless(is_string($actualHash) && hash_equals((string)$record->sha256,$actualHash),409,
   'The account archive checksum does not match the recorded manifest. Do not download or use this archive.');
  abort_unless(filesize($realFile)>0,409,'The account archive file is empty.');

  $response=response()->download($realFile,$filename,[
   'Content-Type'=>'application/octet-stream',
  ]);
  // BinaryFileResponse may normalise cacheability; set the final policy after
  // its constructor so encrypted employee archives are never publicly cacheable.
  $response->headers->set('Cache-Control','no-store, private');
  $response->headers->set('X-Content-Type-Options','nosniff');
  return $response;
 }

 public function restoreAccountArchive(Request $r,int $archive,CompanyUserArchiveRestoreService $restorer) {
  $company=$this->company($r,false);
  CompanyAuthorizer::requirePermission($r,'system.users.delete');
  $data=$r->validate(['confirmation'=>['required','string','max:255']]);
  $record=DB::table('company_user_account_archives')
   ->where('company_id',$company->id)
   ->where('id',$archive)
   ->first();
  abort_unless($record,404);
  abort_if($record->restored_at,409,'This account archive has already been restored.');
  $expected='RESTORE ACCOUNT '.$record->target_email;
  abort_unless(hash_equals($expected,$data['confirmation']),422,
   'Type RESTORE ACCOUNT followed by the archived email address to confirm recovery.');
  try {
   app(\App\Services\LicenseEntitlementGuard::class)->assertUserCapacityFor($r,(int)$company->id);
   $result=$restorer->restore((int)$company->id,$archive,(int)$r->user()->id);
   $mailStatus=$result['password_reset_status']??'unknown';
   $message='Account and related records restored with the restricted Former Employee role. Assign a new operational role explicitly.';
   if($mailStatus===Password::RESET_LINK_SENT) {
    $message.=' A time-limited password recovery link was accepted by the company SMTP transport.';
   } else {
    $message.=' The account was restored, but password recovery email was not accepted ('.$mailStatus.'). The user can use Forgot password after company SMTP is corrected.';
   }
   return back()->with('status',$message);
  } catch(Throwable $e) {
   report($e);
   return back()->withErrors(['archive'=>'Archive restoration failed safely: '.$e->getMessage()]);
  }
 }

 public function audit(Request $r) {
  CompanyAuthorizer::requireRole($r,['owner','admin']);
  $company=$this->company($r); CompanyAuthorizer::requirePermission($r,'audit.view');
  $events=DB::table('audit_events')->leftJoin('users','users.id','=','audit_events.user_id')->where('audit_events.company_id',$company->id)->orderByDesc('audit_events.created_at')->select(['audit_events.id','audit_events.event','audit_events.auditable_type','audit_events.auditable_id','audit_events.before_data','audit_events.after_data','audit_events.ip_address','audit_events.created_at','audit_events.module_key','audit_events.submodule_key','audit_events.action_key','audit_events.outcome','audit_events.actor_role_code','users.name as actor_name'])->paginate(30);
  return view('companies.audit',['company'=>$company,'events'=>$events]);
 }
}

