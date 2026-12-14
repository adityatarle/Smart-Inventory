<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Services\Accounting\CashBookReportService;
use App\Support\Money;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashBookController extends Controller
{
    public function __construct(private readonly CashBookReportService $reports)
    {
    }

    public function cash(Request $request)
    {
        return $this->show($request, 'cash', 'cash_book.view');
    }

    public function bank(Request $request)
    {
        return $this->show($request, 'bank', 'bank_book.view');
    }

    public function exportCash(Request $request): StreamedResponse
    {
        return $this->export($request, 'cash');
    }

    public function exportBank(Request $request): StreamedResponse
    {
        return $this->export($request, 'bank');
    }

    public function printCash(Request $request)
    {
        return $this->printView($request, 'cash', 'cash_book.view');
    }

    public function printBank(Request $request)
    {
        return $this->printView($request, 'bank', 'bank_book.view');
    }

    private function show(Request $request, string $type, string $permission)
    {
        abort_unless(auth()->user()?->hasPermission($permission), 403);

        $report = $this->reports->report(
            $type,
            $request->integer('bank_account_id') ?: null,
            $request->get('from'),
            $request->get('to'),
            $request->get('transaction_type'),
            50,
            true
        );

        return view('accounting.reports.cash-bank-book', [
            'report' => $report,
            'type' => $type,
            'accountOptions' => BankAccount::query()
                ->where('is_active', true)
                ->where('account_type', $type === 'cash' ? BankAccount::TYPE_CASH : BankAccount::TYPE_BANK)
                ->orderBy('name')
                ->get(),
            'types' => [
                BankTransaction::TYPE_DEPOSIT,
                BankTransaction::TYPE_WITHDRAWAL,
                BankTransaction::TYPE_TRANSFER_IN,
                BankTransaction::TYPE_TRANSFER_OUT,
                BankTransaction::TYPE_ADJUSTMENT,
            ],
        ]);
    }

    private function export(Request $request, string $type): StreamedResponse
    {
        abort_unless(auth()->user()?->hasPermission('financial_reports.export'), 403);

        $report = $this->reports->report(
            $type,
            $request->integer('bank_account_id') ?: null,
            $request->get('from'),
            $request->get('to'),
            $request->get('transaction_type'),
            50,
            false
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Number', 'Type', 'Direction', 'Amount', 'Running', 'Journal', 'Reversal']);
            foreach ($report['lines'] as $line) {
                fputcsv($out, [
                    optional($line->transaction_date)->toDateString(),
                    $line->transaction_number,
                    $line->transaction_type,
                    $line->direction,
                    Money::format($line->amount),
                    $line->running_balance,
                    $line->journalEntry?->entry_number,
                    ! empty($line->is_reversal_flag) ? 'Y' : '',
                ]);
            }
            fclose($out);
        }, $type.'-book-'.($request->get('to') ?: 'all').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function printView(Request $request, string $type, string $permission)
    {
        abort_unless(auth()->user()?->hasPermission($permission), 403);

        $report = $this->reports->report(
            $type,
            $request->integer('bank_account_id') ?: null,
            $request->get('from'),
            $request->get('to'),
            $request->get('transaction_type'),
            50,
            false
        );

        return view('accounting.reports.print.cash-bank-book', [
            'report' => $report,
            'type' => $type,
            'generatedAt' => now(),
        ]);
    }
}
