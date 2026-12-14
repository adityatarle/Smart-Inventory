<?php

namespace App\Services\Accounting;

use App\Models\BankReconciliation;
use App\Models\BankReconciliationMatch;
use App\Models\BankStatementLine;
use App\Models\BankTransaction;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suggest and confirm 1:1 matches between statement lines and bank book transactions.
 */
class BankStatementMatchingService
{
    public const DATE_WINDOW_DAYS = 3;

    public const AUTO_CONFIDENCE_MIN = 80;

    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * @return list<array{line: BankStatementLine, candidates: list<array{transaction: BankTransaction, confidence: int, reasons: list<string>}>}>
     */
    public function suggest(BankReconciliation $recon): array
    {
        $recon->loadMissing(['statement.lines', 'bankAccount']);
        $matchedTxnIds = $this->matchedTransactionIds($recon->bank_account_id);
        $pool = $this->matchableTransactions($recon->bank_account_id, $recon->period_start->toDateString(), $recon->period_end->toDateString(), $matchedTxnIds);

        $suggestions = [];
        foreach ($recon->statement->lines as $line) {
            if (! $line->isUnmatched()) {
                continue;
            }
            $candidates = $this->scoreCandidates($line, $pool);
            $suggestions[] = [
                'line' => $line,
                'candidates' => $candidates,
            ];
        }

        return $suggestions;
    }

    /**
     * Auto-match unique high-confidence candidates only.
     */
    public function autoMatch(BankReconciliation $recon, User $actor): int
    {
        return DB::transaction(function () use ($recon, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($recon);

            $count = 0;
            foreach ($this->suggest($recon->fresh()->load(['statement.lines'])) as $row) {
                $candidates = $row['candidates'];
                if (count($candidates) !== 1) {
                    continue;
                }
                $best = $candidates[0];
                if ($best['confidence'] < self::AUTO_CONFIDENCE_MIN) {
                    continue;
                }
                // Ambiguous if another unmatched line could also claim this txn at same confidence
                $txnId = $best['transaction']->id;
                $alsoClaimed = false;
                foreach ($this->suggest($recon->fresh()->load(['statement.lines'])) as $other) {
                    if ($other['line']->id === $row['line']->id) {
                        continue;
                    }
                    foreach ($other['candidates'] as $c) {
                        if ($c['transaction']->id === $txnId && $c['confidence'] >= self::AUTO_CONFIDENCE_MIN) {
                            $alsoClaimed = true;
                            break 2;
                        }
                    }
                }
                if ($alsoClaimed) {
                    continue;
                }

                $this->matchLine($recon, $row['line'], $best['transaction'], $actor, BankReconciliationMatch::TYPE_AUTOMATIC, $best['confidence'], implode('; ', $best['reasons']));
                $count++;
            }

            return $count;
        });
    }

    public function matchManual(BankReconciliation $recon, BankStatementLine $line, BankTransaction $txn, User $actor): BankReconciliationMatch
    {
        return DB::transaction(function () use ($recon, $line, $txn, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($recon);
            $line = BankStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();

            return $this->matchLine($recon, $line, $txn, $actor, BankReconciliationMatch::TYPE_MANUAL, null, 'Manual match');
        });
    }

    public function unmatch(BankReconciliation $recon, BankStatementLine $line, User $actor): void
    {
        DB::transaction(function () use ($recon, $line, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($recon);
            $line = BankStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ((int) $line->bank_statement_id !== (int) $recon->bank_statement_id) {
                throw ValidationException::withMessages(['line' => 'Line does not belong to this reconciliation statement.']);
            }
            $match = BankReconciliationMatch::query()
                ->where('bank_reconciliation_id', $recon->id)
                ->where('bank_statement_line_id', $line->id)
                ->lockForUpdate()
                ->first();
            if (! $match) {
                throw ValidationException::withMessages(['line' => 'Line is not matched.']);
            }
            $match->delete();
            $line->update(['match_status' => BankStatementLine::MATCH_UNMATCHED]);
            $this->logger->log('unmatched', "Unmatched statement line #{$line->line_number}", 'banking', $recon, [
                'actor_id' => $actor->id,
            ]);
        });
    }

    public function excludeLine(BankReconciliation $recon, BankStatementLine $line, User $actor): void
    {
        DB::transaction(function () use ($recon, $line, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($recon);
            $line = BankStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if (! $line->isUnmatched()) {
                throw ValidationException::withMessages(['line' => 'Only unmatched lines can be excluded. Unmatch first.']);
            }
            $line->update(['match_status' => BankStatementLine::MATCH_EXCLUDED]);
            $this->logger->log('excluded', "Excluded statement line #{$line->line_number}", 'banking', $recon, [
                'actor_id' => $actor->id,
            ]);
        });
    }

    public function includeLine(BankReconciliation $recon, BankStatementLine $line, User $actor): void
    {
        DB::transaction(function () use ($recon, $line, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($recon);
            $line = BankStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($line->match_status !== BankStatementLine::MATCH_EXCLUDED) {
                throw ValidationException::withMessages(['line' => 'Line is not excluded.']);
            }
            $line->update(['match_status' => BankStatementLine::MATCH_UNMATCHED]);
            $this->logger->log('included', "Re-included statement line #{$line->line_number}", 'banking', $recon, [
                'actor_id' => $actor->id,
            ]);
        });
    }

