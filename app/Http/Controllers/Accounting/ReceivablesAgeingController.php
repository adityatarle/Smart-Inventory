<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Customer;
use App\Services\Accounting\ReceivablesAgeingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceivablesAgeingController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly ReceivablesAgeingService $ageing)
    {
    }

    public function index(Request $request)
    {
        abort_unless(
            auth()->user()?->hasPermission('receivables.ageing')
            || auth()->user()?->hasPermission('receivables.view'),
            403
        );

        $customerId = $request->integer('customer_id') ?: null;
        $linked = $this->linkedCustomer();
        if (auth()->user()?->isCustomer()) {
            $customerId = $linked?->id;
        }

        $report = $this->ageing->report($request->get('as_of'), $customerId);

        return view('accounting.receivables.ageing.index', [
            'report' => $report,
            'customers' => auth()->user()?->isCustomer()
                ? collect($linked ? [$linked] : [])
                : Customer::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('receivables.ageing'), 403);

        $customerId = $request->integer('customer_id') ?: null;
        if (auth()->user()?->isCustomer()) {
            $customerId = $this->linkedCustomer()?->id;
        }

        $report = $this->ageing->report($request->get('as_of'), $customerId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Customer', 'Current', '1-30', '31-60', '61-90', 'Over 90', 'Total']);
            foreach ($report['customers'] as $row) {
                fputcsv($out, [
                    $row['customer_name'],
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
        }, 'ar-ageing-'.$report['as_of'].'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }
}
