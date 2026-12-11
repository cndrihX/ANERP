<?php

namespace App\Http\Controllers;

use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CompanyNotificationController extends Controller
{
    public function providerReceipt(Request $request, int $company, CompanyNotificationService $notifications)
    {
        $rawBody = $request->getContent();
        if ($rawBody === '' || strlen($rawBody) > 16384) {
            return response()->json(['accepted' => false], 400);
        }
        $payload = json_decode($rawBody, true);
        $channel = is_array($payload) ? (string) ($payload['channel'] ?? '') : '';
        if (!in_array($channel, ['email', 'sms'], true)) {
            return response()->json(['accepted' => false], 400);
        }
        $accepted = $notifications->applyProviderReceipt(
            $company,
            $channel,
            $rawBody,
            (string) $request->header('X-ANERP-Signature', '')
        );
        return $accepted
            ? response()->json(['accepted' => true], 202)
            : response()->json(['accepted' => false], 401);
    }

    public function index(Request $request)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:read,unread'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $notificationQuery = DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $request->user()->id);

        if (!empty($filters['q'])) {
            $term = '%' . $filters['q'] . '%';
            $notificationQuery->where(function ($query) use ($term): void {
                $query->where('title', 'ilike', $term)
                    ->orWhere('message', 'ilike', $term)
                    ->orWhere('type', 'ilike', $term);
            });
        }
        if (!empty($filters['type'])) $notificationQuery->where('type', $filters['type']);
        if (($filters['status'] ?? null) === 'unread') $notificationQuery->whereNull('read_at');
        if (($filters['status'] ?? null) === 'read') $notificationQuery->whereNotNull('read_at');
        if (!empty($filters['from'])) $notificationQuery->whereDate('created_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $notificationQuery->whereDate('created_at', '<=', $filters['to']);

        $notifications = $notificationQuery->orderByDesc('created_at')->paginate(30)->withQueryString();
        $types = DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $request->user()->id)
            ->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => app(CompanyNotificationService::class)->unreadCount($companyId, (int) $request->user()->id),
            'filters' => $filters,
            'types' => $types,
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
