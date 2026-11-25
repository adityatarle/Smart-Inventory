<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Services\Accounting\GeneralLedgerService;
use Illuminate\Http\Request;

class GeneralLedgerController extends Controller
{
    public function __construct(private readonly GeneralLedgerService $ledger)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('general_ledger.view'), 403);

        $accounts = ChartOfAccount::query()->postable()->orderBy('code')->get();
        $selected = null;
        $ledger = null;

        if ($request->filled('account_id')) {
            $selected = ChartOfAccount::query()->findOrFail($request->integer('account_id'));
            $ledger = $this->ledger->accountLedger(
                $selected,
                $request->get('from'),
                $request->get('to'),
                25
            );
        }

        return view('accounting.general-ledger.index', [
            'accounts' => $accounts,
            'selected' => $selected,
            'ledger' => $ledger,
            'trialBalance' => $request->boolean('trial_balance')
                ? $this->ledger->trialBalance($request->get('from'), $request->get('to'))
                : null,
        ]);
    }
}
