<?php
namespace App\Http\Controllers;
use App\Services\SandboxProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
final class SandboxPreviewController
{
    public function login(Request $request,SandboxProvisioningService $service): JsonResponse
    {
        $data=$request->validate(['email'=>['required','email'],'password'=>['required','string']]);
        $token=$service->authenticate($data['email'],$data['password']);
        return $token ? response()->json(['audience'=>'sandbox','access_token'=>$token,'token_type'=>'Bearer']) : response()->json(['message'=>'Invalid or expired sandbox credentials.'],401);
    }
    public function introspect(Request $request,SandboxProvisioningService $service): JsonResponse
    {
        $session=$service->validatePreviewSession((string)$request->bearerToken());
        return $session ? response()->json(['active'=>true,'audience'=>'sandbox','session'=>$session]) : response()->json(['active'=>false],401);
    }
    public function revoke(Request $request,SandboxProvisioningService $service): JsonResponse
    {
        $service->revokePreviewSession((string)$request->bearerToken());
        return response()->json(['revoked'=>true]);
    }
    public function changePassword(Request $request,SandboxProvisioningService $service): JsonResponse
    {
        $session=$service->validatePreviewSession((string)$request->bearerToken());
        abort_unless($session,401);
        $data=$request->validate(['password'=>['required','string','min:12','confirmed']]);
        $service->changeInitialPassword((int)$session['user_id'],$data['password']);
        return response()->json(['password_changed'=>true]);
    }
}