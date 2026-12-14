<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\BalanceSheetReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BalanceSheetController extends Controller
{
    public function __construct(private readonly BalanceSheetReportService $reports)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('balance_sheet.view'), 403);

        $asOf = $request->get('as_of') ?: now()->toDateString();
        $report = $this->reports->report($asOf);

        return view('accounting.reports.balance-sheet', compact('report'));
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('financial_reports.export'), 403);

        $asOf = $request->get('as_of') ?: now()->toDateString();
        $report = $this->reports->report($asOf);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Section', 'Code', 'Account', 'Group', 'Amount']);
            foreach (['assets' => 'Asset', 'liabilities' => 'Liability', 'equity' => 'Equity'] as $key => $label) {
                foreach ($report[$key] as $row) {
                    fputcsv($out, [$label, $row->code, $row->name, $row->group, $row->amount]);
                }
            }
            fputcsv($out, ['TOTAL', '', 'Assets', '', $report['totals']['assets']]);
            fputcsv($out, ['TOTAL', '', 'Liabilities', '', $report['totals']['liabilities']]);
            fputcsv($out, ['TOTAL', '', 'Equity', '', $report['totals']['equity']]);
            fputcsv($out, ['Imbalance', '', '', '', $report['imbalance']]);
            fclose($out);
        }, 'balance-sheet-'.$asOf.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function print(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('balance_sheet.view'), 403);
        $asOf = $request->get('as_of') ?: now()->toDateString();

        return view('accounting.reports.print.balance-sheet', [
            'report' => $this->reports->report($asOf),
            'generatedAt' => now(),
        ]);
    }
}
