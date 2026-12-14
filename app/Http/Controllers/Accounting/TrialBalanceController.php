<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccountGroup;
use App\Models\FiscalYear;
use App\Services\Accounting\TrialBalanceReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrialBalanceController extends Controller
{
    public function __construct(private readonly TrialBalanceReportService $reports)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('trial_balance.view'), 403);

        $from = $request->get('from');
        $to = $request->get('to');
        $groupId = $request->integer('group_id') ?: null;

        if ($request->filled('fiscal_year_id') && (! $from || ! $to)) {
            $fy = FiscalYear::query()->find($request->integer('fiscal_year_id'));
            if ($fy) {
                $from = $from ?: $fy->starts_on?->toDateString();
                $to = $to ?: $fy->ends_on?->toDateString();
            }
        }

        $report = $this->reports->report($from, $to, $groupId);

        return view('accounting.reports.trial-balance', [
            'report' => $report,
            'groups' => AccountGroup::query()->orderBy('name')->get(),
            'fiscalYears' => FiscalYear::query()->orderByDesc('starts_on')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('financial_reports.export'), 403);

        $report = $this->reports->report(
            $request->get('from'),
            $request->get('to'),
            $request->integer('group_id') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Account', 'Group', 'Opening Debit', 'Opening Credit', 'Period Debit', 'Period Credit', 'Closing Debit', 'Closing Credit']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row->code, $row->name, $row->group,
                    $row->opening_debit, $row->opening_credit,
                    $row->period_debit, $row->period_credit,
                    $row->closing_debit, $row->closing_credit,
                ]);
            }
            fputcsv($out, [
                'TOTAL', '', '',
                $report['totals']['opening_debit'], $report['totals']['opening_credit'],
                $report['totals']['period_debit'], $report['totals']['period_credit'],
                $report['totals']['closing_debit'], $report['totals']['closing_credit'],
            ]);
            fputcsv($out, ['Imbalance', $report['imbalance'], $report['is_balanced'] ? 'BALANCED' : 'ERROR']);
            fclose($out);
        }, 'trial-balance-'.($report['to'] ?? 'all').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function print(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('trial_balance.view'), 403);

        $report = $this->reports->report(
            $request->get('from'),
            $request->get('to'),
            $request->integer('group_id') ?: null
        );

        return view('accounting.reports.print.trial-balance', [
            'report' => $report,
            'generatedAt' => now(),
        ]);
    }
}
