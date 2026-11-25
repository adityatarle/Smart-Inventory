<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Accounting\PayablesAgeingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayablesAgeingController extends Controller
{
    public function __construct(private readonly PayablesAgeingService $ageing)
    {
    }

    public function index(Request $request)
    {
        abort_unless(
            auth()->user()?->hasPermission('payables.ageing')
            || auth()->user()?->hasPermission('payables.view'),
            403
        );

        $supplierId = $request->integer('supplier_id') ?: null;
        $report = $this->ageing->report($request->get('as_of'), $supplierId);

        return view('accounting.payables.ageing.index', [
            'report' => $report,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('payables.ageing'), 403);

        $report = $this->ageing->report(
            $request->get('as_of'),
            $request->integer('supplier_id') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Supplier', 'Current', '1-30', '31-60', '61-90', 'Over 90', 'Total']);
            foreach ($report['suppliers'] as $row) {
                fputcsv($out, [
                    $row['supplier_name'],
                    $row['current'],
                    $row['1_30'],
                    $row['31_60'],
                    $row['61_90'],
                    $row['over_90'],
                    $row['total'],
                ]);
            }
            fputcsv($out, [
                'TOTAL',
                $report['totals']['current'],
                $report['totals']['1_30'],
                $report['totals']['31_60'],
                $report['totals']['61_90'],
                $report['totals']['over_90'],
                $report['totals']['grand'],
            ]);
            fclose($out);
        }, 'ap-ageing-'.$report['as_of'].'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }
}
