<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class WorkspaceController extends Controller
{
    /**
     * Return only shortcuts the active role is allowed to see.
     *
     * @return array{0:array,1:array}
     */
    private function accessibleModules(Request $request): array
    {
        $modules = [];
        $links = [];

        foreach (CompanyModuleCatalog::all() as $module) {
            $visibleSubmodules = [];
            foreach ($module['submodules'] as $submodule) {
                // Internal operation scopes can have independent CRUD grants
                // without creating duplicate shortcuts to the same overview page.
                if (($submodule['workspace'] ?? true) !== true) continue;

                $permissions = $submodule['view'] ?? [];
                $visible = $permissions !== [] && collect($permissions)->every(
                    static fn (string $permission): bool => CompanyAuthorizer::hasPermission($request, $permission)
                );
                if (!$visible || !Route::has($submodule['route'])) continue;

                $visibleSubmodules[] = $submodule;
                $links[$submodule['route']] = [
                    'label' => $submodule['name'],
                    'module' => $module['name'],
                ];
            }

            if ($visibleSubmodules !== []) {
                $module['visibleSubmodules'] = collect($visibleSubmodules);
                $modules[] = $module;
            }
        }

        return [$modules, $links];
    }

    public function index(Request $request)
    {
        [$modules, $links] = $this->accessibleModules($request);
        $companyId = (int) ($request->attributes->get('activeCompany')?->id ?? 0);
        $userId = (int) $request->user()->id;

        $favorites = DB::table('workspace_favorites')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->orderBy('label')
            ->get()
            ->filter(static fn (object $favorite): bool => isset($links[$favorite->route_name]) && Route::has($favorite->route_name))
            ->values();

        return view('dashboard', [
            'activeCompany' => $request->attributes->get('activeCompany'),
            'modules' => $modules,
            'workspaceFavorites' => $favorites,
            'favoriteRouteNames' => $favorites->pluck('route_name')->all(),
        ]);
    }

    public function storeFavorite(Request $request)
    {
        $data = $request->validate([
            'route_name' => ['required', 'string', 'max:180'],
        ]);

        [, $links] = $this->accessibleModules($request);
        $routeName = (string) $data['route_name'];
        abort_unless(isset($links[$routeName]) && Route::has($routeName), 403, 'You cannot pin a shortcut you do not have permission to access.');

        $companyId = (int) ($request->attributes->get('activeCompany')?->id ?? 0);
        $userId = (int) $request->user()->id;
        $existing = DB::table('workspace_favorites')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->whereIn('route_name', array_keys($links))
            ->count();

        if ($existing >= 12 && !DB::table('workspace_favorites')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('route_name', $routeName)
            ->exists()) {
            return back()->withErrors(['favorite' => 'You can pin up to 12 shortcuts. Remove one before adding another.']);
        }

        DB::table('workspace_favorites')->insertOrIgnore([
            'company_id' => $companyId,
            'user_id' => $userId,
            'route_name' => $routeName,
            'label' => $links[$routeName]['label'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', $links[$routeName]['label'] . ' pinned to your workspace.');
    }

    public function destroyFavorite(Request $request, int $favorite)
    {
        $deleted = DB::table('workspace_favorites')
            ->where('company_id', (int) ($request->attributes->get('activeCompany')?->id ?? 0))
            ->where('user_id', (int) $request->user()->id)
            ->where('id', $favorite)
            ->delete();

        abort_unless($deleted === 1, 404);

        return back()->with('status', 'Workspace shortcut removed.');
    }
}
