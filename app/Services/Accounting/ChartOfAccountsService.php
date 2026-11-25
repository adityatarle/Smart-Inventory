<?php

namespace App\Services\Accounting;

use App\Models\AccountGroup;
use App\Models\ChartOfAccount;
use App\Services\ActivityLogger;
use Illuminate\Validation\ValidationException;

class ChartOfAccountsService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    public function createGroup(array $data): AccountGroup
    {
        $data['code'] = strtoupper(trim((string) $data['code']));
        $this->assertValidNature($data['nature'] ?? null);

        if (! empty($data['parent_id'])) {
            $parent = AccountGroup::query()->findOrFail($data['parent_id']);
            if ($parent->nature !== $data['nature']) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent group must share the same nature.',
                ]);
            }
        }

        $group = AccountGroup::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'nature' => $data['nature'],
            'parent_id' => $data['parent_id'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_system' => (bool) ($data['is_system'] ?? false),
        ]);

        $this->logger->log('created', "Created account group {$group->code}", 'accounting', $group);

        return $group;
    }

    public function updateGroup(AccountGroup $group, array $data): AccountGroup
    {
        if ($group->is_system && isset($data['nature']) && $data['nature'] !== $group->nature) {
            throw ValidationException::withMessages([
                'nature' => 'System account group nature cannot be changed.',
            ]);
        }

        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }
        if (isset($data['nature'])) {
            $this->assertValidNature($data['nature']);
        }

        $group->fill([
            'code' => $data['code'] ?? $group->code,
            'name' => $data['name'] ?? $group->name,
            'nature' => $data['nature'] ?? $group->nature,
            'parent_id' => array_key_exists('parent_id', $data) ? $data['parent_id'] : $group->parent_id,
            'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $group->sort_order,
        ]);
        $group->save();

        $this->logger->log('updated', "Updated account group {$group->code}", 'accounting', $group);

        return $group->refresh();
    }

    public function deleteGroup(AccountGroup $group): void
    {
        if ($group->is_system) {
            throw ValidationException::withMessages([
                'group' => 'System account groups cannot be deleted.',
            ]);
        }
        if ($group->children()->exists()) {
            throw ValidationException::withMessages([
                'group' => 'Remove child groups before deleting this group.',
            ]);
        }
        if ($group->accounts()->exists()) {
            throw ValidationException::withMessages([
                'group' => 'Group still has chart of accounts entries.',
            ]);
        }

        $code = $group->code;
        $group->delete();
        $this->logger->log('deleted', "Deleted account group {$code}", 'accounting');
    }

    public function createAccount(array $data): ChartOfAccount
    {
        $data['code'] = strtoupper(trim((string) $data['code']));
        $group = AccountGroup::query()->findOrFail($data['account_group_id']);

        $isGroup = (bool) ($data['is_group'] ?? false);
        $isPostable = $isGroup ? false : (bool) ($data['is_postable'] ?? true);

        if (! empty($data['parent_id'])) {
            $parent = ChartOfAccount::query()->findOrFail($data['parent_id']);
            if (! $parent->is_group) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent must be a group account.',
                ]);
            }
            if ((int) $parent->account_group_id !== (int) $group->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent account must belong to the same account group.',
                ]);
            }
        }

        $account = ChartOfAccount::query()->create([
            'account_group_id' => $group->id,
            'code' => $data['code'],
            'name' => $data['name'],
            'nature' => $group->nature,
            'parent_id' => $data['parent_id'] ?? null,
            'is_group' => $isGroup,
            'is_postable' => $isPostable,
            'is_system' => (bool) ($data['is_system'] ?? false),
            'is_bank_or_cash' => (bool) ($data['is_bank_or_cash'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->logger->log('created', "Created account {$account->code}", 'accounting', $account);

        return $account;
    }

    public function updateAccount(ChartOfAccount $account, array $data): ChartOfAccount
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }

        $groupId = $data['account_group_id'] ?? $account->account_group_id;
        $group = AccountGroup::query()->findOrFail($groupId);

        $isGroup = array_key_exists('is_group', $data) ? (bool) $data['is_group'] : $account->is_group;
        $isPostable = $isGroup ? false : (array_key_exists('is_postable', $data) ? (bool) $data['is_postable'] : $account->is_postable);

        if ($account->is_system && $isGroup !== $account->is_group) {
            throw ValidationException::withMessages([
                'is_group' => 'System account structure cannot be changed.',
            ]);
        }

        if ($isPostable && $isGroup) {
            throw ValidationException::withMessages([
                'is_postable' => 'Group accounts cannot be postable.',
            ]);
        }

        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $account->is_active) {
            $this->assertCanDeactivate($account);
        }

        if (! empty($data['parent_id'])) {
            if ((int) $data['parent_id'] === (int) $account->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Account cannot be its own parent.',
                ]);
            }
            $parent = ChartOfAccount::query()->findOrFail($data['parent_id']);
            if (! $parent->is_group) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Parent must be a group account.',
                ]);
            }
        }

        $account->fill([
            'account_group_id' => $group->id,
            'code' => $data['code'] ?? $account->code,
            'name' => $data['name'] ?? $account->name,
            'nature' => $group->nature,
            'parent_id' => array_key_exists('parent_id', $data) ? $data['parent_id'] : $account->parent_id,
            'is_group' => $isGroup,
            'is_postable' => $isPostable,
            'is_bank_or_cash' => array_key_exists('is_bank_or_cash', $data) ? (bool) $data['is_bank_or_cash'] : $account->is_bank_or_cash,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $account->is_active,
            'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $account->sort_order,
        ]);
        $account->save();

        $this->logger->log('updated', "Updated account {$account->code}", 'accounting', $account);

        return $account->refresh();
    }

    public function deleteAccount(ChartOfAccount $account): void
    {
        if ($account->is_system) {
            throw ValidationException::withMessages([
                'account' => 'System accounts cannot be deleted.',
            ]);
        }
        if ($account->children()->exists()) {
            throw ValidationException::withMessages([
                'account' => 'Remove child accounts before deleting.',
            ]);
        }
        if ($account->journalLines()->exists()) {
            throw ValidationException::withMessages([
                'account' => 'Account is referenced by journal entries and cannot be deleted.',
            ]);
        }
        if ($account->systemMappings()->whereNotNull('chart_of_account_id')->exists()) {
            throw ValidationException::withMessages([
                'account' => 'Account is used in system account mappings.',
            ]);
        }

        $code = $account->code;
        $account->delete();
        $this->logger->log('deleted', "Deleted account {$code}", 'accounting');
    }

    public function assertCanPostTo(ChartOfAccount $account): void
    {
        if (! $account->isPostableLeaf()) {
            throw ValidationException::withMessages([
                'account_id' => "Account {$account->code} is not an active postable account.",
            ]);
        }
    }

    private function assertCanDeactivate(ChartOfAccount $account): void
    {
        if ($account->systemMappings()->whereNotNull('chart_of_account_id')->exists()) {
            throw ValidationException::withMessages([
                'is_active' => 'Cannot deactivate an account that is system-mapped.',
            ]);
        }
        if ($account->children()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'is_active' => 'Deactivate child accounts first.',
            ]);
        }
    }

    private function assertValidNature(?string $nature): void
    {
        if (! in_array($nature, AccountGroup::NATURES, true)) {
            throw ValidationException::withMessages([
                'nature' => 'Invalid account nature.',
            ]);
        }
    }
}
