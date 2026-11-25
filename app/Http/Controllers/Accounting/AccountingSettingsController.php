<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\UpdateSystemAccountMappingRequest;
use App\Models\ChartOfAccount;
use App\Models\SystemAccountMapping;
use App\Services\Accounting\SystemAccountMappingService;
use Illuminate\Validation\ValidationException;

class AccountingSettingsController extends Controller
{
    public function __construct(private readonly SystemAccountMappingService $mappings)
    {
    }

    public function edit()
    {
        abort_unless(auth()->user()?->hasPermission('accounting_settings.manage') || auth()->user()?->hasPermission('accounting.view'), 403);

        $this->mappings->ensureDefinitionsExist();

        return view('accounting.settings.edit', [
            'mappings' => SystemAccountMapping::query()->orderBy('label')->get(),
            'accounts' => ChartOfAccount::query()->postable()->orderBy('code')->get(),
            'canManage' => auth()->user()?->hasPermission('accounting_settings.manage') || false,
        ]);
    }

    public function update(UpdateSystemAccountMappingRequest $request)
    {
        try {
            $this->mappings->updateMappings($request->validated('mappings') ?? []);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with('success', 'System account mappings saved.');
    }
}
