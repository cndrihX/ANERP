<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BulkExportController extends Controller
{
    private const DATASETS = [
        'employee' => [
            'table' => 'employees', 'permission' => 'hr.view', 'title' => 'Employee directory',
            'columns' => ['employee_number', 'first_name', 'last_name', 'department', 'job_title', 'email', 'phone', 'status'],
        ],
        'product' => [
            'table' => 'products', 'permission' => 'inventory.view', 'title' => 'Product catalogue',
            'columns' => ['sku', 'name', 'unit', 'standard_cost', 'selling_price', 'fee', 'barcode', 'is_active'],
        ],
        'supplier' => [
            'table' => 'suppliers', 'permission' => 'procurement.view', 'title' => 'Supplier directory',
            'columns' => ['code', 'name', 'email', 'phone', 'is_active'],
        ],
        'customer_invoice' => [
            'table' => 'customer_invoices', 'permission' => 'finance.view', 'title' => 'Customer invoices',
            'columns' => ['invoice_number', 'invoice_date', 'due_date', 'status', 'amount', 'currency', 'description'],
        ],
    ];

    public function export(Request $request)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $data = $request->validate([
            'entity_type' => ['required', Rule::in(array_keys(self::DATASETS))],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'action' => ['required', Rule::in(['excel', 'pdf', 'print', 'email'])],
            'recipient' => ['required_if:action,email', 'nullable', 'email', 'max:255'],
        ]);
        $dataset = self::DATASETS[$data['entity_type']];
        CompanyAuthorizer::requirePermission($request, $dataset['permission']);
        CompanyAuthorizer::requirePermission($request, 'reports.export');

        $rows = DB::table($dataset['table'])->where('company_id', $companyId)
            ->whereIn('id', $data['ids'])->orderBy('id')->get($dataset['columns']);
        abort_if($rows->isEmpty(), 404, 'No selected records were found in the active company.');

        $columns = $dataset['columns'];
        $records = $rows->map(fn ($row) => (array) $row)->all();
        $filename = $data['entity_type'] . '-export-' . now()->format('Ymd-His');

        if ($data['action'] === 'email') {
            $stream = fopen('php://temp', 'w+');
            fputcsv($stream, $columns);
            foreach ($records as $record) {
                fputcsv($stream, array_map(fn ($key) => $record[$key] ?? '', $columns));
            }
            rewind($stream);
            $csv = stream_get_contents($stream) ?: '';
            fclose($stream);
            Mail::raw('Your selected ANERP records are attached as a CSV file that can be opened in Excel.', function ($message) use ($data, $dataset, $csv, $filename): void {
                $message->to($data['recipient'])
                    ->subject($dataset['title'] . ' export')
                    ->attachData($csv, $filename . '.csv', ['mime' => 'text/csv']);
            });
            return back()->with('status', 'Selected records were emailed through the company-configured SMTP service.');
        }

        if ($data['action'] === 'pdf' || $data['action'] === 'print') {
            return view('exports.print', [
                'title' => $dataset['title'], 'columns' => $columns, 'records' => $records,
                'company' => $request->attributes->get('activeCompany'),
                'saveAsPdf' => $data['action'] === 'pdf',
            ]);
        }

        return new StreamedResponse(function () use ($columns, $records): void {
            $output = fopen('php://output', 'w');
            fwrite($output, chr(239) . chr(187) . chr(191));
            fputcsv($output, $columns);
            foreach ($records as $record) {
                fputcsv($output, array_map(fn ($key) => $record[$key] ?? '', $columns));
            }
            fclose($output);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
