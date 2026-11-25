<?php

namespace App\Support;

use App\Models\DocumentSequence as DocumentSequenceModel;

final class DocumentSequence
{
    /**
     * Concurrency-safe next value for a named sequence (call inside a DB transaction).
     */
    public static function next(string $key): int
    {
        $row = DocumentSequenceModel::query()->where('key', $key)->lockForUpdate()->first();

        if (! $row) {
            DocumentSequenceModel::query()->create([
                'key' => $key,
                'last_value' => 0,
            ]);
            $row = DocumentSequenceModel::query()->where('key', $key)->lockForUpdate()->firstOrFail();
        }

        $next = ((int) $row->last_value) + 1;
        $row->update(['last_value' => $next]);

        return $next;
    }

    public static function nextFormatted(string $key, string $prefix): string
    {
        $n = self::next($key);

        return sprintf('%s-%s-%05d', strtoupper($prefix), now()->format('ymd'), $n);
    }
}