    /**
     * @param  Collection<int, BankTransaction>  $pool
     * @return list<array{transaction: BankTransaction, confidence: int, reasons: list<string>}>
     */
    private function scoreCandidates(BankStatementLine $line, Collection $pool): array
    {
        $amount = $line->amount();
        $direction = $line->bookDirection();
        $lineDate = $line->value_date?->toDateString() ?? $line->transaction_date->toDateString();
        $results = [];

        foreach ($pool as $txn) {
            if ($txn->direction !== $direction) {
                continue;
            }
            if (! Money::equal($txn->amount, $amount)) {
                continue;
            }

            $confidence = 40;
            $reasons = ['Exact amount', 'Compatible direction'];

            $txnDate = $txn->transaction_date->toDateString();
            $diff = abs(Carbon::parse($lineDate)->diffInDays(Carbon::parse($txnDate)));
            if ($diff === 0) {
                $confidence += 25;
                $reasons[] = 'Same date';
            } elseif ($diff <= self::DATE_WINDOW_DAYS) {
                $confidence += 15;
                $reasons[] = "Date within {$diff} day(s)";
            } else {
                continue; // outside window — not a candidate
            }

            $ref = trim((string) $line->reference_number);
            $txnRef = trim((string) $txn->reference_number);
            if ($ref !== '' && $txnRef !== '' && strcasecmp($ref, $txnRef) === 0) {
                $confidence += 30;
                $reasons[] = 'Reference match';
            } elseif ($ref !== '' && (
                stripos((string) $txn->description, $ref) !== false
                || stripos((string) $txn->transaction_number, $ref) !== false
            )) {
                $confidence += 20;
                $reasons[] = 'Reference found in description/number';
            }

            $desc = strtolower(trim((string) $line->description));
            if ($desc !== '' && $txn->description && similar_text($desc, strtolower($txn->description), $pct) && $pct >= 50) {
                $confidence += 10;
                $reasons[] = 'Description similarity';
            }

            // Amount-only (base 40) with date but no reference should stay below auto threshold when generic
            $results[] = [
                'transaction' => $txn,
                'confidence' => min(100, $confidence),
                'reasons' => $reasons,
            ];
        }

        usort($results, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);

        return $results;
    }

    private function matchLine(
        BankReconciliation $recon,
        BankStatementLine $line,
        BankTransaction $txn,
        User $actor,
        string $matchType,
        ?int $confidence,
        ?string $reason,
    ): BankReconciliationMatch {
        if ((int) $line->bank_statement_id !== (int) $recon->bank_statement_id) {
            throw ValidationException::withMessages(['line' => 'Line does not belong to this statement.']);
        }
        if (! $line->isUnmatched()) {
            throw ValidationException::withMessages(['line' => 'Statement line is already matched or excluded.']);
        }
        if ((int) $txn->bank_account_id !== (int) $recon->bank_account_id) {
            throw ValidationException::withMessages(['transaction' => 'Cross-bank matching is not allowed.']);
        }
        if ($txn->status !== BankTransaction::STATUS_POSTED || $txn->reverses_id !== null) {
            throw ValidationException::withMessages(['transaction' => 'Only posted non-reversal transactions can be matched.']);
        }
        if ($txn->direction !== $line->bookDirection()) {
            throw ValidationException::withMessages(['transaction' => 'Incompatible transaction direction.']);
        }
        if (! Money::equal($txn->amount, $line->amount())) {
            throw ValidationException::withMessages(['transaction' => 'Amounts do not match (1:1 matching only).']);
        }

        $already = BankReconciliationMatch::query()->where('bank_transaction_id', $txn->id)->exists();
        if ($already) {
            throw ValidationException::withMessages(['transaction' => 'Transaction is already matched in a reconciliation.']);
        }

        $match = BankReconciliationMatch::query()->create([
            'bank_reconciliation_id' => $recon->id,
            'bank_statement_line_id' => $line->id,
            'bank_transaction_id' => $txn->id,
            'match_type' => $matchType,
            'matched_amount' => Money::round($line->amount()),
            'confidence' => $confidence,
            'match_reason' => $reason,
            'matched_by' => $actor->id,
            'matched_at' => now(),
        ]);
        $line->update(['match_status' => BankStatementLine::MATCH_MATCHED]);

        $this->logger->log('matched', "Matched line #{$line->line_number} to {$txn->transaction_number}", 'banking', $recon, [
            'match_type' => $matchType,
            'actor_id' => $actor->id,
        ]);

        return $match;
    }

    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, BankTransaction>
     */
    private function matchableTransactions(int $bankAccountId, string $from, string $to, array $excludeIds): Collection
    {
        $fromExpanded = Carbon::parse($from)->subDays(self::DATE_WINDOW_DAYS)->toDateString();
        $toExpanded = Carbon::parse($to)->addDays(self::DATE_WINDOW_DAYS)->toDateString();

        return BankTransaction::query()
            ->where('bank_account_id', $bankAccountId)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('transaction_date', '>=', $fromExpanded)
            ->whereDate('transaction_date', '<=', $toExpanded)
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->orderBy('transaction_date')
            ->get();
    }

    /**
     * @return list<int>
     */
    private function matchedTransactionIds(int $bankAccountId): array
    {
        return BankReconciliationMatch::query()
            ->whereNotNull('bank_transaction_id')
            ->whereHas('reconciliation', fn ($q) => $q
                ->where('bank_account_id', $bankAccountId)
                ->whereIn('status', [BankReconciliation::STATUS_DRAFT, BankReconciliation::STATUS_COMPLETED]))
            ->pluck('bank_transaction_id')
            ->all();
    }

    private function assertDraft(BankReconciliation $recon): void
    {
        if (! $recon->isDraft()) {
            throw ValidationException::withMessages(['reconciliation' => 'Only draft reconciliations can be modified.']);
        }
    }
}
