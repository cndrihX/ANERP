<?php

namespace App\Services;

use Illuminate\Http\Request;

final class CompanyAuditRecorder
{
    /**
     * Attach a redacted domain-state observation to the current request's
     * append-only audit event. This complements the generic SQL write-attempt
     * observer with business identifiers and state transitions.
     *
     * Observations are made inside the request and are not, by themselves,
     * proof that the surrounding database transaction committed.
     */
    public function record(
        Request $request,
        string $table,
        string $operation,
        int $companyId,
        ?int $branchId,
        array $recordIds,
        ?array $before,
        ?array $after,
        ?string $reference = null
    ): void {
        if (!$request->attributes->get('anerp.audit.capture_database_writes', false)) {
            return;
        }

        $allowedOperations = ['insert', 'update', 'delete', 'approve', 'post', 'file', 'cancel', 'reverse'];
        if (!in_array($operation, $allowedOperations, true)) {
            return;
        }

        $ids = array_values(array_filter($recordIds, static fn ($id): bool => is_int($id) || (is_string($id) && ctype_digit($id))));
        $snapshots = $request->attributes->get('anerp.audit.domain_write_snapshots', []);
        $snapshots[] = [
            'table' => preg_replace('/[^a-z0-9_]/i', '', $table),
            'operation' => $operation,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'record_ids' => $ids,
            'reference' => $reference,
            'before' => $before,
            'after' => $after,
            'observation_note' => 'Request-time domain snapshot; transaction commit is determined by the enclosing request outcome.',
        ];
        $request->attributes->set('anerp.audit.domain_write_snapshots', $snapshots);
    }
}
