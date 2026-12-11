<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
/** Applies an encrypted tenant SMTP profile to this request; does not modify the host. */
final class ApplyCompanyMailSettings {
 private static ?array $baseMail = null;
 private static ?string $baseTimezone = null;
 public function handle(Request $r,Closure $next):Response {
  if (self::$baseTimezone === null) self::$baseTimezone = (string) config('app.timezone', 'UTC');
  Config::set('app.timezone', self::$baseTimezone);
  date_default_timezone_set(self::$baseTimezone);
  if (self::$baseMail === null) self::$baseMail = [
   'default'=>config('mail.default'),'smtp'=>config('mail.mailers.smtp',[]),'from'=>config('mail.from',[]),
  ];
  Config::set('mail.default',self::$baseMail['default']);
  Config::set('mail.mailers.smtp',self::$baseMail['smtp']);
  Config::set('mail.from',self::$baseMail['from']);
  app('mail.manager')->purge('smtp');
  $company=$r->attributes->get('activeCompany');
  if($company&&Schema::hasTable('company_system_settings')) {
   $raw=DB::table('company_system_settings')->where('company_id',$company->id)->value('settings');
   $settings=is_array($raw)?$raw:(json_decode((string)$raw,true)?:[]);
   $timezone=$settings['clock']['timezone']??$company->timezone??null;
   if (is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
    Config::set('app.timezone',$timezone);
    date_default_timezone_set($timezone);
   }
   $smtp=$settings['smtp']??[];
   if(!empty($smtp['host'])&&!empty($smtp['from_address'])) {
    $password=''; if(!empty($smtp['password_encrypted'])) {
     try{$password=Crypt::decryptString((string)$smtp['password_encrypted']);}catch(Throwable){$password='';}
    }
    Config::set('mail.default','smtp');
    Config::set('mail.mailers.smtp',array_merge(config('mail.mailers.smtp',[]),[
     'transport'=>'smtp','host'=>$smtp['host'],'port'=>(int)($smtp['port']??587),
     'encryption'=>($smtp['encryption']??'tls')==='none'?null:($smtp['encryption']??'tls'),
     'username'=>$smtp['username']??null,'password'=>$password,'timeout'=>15,
    ]));
    Config::set('mail.from',['address'=>$smtp['from_address'],'name'=>$smtp['from_name']??'ANERP']);
    app('mail.manager')->purge('smtp');
   }
  }
  return $next($r);
 }
}