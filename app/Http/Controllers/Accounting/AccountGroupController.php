<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreAccountGroupRequest;
use App\Http\Requests\Accounting\UpdateAccountGroupRequest;
use App\Models\AccountGroup;
use App\Services\Accounting\ChartOfAccountsService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccountGroupController extends Controller
{
    public function __construct(private readonly ChartOfAccountsService $accounts)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $groups = AccountGroup::query()
            ->with('parent')
            ->withCount('accounts')
            ->search($request->get('search'))
            ->nature($request->get('nature'))
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.account-groups.index', [
            'groups' => $groups,
            'natures' => AccountGroup::NATURES,
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.account-groups.create', [
            'natures' => AccountGroup::NATURES,
            'parents' => AccountGroup::query()->orderBy('code')->get(),
        ]);
    }

    public function store(StoreAccountGroupRequest $request)
    {
        $group = $this->accounts->createGroup($request->validated());

        return redirect()->route('accounting.account-groups.index')->with('success', "Account group {$group->code} created.");
    }

    public function edit(AccountGroup $accountGroup)
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.account-groups.edit', [
            'group' => $accountGroup,
            'natures' => AccountGroup::NATURES,
            'parents' => AccountGroup::query()->whereKeyNot($accountGroup->id)->orderBy('code')->get(),
        ]);
    }

    public function update(UpdateAccountGroupRequest $request, AccountGroup $accountGroup)
    {
        $this->accounts->updateGroup($accountGroup, $request->validated());

        return redirect()->route('accounting.account-groups.index')->with('success', 'Account group updated.');
    }

    public function destroy(AccountGroup $accountGroup)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->accounts->deleteGroup($accountGroup);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.account-groups.index')->with('success', 'Account group deleted.');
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
