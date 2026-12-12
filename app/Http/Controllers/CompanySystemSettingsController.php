<?php
namespace App\Http\Controllers;
use App\Services\LicenseClient;
use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\Artisan;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;
final class CompanySystemSettingsController extends Controller {
 private function company(Request $r, bool $manage = true):object {
  CompanyAuthorizer::requirePermission($r,$manage?'company.settings.manage':'crud.company.system-settings.read');
  CompanyAuthorizer::requireCompanyWideAccess($r);
  return $r->attributes->get('activeCompany');
 }
 private function stored(int $id):array {
  $raw=DB::table('company_system_settings')->where('company_id',$id)->value('settings');
  return is_array($raw)?$raw:(json_decode((string)$raw,true)?:[]);
 }
 public function index(Request $r,LicenseClient $license,DatabaseBackupService $backups) {
  $company=$this->company($r,false); $settings=$this->stored((int)$company->id); $lic=$license->status(false); $licenseDiagnostics=$license->diagnostics();
  $dbOk=false; try{DB::select('SELECT 1');$dbOk=true;}catch(Throwable){}
  $storage=storage_path();$free=is_dir($storage)?@disk_free_space($storage):false;$total=is_dir($storage)?@disk_total_space($storage):false;
  $settings['smtp']['password_configured']=!empty($settings['smtp']['password_encrypted']);unset($settings['smtp']['password_encrypted']);
  $settings['notifications']['sms_token_configured']=!empty($settings['notifications']['sms_token_encrypted']);
  $settings['notifications']['delivery_webhook_secret_configured']=!empty($settings['notifications']['delivery_webhook_secret_encrypted']);
  unset($settings['notifications']['sms_token_encrypted'],$settings['notifications']['delivery_webhook_secret_encrypted']);
  return view('companies.system-settings',['company'=>$company,'settings'=>$settings,
   'licenseDiagnostics'=>$licenseDiagnostics,'licenseState'=>['active'=>(bool)($lic['active']??false),'reason'=>$lic['reason']??null,
    'company'=>$lic['claims']['companyName']??$company->name,
    'expires_at'=>isset($lic['claims']['exp'])?date('Y-m-d',(int)$lic['claims']['exp']):null],
   'health'=>['database'=>$dbOk,'storage_writable'=>is_writable($storage),
    'storage_free_gb'=>is_numeric($free)?round($free/1073741824,1):null,
    'storage_total_gb'=>is_numeric($total)?round($total/1073741824,1):null,
    'php'=>PHP_VERSION,'laravel'=>app()->version(),'hostname'=>gethostname()?:'Unknown'],
   'timezones'=>timezone_identifiers_list(),
   'backups'=>$backups->listBackups(),
   'scheduledJobs'=>(function(){Artisan::call('schedule:list');return trim(Artisan::output());})(),
   'canBackupDatabase'=>CompanyAuthorizer::hasPermission($r,'system.backup.run'),
   'canRestoreDatabase'=>CompanyAuthorizer::hasPermission($r,'system.database.restore'),
   'canRepairDatabase'=>CompanyAuthorizer::hasPermission($r,'system.database.repair'),
   'canClearCache'=>CompanyAuthorizer::hasPermission($r,'system.cache.clear'),
   'canPingNetwork'=>CompanyAuthorizer::hasPermission($r,'system.network.diagnostics'),
   'canConfigureNetwork'=>CompanyAuthorizer::hasPermission($r,'system.network.configure'),
   'canViewSystemLogs'=>CompanyAuthorizer::hasPermission($r,'system.logs.view'),
   'canViewSchedule'=>CompanyAuthorizer::hasPermission($r,'system.scheduler.view'),
   'canRevalidateLicense'=>CompanyAuthorizer::hasPermission($r,'system.license.revalidate'),
   'canUpdateSettings'=>CompanyAuthorizer::hasPermission($r,'company.settings.manage')&&CompanyAuthorizer::hasPermission($r,'crud.company.system-settings.update'),
   'archiveExternalPath'=>config('anerp.account_archive_external_path'),
   'archiveExternalMounted'=>is_dir((string)config('anerp.account_archive_external_path'))&&is_writable((string)config('anerp.account_archive_external_path'))]);
 }
 public function update(Request $r) {
  $company=$this->company($r);
  $d=$r->validate([
   'smtp.host'=>['nullable','string','max:255'],'smtp.port'=>['nullable','integer','between:1,65535'],
   'smtp.encryption'=>['nullable',Rule::in(['tls','ssl','none'])],'smtp.username'=>['nullable','string','max:255'],
   'smtp.password'=>['nullable','string','max:255'],'smtp.clear_password'=>['nullable','boolean'],
   'smtp.from_address'=>['nullable','email','max:255'],'smtp.from_name'=>['nullable','string','max:120'],
   'network.hostname'=>['nullable','regex:/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*$/','max:253'],
   'network.interface'=>['nullable','regex:/^[A-Za-z0-9_.:-]{1,15}$/'],
   'network.ip_address'=>['nullable','ip'],'network.cidr'=>['nullable','integer','between:1,128'],
   'network.gateway'=>['nullable','ip'],'network.dns_primary'=>['nullable','ip'],'network.dns_secondary'=>['nullable','ip'],
   'clock.timezone'=>['required',Rule::in(timezone_identifiers_list())],
   'clock.ntp_enabled'=>['nullable','boolean'],'clock.ntp_servers'=>['nullable','string','max:500'],
   'notifications.sms_enabled'=>['nullable','boolean'],
   'notifications.sms_endpoint'=>['nullable','url','max:500'],
   'notifications.sms_token'=>['nullable','string','max:500'],
   'notifications.clear_sms_token'=>['nullable','boolean'],
   'notifications.delivery_webhook_secret'=>['nullable','string','min:32','max:500'],
   'notifications.clear_delivery_webhook_secret'=>['nullable','boolean'],
   'notifications.sms_sender'=>['nullable','string','max:40'],
   'backup.retention_days'=>['required','integer','between:1,365'],
   'backup.account_archive_destination'=>['required',Rule::in(['internal','external'])],
   'web.application_url'=>['nullable','url','max:255'],
   'business.primary_profile'=>['required',Rule::in(['retail','distribution','manufacturing','mining','construction','services'])],
   'business.profiles'=>['required','array','min:1','max:6'],
   'business.profiles.*'=>[Rule::in(['retail','distribution','manufacturing','mining','construction','services'])],
   'business.modules'=>['nullable','array','max:24'],
   'business.modules.*'=>[Rule::in(['pos','multi_store','warehouse_management','barcode_scanning','mobile_stocktake','cycle_counting','replenishment','merchandising','manufacturing','bom','quality_control','asset_maintenance','project_costing','field_service','equipment_rental','analytics','edi_integrations'])],
   'business.barcode_enabled'=>['nullable','boolean'],
   'business.mobile_stocktake_enabled'=>['nullable','boolean'],
   'business.offline_scanning_enabled'=>['nullable','boolean'],
   'business.blind_stocktake_enabled'=>['nullable','boolean'],
   'business.test_scanner_environment_enabled'=>['nullable','boolean'],
   'business.barcode_symbologies'=>['nullable','array','max:8'],
   'business.barcode_symbologies.*'=>[Rule::in(['EAN-8','EAN-13','UPC-A','UPC-E','CODE-128','CODE-39','ITF-14','QR'])],
  ]);
  $current=$this->stored((int)$company->id);$smtp=$d['smtp']??[];$old=$current['smtp']??[];
  $password=trim((string)($smtp['password']??''));$encrypted=$old['password_encrypted']??null;
  if(!empty($smtp['clear_password']))$encrypted=null;elseif($password!=='')$encrypted=Crypt::encryptString($password);
  unset($smtp['password'],$smtp['clear_password']);$smtp['password_encrypted']=$encrypted;
  $servers=preg_split('/[\\s,;]+/',trim((string)($d['clock']['ntp_servers']??'')),-1,PREG_SPLIT_NO_EMPTY);
  foreach($servers as $server){
   $valid=filter_var($server,FILTER_VALIDATE_IP)||preg_match('/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*$/',$server);
   if(!$valid)return back()->withErrors(['clock.ntp_servers'=>'Use valid NTP hostnames or IP addresses only.'])->withInput();
  }
  $oldNotifications=$current['notifications']??[];
  $notifications=$d['notifications']??[];
  $endpoint=trim((string)($notifications['sms_endpoint']??($oldNotifications['sms_endpoint']??'')));
  if($endpoint!==''){
   $parts=parse_url($endpoint);
   if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||empty($parts['host']))
    return back()->withErrors(['notifications.sms_endpoint'=>'SMS gateway endpoint must use HTTPS.'])->withInput();
  }
  $smsToken=trim((string)($notifications['sms_token']??''));
  $smsTokenEncrypted=$oldNotifications['sms_token_encrypted']??null;
  if(!empty($notifications['clear_sms_token']))$smsTokenEncrypted=null;
  elseif($smsToken!=='')$smsTokenEncrypted=Crypt::encryptString($smsToken);
  unset($notifications['sms_token'],$notifications['clear_sms_token']);
  $notifications['sms_token_encrypted']=$smsTokenEncrypted;
  $webhookSecret=trim((string)($notifications['delivery_webhook_secret']??''));
  $webhookSecretEncrypted=$oldNotifications['delivery_webhook_secret_encrypted']??null;
  if(!empty($notifications['clear_delivery_webhook_secret']))$webhookSecretEncrypted=null;
  elseif($webhookSecret!=='')$webhookSecretEncrypted=Crypt::encryptString($webhookSecret);
  unset($notifications['delivery_webhook_secret'],$notifications['clear_delivery_webhook_secret']);
  $notifications['delivery_webhook_secret_encrypted']=$webhookSecretEncrypted;
  $notifications['sms_enabled']=(bool)($notifications['sms_enabled']??false);
  $backupSettings=array_merge($current['backup']??[],$d['backup']??[]);
  $backupSettings['retention_days']=(int)$d['backup']['retention_days'];
  $backupSettings['account_archive_destination']=$d['backup']['account_archive_destination']??($current['backup']['account_archive_destination']??'internal');
  $businessInput=$d['business'];
  $businessOld=$current['business']??[];
  $profiles=array_values(array_unique($businessInput['profiles']));
  if(!in_array($businessInput['primary_profile'],$profiles,true))
   return back()->withErrors(['business.primary_profile'=>'The primary business profile must also be selected in enabled profiles.'])->withInput();
  $business=[
   'primary_profile'=>$businessInput['primary_profile'],
   'profiles'=>$profiles,
   'modules'=>array_values(array_unique($businessInput['modules']??[])),
   'barcode_enabled'=>(bool)($businessInput['barcode_enabled']??false),
   'mobile_stocktake_enabled'=>(bool)($businessInput['mobile_stocktake_enabled']??false),
   'offline_scanning_enabled'=>(bool)($businessInput['offline_scanning_enabled']??false),
   'blind_stocktake_enabled'=>(bool)($businessInput['blind_stocktake_enabled']??false),
   'test_scanner_environment_enabled'=>(bool)($businessInput['test_scanner_environment_enabled']??false),
   'barcode_symbologies'=>array_values(array_unique($businessInput['barcode_symbologies']??['EAN-13','CODE-128'])),
  ];
  if($business['mobile_stocktake_enabled']&&!$business['barcode_enabled'])
   return back()->withErrors(['business.mobile_stocktake_enabled'=>'Enable barcode scanning before enabling mobile stocktake.'])->withInput();
  $settings=['business'=>$business,'smtp'=>array_merge($old,$smtp),'notifications'=>array_merge($oldNotifications,$notifications),'network'=>$d['network']??[],
   'clock'=>['timezone'=>$d['clock']['timezone'],'ntp_enabled'=>(bool)($d['clock']['ntp_enabled']??false),'ntp_servers'=>$servers],
   'backup'=>$backupSettings,'web'=>$d['web']??[]];
  $createdAt=DB::table('company_system_settings')->where('company_id',$company->id)->value('created_at')?:now();
  $createdBy=DB::table('company_system_settings')->where('company_id',$company->id)->value('created_by')?:$r->user()->id;
  DB::table('company_system_settings')->updateOrInsert(['company_id'=>$company->id],[
   'settings'=>json_encode($settings,JSON_THROW_ON_ERROR),'created_by'=>$createdBy,
   'updated_by'=>$r->user()->id,'updated_at'=>now(),'created_at'=>$createdAt]);
  DB::table('companies')->where('id',$company->id)->update(['timezone'=>$d['clock']['timezone'],'updated_at'=>now()]);
  return redirect()->route('company.system-settings.index')->with('status','Settings saved. SMTP applies to subsequent company requests. IP/DNS/NTP values are staged for authorised server-console application.');
 }
 public function testSmtp(Request $r) {
  $company=$this->company($r);$d=$r->validate(['test_email'=>['required','email','max:255']]);
  $smtp=$this->stored((int)$company->id)['smtp']??[];
  abort_unless(!empty($smtp['host'])&&!empty($smtp['from_address']),422,'Save SMTP host and sender address before testing.');
  $password='';if(!empty($smtp['password_encrypted'])){try{$password=Crypt::decryptString((string)$smtp['password_encrypted']);}catch(Throwable){abort(422,'Saved SMTP password is unreadable. Re-enter it and save settings.');}}
  Config::set('mail.default','smtp');Config::set('mail.mailers.smtp',array_merge(config('mail.mailers.smtp',[]),[
   'transport'=>'smtp','host'=>$smtp['host'],'port'=>(int)($smtp['port']??587),
   'encryption'=>($smtp['encryption']??'tls')==='none'?null:($smtp['encryption']??'tls'),
   'username'=>$smtp['username']??null,'password'=>$password,'timeout'=>15]));
  Config::set('mail.from',['address'=>$smtp['from_address'],'name'=>$smtp['from_name']??'ANERP']);Mail::purge('smtp');
  try{Mail::mailer('smtp')->raw('This is an ANERP SMTP configuration test. No action is required.',function($m)use($d,$company){$m->to($d['test_email'])->subject('ANERP SMTP test — '.$company->name);});}
  catch(Throwable $e){report($e);return back()->withErrors(['smtp'=>'SMTP test failed. Check host, port, encryption, credentials and outbound firewall access.'])->withInput();}
  return back()->with('status','SMTP test message was accepted by the configured mail transport.');
 }
}