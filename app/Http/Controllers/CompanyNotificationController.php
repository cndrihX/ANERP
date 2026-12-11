<?php

namespace App\Http\Controllers;

use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CompanyNotificationController extends Controller
{
    public function index(Request $request)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $notifications = DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(30);

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => app(CompanyNotificationService::class)->unreadCount($companyId, (int) $request->user()->id),
        ]);
    }

    public function markRead(Request $request, int $notification, CompanyNotificationService $notifications)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $notifications->markRead($companyId, (int) $request->user()->id, $notification);
        return back()->with('status', 'Notification marked as read.');
    }

    public function markAllRead(Request $request)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
        return back()->with('status', 'All notifications marked as read.');
    }
}
