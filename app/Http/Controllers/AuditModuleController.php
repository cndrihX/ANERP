<?php
namespace App\Http\Controllers;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AuditModuleController extends Controller
{
 private const LABELS=[
  'finance'=>'Finance & Accounting','hr'=>'Human Resources','payroll'=>'Payroll','sales'=>'Sales & POS',
  'inventory'=>'Inventory & Warehousing','procurement'=>'Procurement & Suppliers','merchandising'=>'Merchandising','users'=>'Users & Memberships',
  'system'=>'System & Security','reports'=>'Reporting & Exports',
 ];
 private function allowedScopes(Request $r): array {
  return array_values(array_filter(CompanyModuleCatalog::auditScopes(),
   static fn(string $s):bool=>CompanyAuthorizer::hasPermission($r,'audit.view.'.$s)));
 }
 public function index(Request $r) {
  $companyId=CompanyAuthorizer::activeCompanyId($r); $scopes=$this->allowedScopes($r);
  abort_if($scopes===[],403,'No audit departments have been assigned to your role.');
  $counts=DB::table('audit_events')->where('company_id',$companyId)->whereIn('module_key',$scopes)
   ->select('module_key',DB::raw('COUNT(*) as event_count'),DB::raw('MAX(created_at) as latest_event'))
   ->groupBy('module_key')->get()->keyBy('module_key');
  $items=array_map(static fn(string $s):array=>[
   'key'=>$s,'label'=>self::LABELS[$s],'count'=>(int)($counts[$s]->event_count??0),
   'latest'=>$counts[$s]->latest_event??null,
  ],$scopes);
  return view('audit.index',['company'=>$r->attributes->get('activeCompany'),'items'=>$items]);
 }
 public function show(Request $r,string $scope) {
  abort_unless(in_array($scope,CompanyModuleCatalog::auditScopes(),true),404);
  CompanyAuthorizer::requirePermission($r,'audit.view.'.$scope);

  $filters=$r->validate([
   'q'=>['nullable','string','max:150'],
   'actor'=>['nullable','string','max:150'],
   'role'=>['nullable','string','max:80'],
   'action'=>['nullable','string','max:40'],
   'outcome'=>['nullable','string','max:40'],
   'record_id'=>['nullable','integer','min:1'],
   'from'=>['nullable','date'],
   'to'=>['nullable','date','after_or_equal:from'],
  ]);

  $query=DB::table('audit_events')
   ->leftJoin('users','users.id','=','audit_events.user_id')
   ->where('audit_events.company_id',CompanyAuthorizer::activeCompanyId($r))
   ->where('audit_events.module_key',$scope);

  if(!empty($filters['actor'])) {
   $actor='%'.$filters['actor'].'%';
   $query->where(function($q)use($actor){
    $q->where('users.name','ilike',$actor)
     ->orWhere('users.email','ilike',$actor)
     ->orWhereRaw("audit_events.after_data->>'actor_name' ILIKE ?",[$actor])
     ->orWhereRaw("audit_events.after_data->>'actor_email' ILIKE ?",[$actor]);
   });
  }
  if(!empty($filters['role'])) $query->where('audit_events.actor_role_code',$filters['role']);
  if(!empty($filters['action'])) $query->where('audit_events.action_key',$filters['action']);
  if(!empty($filters['outcome'])) $query->where('audit_events.outcome',$filters['outcome']);
  if(!empty($filters['record_id'])) $query->where('audit_events.auditable_id',(int)$filters['record_id']);
  if(!empty($filters['from'])) $query->whereDate('audit_events.created_at','>=',$filters['from']);
  if(!empty($filters['to'])) $query->whereDate('audit_events.created_at','<=',$filters['to']);
  if(!empty($filters['q'])) {
   $term='%'.$filters['q'].'%';
   $query->where(function($q)use($term){
    $q->where('audit_events.event','ilike',$term)
     ->orWhere('audit_events.route_name','ilike',$term)
     ->orWhere('audit_events.auditable_type','ilike',$term)
     ->orWhereRaw('audit_events.after_data::text ILIKE ?',[$term]);
   });
  }

  $events=$query->orderByDesc('audit_events.created_at')
   ->select([
    'audit_events.id','audit_events.event','audit_events.auditable_type','audit_events.auditable_id',
    'audit_events.ip_address','audit_events.created_at','audit_events.submodule_key','audit_events.action_key',
    'audit_events.outcome','audit_events.http_method','audit_events.route_name','audit_events.actor_role_code',
    'audit_events.after_data','audit_events.before_data',
    DB::raw("COALESCE(users.name, audit_events.after_data->>'actor_name', 'System / deleted user') as actor_name"),
    DB::raw("COALESCE(users.email, audit_events.after_data->>'actor_email') as actor_email"),
   ])->paginate(30)->withQueryString();

  $roles=DB::table('audit_events')->where('company_id',CompanyAuthorizer::activeCompanyId($r))
   ->where('module_key',$scope)->whereNotNull('actor_role_code')->distinct()->orderBy('actor_role_code')->pluck('actor_role_code');
  $actions=DB::table('audit_events')->where('company_id',CompanyAuthorizer::activeCompanyId($r))
   ->where('module_key',$scope)->whereNotNull('action_key')->distinct()->orderBy('action_key')->pluck('action_key');
  $outcomes=DB::table('audit_events')->where('company_id',CompanyAuthorizer::activeCompanyId($r))
   ->where('module_key',$scope)->whereNotNull('outcome')->distinct()->orderBy('outcome')->pluck('outcome');

  return view('audit.show',[
   'company'=>$r->attributes->get('activeCompany'),
   'scope'=>$scope,
   'scopeLabel'=>self::LABELS[$scope],
   'events'=>$events,
   'filters'=>$filters,
   'roles'=>$roles,
   'actions'=>$actions,
   'outcomes'=>$outcomes,
  ]);
 }

