<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payroll · ANERP</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-7">
<main class="mx-auto max-w-7xl space-y-6">
    <header class="flex items-center justify-between">
        <div>
            <p class="text-sm text-slate-500">People operations</p>
            <h1 class="text-2xl font-bold">Payroll</h1>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-full bg-white px-4 py-2 shadow-sm">Dashboard</a>
    </header>

    @if(session('status'))
        <div class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900">
        <b>PNG statutory payroll rules · effective 1 January 2026.</b>
        The PAYE calculation now aggregates base pay with itemized taxable allowances, overtime, bonuses, commissions, stipends and other taxable earnings before applying the withholding calculation.
        Exempt employer-duty reimbursements, non-cash benefit valuations, salary packaging, redundancy and qualifying long-service-leave concessions are not classified by these input fields and still require separate reviewed handling.
    </div>

    <section class="rounded-2xl bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-semibold">Create draft payroll run</h2>
        <form method="POST" action="{{ route('payroll.store') }}" class="space-y-5">
            @csrf
            <div class="grid gap-3 md:grid-cols-7">
                <label class="text-sm">Run type
                    <select name="run_type" class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                        <option value="regular" @selected(old('run_type', 'regular') === 'regular')>Regular</option>
                        <option value="supplementary" @selected(old('run_type') === 'supplementary')>Supplementary</option>
                    </select>
                </label>
                <label class="text-sm">Frequency
                    <select name="pay_frequency" class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                        <option value="monthly" @selected(old('pay_frequency') === 'monthly')>Monthly</option>
                        <option value="fortnightly" @selected(old('pay_frequency') === 'fortnightly')>Fortnightly</option>
                        <option value="weekly" @selected(old('pay_frequency') === 'weekly')>Weekly</option>
                    </select>
                </label>
                <label class="text-sm">Period start
                    <input name="period_start" type="date" value="{{ old('period_start') }}" required class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                </label>
                <label class="text-sm">Period end
                    <input name="period_end" type="date" value="{{ old('period_end') }}" required class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                </label>
                <label class="text-sm">Payment date
                    <input name="payment_date" type="date" value="{{ old('payment_date') }}" class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                </label>
                <label class="text-sm">Withholding fortnight start
                    <input name="withholding_period_start" type="date" value="{{ old('withholding_period_start') }}" class="mt-1 block w-full rounded-xl bg-slate-100 p-3">
                </label>
                <button class="self-end rounded-full bg-blue-600 p-3 font-semibold text-white">Generate draft</button>
            </div>

            <details class="rounded-xl bg-slate-50 p-4" @if($errors->has('taxable_earnings') || collect($errors->keys())->contains(fn($key) => str_starts_with($key, 'taxable_earnings.'))) open @endif>
                <summary class="cursor-pointer font-semibold">Itemize additional taxable earnings (optional)</summary>
                <p class="mt-2 text-xs text-slate-500">
                    Enter only amounts payable in this selected payroll period. Leave unused cells blank.
                    Regular runs include base salary; supplementary runs pay only the itemized amounts and do not generate base salary.
                    For weekly runs, use the same withholding-fortnight start on both weekly payrolls in the 14-day cycle. A supplementary payment must select the same fortnight start as the regular run it supplements. A regular fortnightly run uses its own period start and end; monthly runs continue using their existing clause 5 allocation and cannot yet be cross-linked to supplementary payments.
                </p>

                @if($employees->isEmpty())
                    <p class="mt-3 text-sm text-slate-500">No active employees are available for this company and branch.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-[980px] w-full text-left text-xs">
                            <thead class="text-slate-500">
                                <tr>
                                    <th class="p-2">Employee</th>
                                    <th class="p-2">Pay frequency</th>
                                    <th class="p-2">Taxable allowance</th>
                                    <th class="p-2">Overtime</th>
                                    <th class="p-2">Bonus</th>
                                    <th class="p-2">Commission</th>
                                    <th class="p-2">Stipend</th>
                                    <th class="p-2">Other taxable</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($employees as $employee)
                                    <tr class="border-t border-slate-200">
                                        <td class="whitespace-nowrap p-2">
                                            <div class="font-medium">{{ $employee->employee_number }}</div>
                                            <div class="text-slate-500">{{ $employee->first_name }} {{ $employee->last_name }}</div>
                                        </td>
                                        <td class="p-2 text-slate-500">{{ ucfirst($employee->pay_frequency) }}</td>
                                        @foreach(['allowance', 'overtime', 'bonus', 'commission', 'stipend', 'other_taxable'] as $component)
                                            <td class="p-2">
                                                <input
                                                    name="taxable_earnings[{{ $employee->id }}][{{ $component }}]"
                                                    type="number"
                                                    min="0"
                                                    max="999999999999.99"
                                                    step="0.01"
                                                    value="{{ old('taxable_earnings.'.$employee->id.'.'.$component) }}"
                                                    inputmode="decimal"
                                                    aria-label="{{ ucfirst(str_replace('_', ' ', $component)) }} for {{ $employee->employee_number }}"
                                                    class="w-28 rounded-lg bg-white p-2 text-right shadow-sm"
                                                >
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>
        </form>
        <p class="mt-3 text-xs text-slate-500">Only active employees on the selected pay frequency are included. Separate taxable components entered above are stored as payroll-line detail and combined with base pay before PAYE. Superannuation continues to use the configured base-pay calculation.</p>
    </section>

    <section class="space-y-4">
        @forelse($runs as $run)
            <article class="overflow-hidden rounded-2xl bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div>
                        <h2 class="font-semibold">{{ $run->run_number }}</h2>
                        <p class="text-sm text-slate-500">
                            {{ $run->period_start?->format('d M Y') }} – {{ $run->period_end?->format('d M Y') }}
                            · {{ ucfirst($run->pay_frequency ?? 'monthly') }} · {{ ucfirst($run->run_type ?? 'regular') }} · {{ $run->status }}
                        </p>
                    </div>
                    @if($run->status === 'draft')
                        <form method="POST" action="{{ route('payroll.approve', $run->id) }}">
                            @csrf
                            <button class="rounded-full bg-slate-900 px-4 py-2 text-sm text-white">Approve run</button>
                        </form>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[920px] text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="p-3">Employee</th>
                                <th class="p-3 text-right">Gross</th>
                                <th class="p-3 text-right">Taxable additions</th>
                                <th class="p-3 text-right">PAYE</th>
                                <th class="p-3 text-right">Employee super</th>
                                <th class="p-3 text-right">Employer super</th>
                                <th class="p-3 text-right">Net pay</th>
                                <th class="p-3">Payslip</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($run->lines as $line)
                                <tr class="border-t">
                                    <td class="p-3">
                                        {{ $line->employee?->employee_number }} · {{ $line->employee?->first_name }} {{ $line->employee?->last_name }}
                                    </td>
                                    <td class="p-3 text-right">K {{ number_format((float) $line->gross_pay, 2) }}</td>
                                    <td class="p-3 text-right">
                                        <div>K {{ number_format((float) $line->allowances + (float) $line->other_taxable_earnings, 2) }}</div>
                                        @if($line->earnings->isNotEmpty())
                                            <div class="mt-1 space-y-0.5 text-left text-xs text-slate-500">
                                                @foreach($line->earnings as $earning)
                                                    <div>{{ $earning->description }} · K {{ number_format((float) $earning->amount, 2) }}</div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td class="p-3 text-right">K {{ number_format((float) $line->tax_deduction, 2) }}</td>
                                    <td class="p-3 text-right">K {{ number_format((float) $line->employee_super, 2) }}</td>
                                    <td class="p-3 text-right">K {{ number_format((float) $line->employer_super, 2) }}</td>
                                    <td class="p-3 text-right font-semibold">K {{ number_format((float) $line->net_pay, 2) }}</td>
                                    <td class="p-3">
                                        @if($run->status === 'approved')
                                            <a class="text-blue-700 underline" href="{{ route('payroll.payslip', $line->id) }}">View</a>
                                        @else
                                            <span class="text-slate-400">Pending approval</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-white p-8 text-center text-slate-500 shadow-sm">No payroll runs yet.</div>
        @endforelse
        <div>{{ $runs->links() }}</div>
    </section>
</main>
</body>
</html>
