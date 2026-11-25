<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\SystemAccountMapping;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SystemAccountMappingService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly ChartOfAccountsService $accounts,
    ) {
    }

    public function ensureDefinitionsExist(): void
    {
        foreach (SystemAccountMapping::DEFINITIONS as $key => $meta) {
            SystemAccountMapping::query()->firstOrCreate(
                ['mapping_key' => $key],
                [
                    'label' => $meta['label'],
                    'description' => $meta['description'],
                    'chart_of_account_id' => null,
                ]
            );
        }
    }

    public function updateMappings(array $mappings): void
    {
        $this->ensureDefinitionsExist();

        DB::transaction(function () use ($mappings) {
            foreach ($mappings as $key => $accountId) {
                if (! array_key_exists($key, SystemAccountMapping::DEFINITIONS)) {
                    throw ValidationException::withMessages([
                        'mappings' => "Unknown mapping key: {$key}",
                    ]);
                }

                $row = SystemAccountMapping::query()->where('mapping_key', $key)->lockForUpdate()->firstOrFail();

                if ($accountId === null || $accountId === '') {
                    $row->update(['chart_of_account_id' => null]);

                    continue;
                }

                $account = ChartOfAccount::query()->findOrFail((int) $accountId);
                $this->accounts->assertCanPostTo($account);

                $row->update(['chart_of_account_id' => $account->id]);
            }
        });

        $this->logger->log('updated', 'Updated system account mappings', 'accounting');
    }

    public function resolve(string $key): ChartOfAccount
    {
        $row = SystemAccountMapping::query()->where('mapping_key', $key)->with('account')->first();
        if (! $row || ! $row->account) {
            throw ValidationException::withMessages([
                'mapping' => "System account mapping '{$key}' is not configured.",
            ]);
        }

        $this->accounts->assertCanPostTo($row->account);

        return $row->account;
    }
}
