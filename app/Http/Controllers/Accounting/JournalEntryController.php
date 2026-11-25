<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreJournalEntryRequest;
use App\Http\Requests\Accounting\UpdateJournalEntryRequest;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\Accounting\JournalService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class JournalEntryController extends Controller
{
    public function __construct(private readonly JournalService $journals)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $entries = JournalEntry::query()
            ->with(['period', 'creator', 'poster'])
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->get('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->get('to')))
            ->latest('entry_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.journals.index', compact('entries'));
    }

    public function create()
    {
        abort_unless(auth()->user()?->hasPermission('journals.create'), 403);

        return view('accounting.journals.create', [
            'accounts' => ChartOfAccount::query()->postable()->orderBy('code')->get(),
        ]);
    }

    public function store(StoreJournalEntryRequest $request)
    {
        try {
            $entry = $this->journals->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.journals.show', $entry)->with('success', "Journal {$entry->entry_number} saved as draft.");
    }

    public function show(JournalEntry $journalEntry)
    {
        abort_unless($this->canView(), 403);

        $journalEntry->load(['lines.account', 'period', 'fiscalYear', 'creator', 'poster', 'reverses', 'reversedBy']);

        return view('accounting.journals.show', ['journal' => $journalEntry]);
    }

    public function print(JournalEntry $journalEntry)
    {
        abort_unless($this->canView(), 403);

        $journalEntry->load(['lines.account', 'period', 'fiscalYear', 'creator', 'poster']);

        return view('accounting.journals.print', ['journal' => $journalEntry]);
    }

    public function edit(JournalEntry $journalEntry)
    {
        abort_unless(auth()->user()?->hasPermission('journals.update'), 403);
        abort_unless($journalEntry->isDraft(), 403);

        $journalEntry->load('lines');

        return view('accounting.journals.edit', [
            'journal' => $journalEntry,
            'accounts' => ChartOfAccount::query()->postable()->orderBy('code')->get(),
        ]);
    }

    public function update(UpdateJournalEntryRequest $request, JournalEntry $journalEntry)
    {
        try {
            $entry = $this->journals->updateDraft($journalEntry, $request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.journals.show', $entry)->with('success', 'Journal draft updated.');
    }

    public function destroy(JournalEntry $journalEntry)
    {
        abort_unless(auth()->user()?->hasPermission('journals.update'), 403);

        try {
            $this->journals->deleteDraft($journalEntry);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.journals.index')->with('success', 'Draft journal deleted.');
    }

    public function post(JournalEntry $journalEntry)
    {
        abort_unless(auth()->user()?->hasPermission('journals.post'), 403);

        try {
            $entry = $this->journals->post($journalEntry, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.journals.show', $entry)->with('success', 'Journal posted.');
    }

    public function reverse(JournalEntry $journalEntry)
    {
        abort_unless(auth()->user()?->hasPermission('journals.reverse'), 403);

        try {
            $reversal = $this->journals->reverse($journalEntry, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.journals.show', $reversal)->with('success', "Reversal {$reversal->entry_number} posted.");
    }

    private function canView(): bool
    {
        return auth()->user()?->hasPermission('journals.view') || false;
    }
}
