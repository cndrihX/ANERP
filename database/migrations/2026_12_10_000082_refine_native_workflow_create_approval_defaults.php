<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // These draft/request creates already have native module approval
        // routes. Update only untouched defaults; preserve company-admin edits.
        $nativeWorkflowCreates = [
            ['finance', 'overview'],
            ['hr', 'leave'],
            ['payroll', 'runs'],
            ['sales', 'orders'],
            ['procurement', 'orders'],
            ['inventory', 'counts'],
        ];

        foreach ($nativeWorkflowCreates as [$module, $submodule]) {
            DB::table('company_approval_policies')
                ->where('module_key', $module)
                ->where('submodule_key', $submodule)
                ->where('action_key', 'create')
                ->where('approval_required', true)
                ->whereNull('updated_by')
                ->update(['approval_required' => false, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Do not restore the prior blanket approval setting automatically;
        // companies may have edited their policy after this migration.
    }
};
