@php
    $initialLines = old('lines', isset($journal) ? $journal->lines->map(fn ($l) => [
        'account_id' => $l->account_id,
        'debit' => (float) $l->debit > 0 ? number_format((float) $l->debit, 2, '.', '') : '',
        'credit' => (float) $l->credit > 0 ? number_format((float) $l->credit, 2, '.', '') : '',
        'memo' => $l->memo,
    ])->values()->all() : [
        ['account_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''],
        ['account_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''],
    ]);
@endphp

<div
    x-data="{
        lines: {{ Js::from($initialLines) }},
        addLine() { this.lines.push({ account_id: '', debit: '', credit: '', memo: '' }) },
        removeLine(i) { if (this.lines.length > 2) this.lines.splice(i, 1) },
        toNum(v) { const n = parseFloat(v); return Number.isFinite(n) ? n : 0 },
        debitTotal() { return this.lines.reduce((s, l) => s + this.toNum(l.debit), 0) },
        creditTotal() { return this.lines.reduce((s, l) => s + this.toNum(l.credit), 0) },
        diff() { return Math.round((this.debitTotal() - this.creditTotal()) * 100) / 100 },
        balanced() { return Math.abs(this.diff()) < 0.005 }
    }"
    class="space-y-3"
>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Account</th>
                    <th class="w-32">Debit</th>
                    <th class="w-32">Credit</th>
                    <th>Memo</th>
                    <th class="w-12"></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(line, index) in lines" :key="index">
                    <tr>
                        <td>
                            <select :name="`lines[${index}][account_id]`" x-model="line.account_id" class="input" required>
                                <option value="">Select account</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" :name="`lines[${index}][debit]`" x-model="line.debit" class="input" placeholder="0.00"
                                   @input="if (toNum(line.debit) > 0) line.credit = ''">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" :name="`lines[${index}][credit]`" x-model="line.credit" class="input" placeholder="0.00"
                                   @input="if (toNum(line.credit) > 0) line.debit = ''">
                        </td>
                        <td>
                            <input type="text" :name="`lines[${index}][memo]`" x-model="line.memo" class="input" maxlength="500">
                        </td>
                        <td>
                            <button type="button" class="text-rose-300" @click="removeLine(index)" x-show="lines.length > 2">×</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <button type="button" class="btn-secondary" @click="addLine()">Add line</button>
        <div class="text-sm" :class="balanced() ? 'text-emerald-300' : 'text-rose-300'">
            Debit: <span class="font-mono" x-text="debitTotal().toFixed(2)"></span>
            · Credit: <span class="font-mono" x-text="creditTotal().toFixed(2)"></span>
            · Diff: <span class="font-mono" x-text="diff().toFixed(2)"></span>
            <span class="ml-2 text-xs text-ss-muted">(indicator only — server validates)</span>
        </div>
    </div>
</div>
