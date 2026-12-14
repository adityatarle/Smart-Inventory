<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\FiscalYear;
use App\Services\Accounting\ProfitLossReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfitLossController extends Controller
{
    public function __construct(private readonly ProfitLossReportService $reports)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('profit_loss.view'), 403);

        [$from, $to, $compareFrom, $compareTo] = $this->resolveDates($request);
        $report = $this->reports->report($from, $to, true, $compareFrom, $compareTo);

        return view('accounting.reports.profit-loss', [
            'report' => $report,
            'fiscalYears' => FiscalYear::query()->orderByDesc('starts_on')->get(),
        ]);
    }

    public function comparison(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('profit_loss.view'), 403);

        $mode = $request->get('mode', 'month');
        $anchor = Carbon::parse($request->get('as_of', now()->toDateString()));

        [$from, $to, $compareFrom, $compareTo] = match ($mode) {
            'quarter' => [
                $anchor->copy()->firstOfQuarter()->toDateString(),
                $anchor->copy()->lastOfQuarter()->toDateString(),
                $anchor->copy()->subQuarter()->firstOfQuarter()->toDateString(),
                $anchor->copy()->subQuarter()->lastOfQuarter()->toDateString(),
            ],
            'year' => [
                $anchor->copy()->startOfYear()->toDateString(),
                $anchor->copy()->endOfYear()->toDateString(),
                $anchor->copy()->subYear()->startOfYear()->toDateString(),
                $anchor->copy()->subYear()->endOfYear()->toDateString(),
            ],
            'custom' => [
                $request->get('from'),
                $request->get('to'),
                $request->get('compare_from'),
                $request->get('compare_to'),
            ],
            default => [
                $anchor->copy()->startOfMonth()->toDateString(),
                $anchor->copy()->endOfMonth()->toDateString(),
                $anchor->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $anchor->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
        };

        $report = $this->reports->report($from, $to, true, $compareFrom, $compareTo);

        return view('accounting.reports.period-comparison', [
            'report' => $report,
            'mode' => $mode,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('financial_reports.export'), 403);

        [$from, $to, $compareFrom, $compareTo] = $this->resolveDates($request);
        $report = $this->reports->report($from, $to, true, $compareFrom, $compareTo);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Section', 'Code', 'Account', 'Amount']);
            foreach ($report['sections'] as $section => $rows) {
                foreach ($rows as $row) {
                    fputcsv($out, [$section, $row->code, $row->name, $row->amount]);
                }
            }
            fputcsv($out, ['TOTAL', '', 'Income', $report['totals']['total_income']]);
            fputcsv($out, ['TOTAL', '', 'Expenses', $report['totals']['total_expenses']]);
            fputcsv($out, ['TOTAL', '', 'Net profit/(loss)', $report['net_profit']]);
            fclose($out);
        }, 'profit-loss-'.($report['to'] ?? 'all').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function print(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('profit_loss.view'), 403);
        [$from, $to, $compareFrom, $compareTo] = $this->resolveDates($request);
        $report = $this->reports->report($from, $to, true, $compareFrom, $compareTo);

        return view('accounting.reports.print.profit-loss', [
            'report' => $report,
            'generatedAt' => now(),
        ]);
    }

    /**
     * @return array{0:?string,1:?string,2:?string,3:?string}
     */
    private function resolveDates(Request $request): array
    {
        $from = $request->get('from');
        $to = $request->get('to');
        if ($request->filled('fiscal_year_id') && (! $from || ! $to)) {
            $fy = FiscalYear::query()->find($request->integer('fiscal_year_id'));
            if ($fy) {
                $from = $from ?: $fy->starts_on?->toDateString();
                $to = $to ?: $fy->ends_on?->toDateString();
            }
        }

        return [
            $from,
            $to,
            $request->get('compare_from'),
            $request->get('compare_to'),
        ];
    }
}
