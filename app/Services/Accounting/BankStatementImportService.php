<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CSV bank statement import. Preview → confirm. Never posts journals.
 */
class BankStatementImportService
{
    public const MAX_BYTES = 2_000_000;

    public const DEFAULT_COLUMNS = [
        'transaction_date' => 'transaction_date',
        'value_date' => 'value_date',
        'description' => 'description',
        'reference_number' => 'reference_number',
        'debit_amount' => 'debit_amount',
        'credit_amount' => 'credit_amount',
        'running_balance' => 'running_balance',
        'external_transaction_id' => 'external_transaction_id',
    ];

    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * Parse CSV into a preview payload (not persisted).
     *
     * @param  array<string, string>  $mapping
     * @return array{headers: list<string>, lines: list<array>, errors: list<string>, computed_closing: string}
     */
    public function preview(
        UploadedFile $file,
        array $mapping,
        string $openingBalance,
        string $closingBalance,
    ): array {
        $this->assertFile($file);
        $rows = $this->readCsv($file);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'CSV has no data rows.']);
        }

        $headers = array_keys($rows[0]);
        $map = $this->normalizeMapping($mapping, $headers);
        $opening = Money::format($openingBalance);
        $closing = Money::format($closingBalance);

        $lines = [];
        $errors = [];
        $running = $opening;
        $hasRunningColumn = filled($map['running_balance'] ?? null);

        foreach ($rows as $index => $row) {
            $lineNo = $index + 1;
            try {
                $parsed = $this->parseRow($row, $map, $lineNo);
                if ($hasRunningColumn && $parsed['running_balance'] !== null) {
                    $expected = $parsed['is_credit']
                        ? Money::format(Money::add($running, $parsed['amount'], Money::SCALE))
                        : Money::format(Money::sub($running, $parsed['amount'], Money::SCALE));
                    if (! Money::equal($expected, $parsed['running_balance'])) {
                        $errors[] = "Line {$lineNo}: running balance {$parsed['running_balance']} does not follow from prior balance (expected {$expected}).";
                    }
                    $running = $parsed['running_balance'];
                } else {
                    $running = $parsed['is_credit']
                        ? Money::format(Money::add($running, $parsed['amount'], Money::SCALE))
                        : Money::format(Money::sub($running, $parsed['amount'], Money::SCALE));
                }
                $lines[] = $parsed;
            } catch (ValidationException $e) {
                foreach ($e->errors() as $msgs) {
                    foreach ($msgs as $msg) {
                        $errors[] = $msg;
                    }
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['lines' => $errors]);
        }

        if (! Money::equal($running, $closing)) {
            throw ValidationException::withMessages([
                'closing_balance' => "Computed closing ({$running}) does not match declared closing ({$closing}).",
            ]);
        }

        return [
            'headers' => $headers,
            'lines' => $lines,
            'errors' => [],
            'computed_closing' => $running,
            'opening_balance' => $opening,
            'closing_balance' => $closing,
            'column_mapping' => $map,
        ];
    }

    /**
     * Persist a confirmed import from a validated preview payload.
     *
     * @param  array{lines: list<array>, column_mapping: array}  $preview
     */
    public function confirmImport(array $data, array $preview, User $actor, ?string $fileName = null): BankStatement
    {
        return DB::transaction(function () use ($data, $preview, $actor, $fileName) {
            $account = BankAccount::query()->whereKey((int) $data['bank_account_id'])->lockForUpdate()->firstOrFail();
            $ref = trim((string) $data['statement_reference']);
            if ($ref === '') {
                throw ValidationException::withMessages(['statement_reference' => 'Statement reference is required.']);
            }

            $exists = BankStatement::query()
                ->where('bank_account_id', $account->id)
                ->where('statement_reference', $ref)
                ->where('import_status', '!=', BankStatement::IMPORT_CANCELLED)
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'statement_reference' => 'A statement with this reference already exists for this account.',
                ]);
            }

            $extIds = collect($preview['lines'])->pluck('external_transaction_id')->filter()->values();
            if ($extIds->count() !== $extIds->unique()->count()) {
                throw ValidationException::withMessages([
                    'lines' => 'Duplicate external_transaction_id values in the import file.',
                ]);
            }

            $statement = BankStatement::query()->create([
                'bank_account_id' => $account->id,
                'statement_reference' => $ref,
                'statement_start_date' => $data['statement_start_date'],
                'statement_end_date' => $data['statement_end_date'],
                'opening_balance' => Money::round($preview['opening_balance'] ?? $data['opening_balance']),
                'closing_balance' => Money::round($preview['closing_balance'] ?? $data['closing_balance']),
                'imported_file_name' => $fileName,
                'import_status' => BankStatement::IMPORT_CONFIRMED,
                'column_mapping' => $preview['column_mapping'] ?? null,
                'imported_by' => $actor->id,
                'imported_at' => now(),
                'status' => BankStatement::STATUS_IMPORTED,
            ]);

            foreach ($preview['lines'] as $i => $line) {
                BankStatementLine::query()->create([
                    'bank_statement_id' => $statement->id,
                    'line_number' => $i + 1,
                    'transaction_date' => $line['transaction_date'],
                    'value_date' => $line['value_date'],
                    'description' => $line['description'],
                    'reference_number' => $line['reference_number'],
                    'debit_amount' => Money::round($line['debit_amount']),
                    'credit_amount' => Money::round($line['credit_amount']),
                    'running_balance' => $line['running_balance'] !== null ? Money::round($line['running_balance']) : null,
                    'external_transaction_id' => $line['external_transaction_id'],
                    'match_status' => BankStatementLine::MATCH_UNMATCHED,
                    'raw_payload' => $line['raw_payload'] ?? null,
                ]);
            }

            $this->logger->log('imported', "Imported bank statement {$statement->statement_reference}", 'banking', $statement);

            return $statement->fresh()->load(['bankAccount', 'lines']);
        });
    }

    public function cancel(BankStatement $statement, User $actor): BankStatement
    {
        return DB::transaction(function () use ($statement, $actor) {
            $statement = BankStatement::query()->whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if ($statement->status === BankStatement::STATUS_RECONCILED) {
                throw ValidationException::withMessages(['statement' => 'Reconciled statements cannot be cancelled.']);
            }
            if ($statement->reconciliation && $statement->reconciliation->isDraft()) {
                throw ValidationException::withMessages(['statement' => 'Cancel or reverse the draft reconciliation first.']);
            }
            $statement->update([
                'status' => BankStatement::STATUS_CANCELLED,
                'import_status' => BankStatement::IMPORT_CANCELLED,
            ]);
            $this->logger->log('cancelled', "Cancelled bank statement {$statement->statement_reference}", 'banking', $statement, [
                'actor_id' => $actor->id,
            ]);

            return $statement->fresh();
        });
    }

    private function assertFile(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Upload failed.']);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'File exceeds 2 MB limit.']);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => 'Only CSV files are supported.']);
        }
    }

    /**
     * @return list<array<string, string>>
     */
    private function readCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Unable to read CSV.']);
        }

        $header = fgetcsv($handle);
        if ($header === false || $header === [null] || $header === []) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'CSV header row is missing.']);
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if ($data === [null] || (count($data) === 1 && trim((string) $data[0]) === '')) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $key) {
                $row[$key] = isset($data[$i]) ? trim((string) $data[$i]) : '';
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<string, string>  $mapping
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    private function normalizeMapping(array $mapping, array $headers): array
    {
        $out = [];
        foreach (self::DEFAULT_COLUMNS as $field => $default) {
            $col = $mapping[$field] ?? $default;
            $col = $col !== null && $col !== '' ? strtolower(trim((string) $col)) : null;
            if (in_array($field, ['transaction_date', 'debit_amount', 'credit_amount'], true)) {
                if (! $col || ! in_array($col, $headers, true)) {
                    throw ValidationException::withMessages([
                        "mapping.{$field}" => "Required column mapping '{$field}' is missing or not in the CSV header.",
                    ]);
                }
            } elseif ($col && ! in_array($col, $headers, true)) {
                // Optional columns defaulted in DEFAULT_COLUMNS may be absent from a given CSV.
                $col = null;
            }
            $out[$field] = $col;
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, string|null>  $map
     * @return array<string, mixed>
     */
    private function parseRow(array $row, array $map, int $lineNo): array
    {
        $dateRaw = $row[$map['transaction_date']] ?? '';
        try {
            $date = Carbon::parse($dateRaw)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: invalid transaction_date '{$dateRaw}'.",
            ]);
        }

        $valueDate = null;
        if (! empty($map['value_date']) && filled($row[$map['value_date']] ?? null)) {
            try {
                $valueDate = Carbon::parse($row[$map['value_date']])->toDateString();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'lines' => "Line {$lineNo}: invalid value_date.",
                ]);
            }
        }

        $debit = $this->parseAmount($row[$map['debit_amount']] ?? '0', $lineNo, 'debit');
        $credit = $this->parseAmount($row[$map['credit_amount']] ?? '0', $lineNo, 'credit');

        if (Money::isPositive($debit) && Money::isPositive($credit)) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: debit and credit cannot both be positive.",
            ]);
        }
        if (! Money::isPositive($debit) && ! Money::isPositive($credit)) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: either debit or credit must be positive.",
            ]);
        }

        $running = null;
        if (! empty($map['running_balance']) && filled($row[$map['running_balance']] ?? null)) {
            $running = $this->parseSignedAmount($row[$map['running_balance']], $lineNo, 'running_balance');
        }

        $extId = ! empty($map['external_transaction_id'])
            ? (filled($row[$map['external_transaction_id']] ?? null) ? trim($row[$map['external_transaction_id']]) : null)
            : null;

        $isCredit = Money::isPositive($credit);

        return [
            'transaction_date' => $date,
            'value_date' => $valueDate,
            'description' => ! empty($map['description']) ? ($row[$map['description']] ?? null) : null,
            'reference_number' => ! empty($map['reference_number']) ? ($row[$map['reference_number']] ?? null) : null,
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'running_balance' => $running,
            'external_transaction_id' => $extId,
            'is_credit' => $isCredit,
            'amount' => $isCredit ? $credit : $debit,
            'raw_payload' => $row,
        ];
    }

    private function parseAmount(string $raw, int $lineNo, string $field): string
    {
        $raw = trim(str_replace([',', ' '], '', $raw));
        if ($raw === '' || $raw === '-') {
            return Money::format(0);
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: invalid {$field} amount '{$raw}'.",
            ]);
        }
        $amount = Money::format($raw);
        if (Money::isNegative($amount)) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: {$field} cannot be negative.",
            ]);
        }

        return $amount;
    }

    private function parseSignedAmount(string $raw, int $lineNo, string $field): string
    {
        $raw = trim(str_replace([',', ' '], '', $raw));
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages([
                'lines' => "Line {$lineNo}: invalid {$field} '{$raw}'.",
            ]);
        }

        return Money::format($raw);
    }
}
