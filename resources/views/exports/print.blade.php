<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }} · ANERP</title>
<style>
body{font-family:Arial,sans-serif;color:#111827;margin:28px}header{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;margin-bottom:24px}.muted{color:#64748b;font-size:12px}.actions{display:flex;gap:8px;margin-bottom:18px}button{border:0;border-radius:999px;padding:10px 16px;background:#1d4ed8;color:#fff;font-weight:600}table{width:100%;border-collapse:collapse;font-size:12px}th,td{border-bottom:1px solid #e2e8f0;padding:9px;text-align:left;vertical-align:top}th{background:#f1f5f9}.footer{margin-top:20px;font-size:10px;color:#64748b}
@media print{body{margin:10mm}.actions{display:none}header{margin-bottom:12px}th{background:#e2e8f0!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body>
<header><div><div class="muted">{{ $company->name ?? 'ANERP Company' }}</div><h1>{{ $title }}</h1><div class="muted">Selected records · Generated {{ now()->format('d M Y H:i') }}</div></div><div class="muted">ANERP</div></header>
<div class="actions">
@if(($printers ?? collect())->isNotEmpty())<label class="muted">Configured printer <select id="companyPrinter" style="padding:8px;border:1px solid #cbd5e1;border-radius:8px">@foreach($printers as $printer)<option value="{{ $printer->id }}">{{ $printer->name }} · {{ $printer->hostname }} · {{ $printer->ip_address }}</option>@endforeach</select></label>@endif
<button onclick="window.print()">{{ $saveAsPdf ? 'Print / Save as PDF' : 'Print records' }}</button><button style="background:#475569" onclick="window.close()">Close</button></div>
<p class="muted">Choose the matching installed printer in your workstation print dialog. Browsers do not permit a website to silently route jobs to a network IP.</p>
<table><thead><tr>@foreach($columns as $column)<th>{{ str($column)->replace('_',' ')->title() }}</th>@endforeach</tr></thead><tbody>
@foreach($records as $record)<tr>@foreach($columns as $column)<td>{{ is_bool($record[$column] ?? null) ? (($record[$column] ?? false) ? 'Yes' : 'No') : ($record[$column] ?? '—') }}</td>@endforeach</tr>@endforeach
</tbody></table><div class="footer">Confidential company information. Handle, print and distribute according to company policy.</div>
@if($saveAsPdf)<script>window.addEventListener('load',()=>setTimeout(()=>window.print(),300));</script>@endif
</body></html>
