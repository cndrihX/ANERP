<?php
namespace App\Http\Controllers;
use App\Models\Product;
use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class ProductController extends Controller {
 public function index(Request $request) {
  CompanyAuthorizer::requirePermission($request,'inventory.view'); $companyId=CompanyAuthorizer::activeCompanyId($request);
  $products=Product::with('barcodeAliases')->where('company_id',$companyId)->orderBy('name')->paginate(25);
  $productAttachments=DB::table('company_record_attachments')->where('company_id',$companyId)->where('entity_type','product')->orderByDesc('created_at')->get()->groupBy('entity_id');
  return view('inventory.products.index',['products'=>$products,'company'=>$request->attributes->get('activeCompany'),'canManageBarcodes'=>CompanyAuthorizer::hasPermission($request,'inventory.barcode.manage'),'productAttachments'=>$productAttachments,'canExportRecords'=>CompanyAuthorizer::hasPermission($request,'reports.export')]);
 }
 public function store(Request $request) {
  CompanyAuthorizer::requirePermission($request,'inventory.manage'); $companyId=CompanyAuthorizer::activeCompanyId($request);
  $data=$request->validate([
   'sku'=>['required','string','max:80',Rule::unique('products')->where(fn($q)=>$q->where('company_id',$companyId))],
   'name'=>['required','string','max:255'],'barcode'=>['nullable','string','max:120'],
   'barcode_aliases'=>['nullable','string','max:4000'],'unit'=>['required','string','max:30'],
   'standard_cost'=>['required','numeric','min:0'],'selling_price'=>['required','numeric','min:0'],'fee'=>['nullable','numeric','min:0'],
   'weight_kg'=>['nullable','numeric','gt:0'],'volume_m3'=>['nullable','numeric','gt:0'],'track_stock'=>['sometimes','boolean'],
  ]);
  $primary=trim((string)($data['barcode']??''));
  if (($primary !== '' || trim((string)($data['barcode_aliases']??'')) !== '')
      && !CompanyAuthorizer::hasPermission($request,'inventory.barcode.manage')) {
   abort(403,'Your role does not grant barcode creation or management.');
  }
  $aliases=preg_split('/[\r\n,;]+/',(string)($data['barcode_aliases']??''),-1,PREG_SPLIT_NO_EMPTY);
  $codes=array_values(array_filter(array_map('trim',array_merge($primary!==''?[$primary]:[],$aliases))));
  if(count($codes)>21) throw ValidationException::withMessages(['barcode_aliases'=>'A product can have one primary barcode and up to 20 additional aliases.']);
  if(count($codes)!==count(array_unique($codes))) throw ValidationException::withMessages(['barcode_aliases'=>'The same barcode was entered more than once for this product.']);
  foreach($codes as $code) {
   if(strlen($code)>120) throw ValidationException::withMessages(['barcode_aliases'=>'Each barcode must be 120 characters or fewer.']);
   if(ctype_digit($code) && in_array(strlen($code),[8,12,13,14],true) && !self::validGtin($code)) throw ValidationException::withMessages(['barcode_aliases'=>"GTIN {$code} has an invalid check digit."]);
   if(DB::table('product_barcodes')->where('company_id',$companyId)->where('barcode',$code)->exists()) throw ValidationException::withMessages(['barcode_aliases'=>"Barcode {$code} is already assigned in this company."]);
  }
  unset($data['barcode_aliases']); $data['barcode']=$primary!==''?$primary:null; $data['company_id']=$companyId; $data['track_stock']=$request->boolean('track_stock'); $data['fee']=$data['fee']??0;
  DB::transaction(function() use($data,$codes,$primary,$companyId) {
   $product=Product::create($data);
   foreach($codes as $code) DB::table('product_barcodes')->insert([
    'company_id'=>$companyId,'product_id'=>$product->id,'barcode'=>$code,
    'barcode_type'=>$code===$primary?'primary':(ctype_digit($code) && in_array(strlen($code),[8,12,13,14],true)?'gtin':'alias'),
    'created_at'=>now(),'updated_at'=>now(),
   ]);
  });
  return redirect()->route('inventory.products.index')->with('status','Product created with '.count($codes).' barcode identifier(s).');
 }
 public function update(Request $request, Product $product, CompanyNotificationService $notifications) {
  CompanyAuthorizer::requirePermission($request,'inventory.manage');
  $companyId=CompanyAuthorizer::activeCompanyId($request);
  abort_unless((int)$product->company_id===$companyId,404);

  $data=$request->validate([
   'sku'=>['required','string','max:80',Rule::unique('products')->where(fn($q)=>$q->where('company_id',$companyId))->ignore($product->id)],
   'name'=>['required','string','max:255'],
   'unit'=>['required','string','max:30'],
   'standard_cost'=>['required','numeric','min:0'],
   'selling_price'=>['required','numeric','min:0'],
   'fee'=>['nullable','numeric','min:0'],
   'weight_kg'=>['nullable','numeric','gt:0'],
   'volume_m3'=>['nullable','numeric','gt:0'],
   'track_stock'=>['sometimes','boolean'],
   'is_active'=>['sometimes','boolean'],
  ]);
  $data['track_stock']=$request->boolean('track_stock');
  $data['is_active']=$request->boolean('is_active');
  $pricingChanged = (string) $data['sku'] !== (string) $product->sku
      || (float) $data['selling_price'] !== (float) $product->selling_price
      || (array_key_exists('fee', $data) && (float) $data['fee'] !== (float) ($product->fee ?? 0));

  // ApprovalController marks replay requests with a server-side request
  // attribute only after the pending request has passed the configured HOD
  // approval stages. The original requester is replayed to preserve the
  // original audit attribution, so their normal pricing grant must not be
  // re-evaluated here: the approval is the authorization for this exact write.
  // User input cannot set Request attributes, so this does not create a
  // client-controlled permission bypass.
  $approvalReplay = $request->attributes->get('approval_replay') === true;

  if ($pricingChanged && !$approvalReplay) {
      abort_unless(CompanyAuthorizer::hasPermission($request, 'sales.pricing.manage')
          || CompanyAuthorizer::hasPermission($request, 'merchandising.manage'), 403,
          'Your role does not have permission to change SKU, price or fee.');
  }

  if ($approvalReplay) {
      // Do not enqueue the native product-change approval a second time.
      // This request is already being executed from an approved generic
      // inventory/products update, and must apply the full validated payload
      // so the approval snapshot and guarded reversal reflect the real write.
      $product->fill($data)->save();

      return redirect()->route('inventory.products.index')
          ->with('status', 'Product details updated after approval.');
  }

  $request->merge([
      'sku' => $data['sku'],
      'selling_price' => $data['selling_price'],
      'fee' => $data['fee'] ?? ($product->fee ?? 0),
  ]);
  unset($data['sku'], $data['selling_price'], $data['fee']);
  $product->fill($data)->save();

  if ($pricingChanged) {
      return app(CompanyGovernanceController::class)->requestProductChange($request, (int) $product->id, $notifications);
  }

  return redirect()->route('inventory.products.index')->with('status','Product details updated. SKU, price and fee are changed only after HOD approval.');
 }

 public function generateBarcode(Request $request, Product $product) {
  CompanyAuthorizer::requirePermission($request,'inventory.barcode.manage');
  $companyId=CompanyAuthorizer::activeCompanyId($request);
  abort_unless((int)$product->company_id===$companyId,404);
  $barcode='ANERP-'.$companyId.'-'.$product->id.'-'.strtoupper(Str::random(6));
  DB::transaction(function() use($companyId,$product,$barcode) {
   DB::table('product_barcodes')->insert([
    'company_id'=>$companyId,'product_id'=>$product->id,'barcode'=>$barcode,'barcode_type'=>'alias',
    'created_at'=>now(),'updated_at'=>now(),
   ]);
   if(!$product->barcode) DB::table('products')->where('id',$product->id)->update(['barcode'=>$barcode,'updated_at'=>now()]);
  });
  return back()->with('status','Internal ANERP barcode generated: '.$barcode);
 }

 public function deleteBarcode(Request $request, int $barcode) {
  CompanyAuthorizer::requirePermission($request,'inventory.barcode.manage');
  $companyId=CompanyAuthorizer::activeCompanyId($request);
  $row=DB::table('product_barcodes')->where('company_id',$companyId)->where('id',$barcode)->first();
  abort_unless($row,404);
  DB::transaction(function() use($row,$companyId) {
   if(DB::table('products')->where('company_id',$companyId)->where('id',$row->product_id)->where('barcode',$row->barcode)->exists()) {
    DB::table('products')->where('company_id',$companyId)->where('id',$row->product_id)->update(['barcode'=>null,'updated_at'=>now()]);
   }
   DB::table('product_barcodes')->where('company_id',$companyId)->where('id',$row->id)->delete();
  });
  return back()->with('status','Barcode identifier removed from the product.');
 }

 private static function validGtin(string $value): bool {
  if(!preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/',$value)) return false;
  $digits=array_map('intval',str_split($value)); $check=array_pop($digits); $sum=0;
  foreach(array_reverse($digits) as $index=>$digit) $sum += $digit * ($index%2===0?3:1);
  return ((10-($sum%10))%10)===$check;
 }
}
