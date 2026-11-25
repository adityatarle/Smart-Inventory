<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreChartOfAccountRequest;
use App\Http\Requests\Accounting\UpdateChartOfAccountRequest;
use App\Models\AccountGroup;
use App\Models\ChartOfAccount;
use App\Services\Accounting\ChartOfAccountsService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ChartOfAccountController extends Controller
{
    public function __construct(private readonly ChartOfAccountsService $accounts)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $accounts = ChartOfAccount::query()
            ->with(['group', 'parent'])
            ->search($request->get('search'))
            ->active($request->get('status'))
            ->nature($request->get('nature'))
            ->when($request->filled('group_id'), fn ($q) => $q->where('account_group_id', $request->integer('group_id')))
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        $hierarchy = ChartOfAccount::query()
            ->with(['children.children.children'])
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        return view('accounting.accounts.index', [
            'accounts' => $accounts,
            'hierarchy' => $hierarchy,
            'groups' => AccountGroup::query()->orderBy('sort_order')->get(),
            'natures' => AccountGroup::NATURES,
            'stats' => [
                'total' => ChartOfAccount::count(),
                'active' => ChartOfAccount::where('is_active', true)->count(),
                'postable' => ChartOfAccount::postable()->count(),
                'groups' => ChartOfAccount::where('is_group', true)->count(),
            ],
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.accounts.create', $this->formData());
    }

    public function store(StoreChartOfAccountRequest $request)
    {
        $account = $this->accounts->createAccount($request->validated());

        return redirect()->route('accounting.accounts.show', $account)->with('success', "Account {$account->code} created.");
    }

    public function show(ChartOfAccount $chartOfAccount)
    {
        abort_unless($this->canView(), 403);

        $chartOfAccount->load(['group', 'parent', 'children', 'systemMappings']);

        return view('accounting.accounts.show', [
            'account' => $chartOfAccount,
            'journalCount' => $chartOfAccount->journalLines()->count(),
        ]);
    }

    public function edit(ChartOfAccount $chartOfAccount)
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.accounts.edit', array_merge($this->formData(), [
            'account' => $chartOfAccount,
        ]));
    }

    public function update(UpdateChartOfAccountRequest $request, ChartOfAccount $chartOfAccount)
    {
        try {
            $this->accounts->updateAccount($chartOfAccount, $request->validated());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.accounts.show', $chartOfAccount)->with('success', 'Account updated.');
    }

    public function destroy(ChartOfAccount $chartOfAccount)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->accounts->deleteAccount($chartOfAccount);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.accounts.index')->with('success', 'Account deleted.');
    }

    private function formData(): array
    {
        return [
            'groups' => AccountGroup::query()->orderBy('sort_order')->get(),
            'parents' => ChartOfAccount::query()->where('is_group', true)->orderBy('code')->get(),
        ];
    }

    private function canView(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('accounts.view') || $u?->hasPermission('accounts.manage') || false;
    }

    private function canManage(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('accounts.create')
            || $u?->hasPermission('accounts.update')
            || $u?->hasPermission('accounts.manage')
            || false;
    }
}