 public function export(Request $r,string $scope)
 {
  abort_unless(in_array($scope,CompanyModuleCatalog::auditScopes(),true),404);
  CompanyAuthorizer::requirePermission($r,'audit.view.'.$scope);
  $filters=$r->validate([
   'q'=>['nullable','string','max:150'],
   'actor'=>['nullable','string','max:150'],
   'role'=>['nullable','string','max:80'],
   'action'=>['nullable','string','max:40'],
   'outcome'=>['nullable','string','max:40'],
   'record_id'=>['nullable','integer','min:1'],
   'from'=>['nullable','date'],
   'to'=>['nullable','date','after_or_equal:from'],
  ]);
  $query=DB::table('audit_events')
   ->leftJoin('users','users.id','=','audit_events.user_id')
   ->where('audit_events.company_id',CompanyAuthorizer::activeCompanyId($r))
   ->where('audit_events.module_key',$scope);
  if(!empty($filters['actor'])) {
   $actor='%'.$filters['actor'].'%';
   $query->where(function($q)use($actor){
    $q->where('users.name','ilike',$actor)
     ->orWhere('users.email','ilike',$actor)
     ->orWhereRaw("audit_events.after_data->>'actor_name' ILIKE ?",[$actor])
     ->orWhereRaw("audit_events.after_data->>'actor_email' ILIKE ?",[$actor]);
   });
  }
  if(!empty($filters['role'])) $query->where('audit_events.actor_role_code',$filters['role']);
  if(!empty($filters['action'])) $query->where('audit_events.action_key',$filters['action']);
  if(!empty($filters['outcome'])) $query->where('audit_events.outcome',$filters['outcome']);
  if(!empty($filters['record_id'])) $query->where('audit_events.auditable_id',(int)$filters['record_id']);
  if(!empty($filters['from'])) $query->whereDate('audit_events.created_at','>=',$filters['from']);
  if(!empty($filters['to'])) $query->whereDate('audit_events.created_at','<=',$filters['to']);
  if(!empty($filters['q'])) {
   $term='%'.$filters['q'].'%';
   $query->where(function($q)use($term){
    $q->where('audit_events.event','ilike',$term)
     ->orWhere('audit_events.route_name','ilike',$term)
     ->orWhere('audit_events.auditable_type','ilike',$term)
     ->orWhereRaw('audit_events.after_data::text ILIKE ?',[$term]);
   });
  }
  $query->select([
   'audit_events.id','audit_events.event','audit_events.auditable_type','audit_events.auditable_id',
   'audit_events.ip_address','audit_events.created_at','audit_events.module_key','audit_events.submodule_key',
   'audit_events.action_key','audit_events.outcome','audit_events.http_method','audit_events.route_name',
   'audit_events.actor_role_code','audit_events.before_data','audit_events.after_data',
   DB::raw("COALESCE(users.name, audit_events.after_data->>'actor_name', 'System / deleted user') as actor_name"),
   DB::raw("COALESCE(users.email, audit_events.after_data->>'actor_email') as actor_email"),
  ])->orderBy('audit_events.id');

  return response()->streamDownload(static function()use($query):void {
   $stream=fopen('php://output','wb');
   if($stream===false) return;
   fwrite($stream,"\xEF\xBB\xBF");
   fputcsv($stream,[
    'Event ID','Timestamp','Department','Submodule','Actor','Actor Email','Role at Time',
    'Action','Outcome','HTTP Method','Route','Record Type','Record ID','IP Address',
    'Before Snapshot (redacted)','After / Operation Details (redacted)',
   ]);
   $cell=static function(mixed $value):string {
    if($value===null) return '';
    $text=is_string($value)?$value:(is_scalar($value)?(string)$value:json_encode($value,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));
    return preg_match('/^[\x00-\x20]*[=+\-@]/',$text)===1 ? "'".$text : $text;
   };
   $query->chunkById(500,function($rows)use($stream,$cell):void {
    foreach($rows as $row) {
     fputcsv($stream,[
      $cell($row->id),$cell($row->created_at),$cell($row->module_key),$cell($row->submodule_key),
      $cell($row->actor_name),$cell($row->actor_email),$cell($row->actor_role_code),
      $cell($row->action_key),$cell($row->outcome),$cell($row->http_method),$cell($row->route_name),
      $cell($row->auditable_type),$cell($row->auditable_id),$cell($row->ip_address),
      $cell($row->before_data),$cell($row->after_data),
     ]);
    }
   },'audit_events.id','id');
   fclose($stream);
  },'anerp-audit-'.$scope.'.csv',[
   'Content-Type'=>'text/csv; charset=UTF-8',
   'Cache-Control'=>'private, no-store, max-age=0',
   'X-Content-Type-Options'=>'nosniff',
  ]);
 }

}