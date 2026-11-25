<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreBankTransferRequest;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Services\Accounting\BankTransferService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankTransferController extends Controller
{
    public function __construct(private readonly BankTransferService $transfers)
    {
    }

    public function index(Request $request)
    {
        abort_unless(
            auth()->user()?->hasPermission('bank_transfers.view')
            || auth()->user()?->hasPermission('bank_transactions.view'),
            403
        );

        $outs = BankTransaction::query()
            ->with(['bankAccount', 'contraBankAccount'])
            ->where('transaction_type', BankTransaction::TYPE_TRANSFER_OUT)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.banking.transfers.index', compact('outs'));
    }

    public function create()
    {
        abort_unless(auth()->user()?->hasPermission('bank_transfers.create'), 403);

        return view('accounting.banking.transfers.create', [
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreBankTransferRequest $request)
    {
        $data = $request->validated();
        $post = (bool) ($data['post_immediately'] ?? true);
        unset($data['post_immediately']);

        try {
            $result = $this->transfers->transfer($data, $request->user(), $post);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('accounting.banking.transfers.show', $result['group_id'])
            ->with('success', $post ? 'Transfer posted.' : 'Transfer saved as draft.');
    }

    public function show(string $transferGroupId)
    {
        abort_unless(
            auth()->user()?->hasPermission('bank_transfers.view')
            || auth()->user()?->hasPermission('bank_transactions.view'),
            403
        );

        $legs = BankTransaction::query()
            ->with(['bankAccount', 'journalEntry'])
            ->where('transfer_group_id', $transferGroupId)
            ->orderBy('id')
            ->get();

        abort_if($legs->isEmpty(), 404);

        return view('accounting.banking.transfers.show', [
            'groupId' => $transferGroupId,
            'legs' => $legs,
            'out' => $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_OUT)
                ?? $legs->firstWhere('direction', BankTransaction::DIRECTION_OUT),
            'in' => $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_IN)
                ?? $legs->firstWhere('direction', BankTransaction::DIRECTION_IN),
        ]);
    }

    public function post(string $transferGroupId)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.post'), 403);

        try {
            $this->transfers->postTransferGroup($transferGroupId, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transfers.show', $transferGroupId)
            ->with('success', 'Transfer posted.');
    }

    public function reverse(string $transferGroupId)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.reverse'), 403);

        try {
            $result = $this->transfers->reverseTransfer($transferGroupId, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transfers.show', $result['group_id'])
            ->with('success', 'Transfer reversed.');
    }
}
