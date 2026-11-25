@php $account = $account ?? null; @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label class="mb-1 block text-sm">Code</label>
        <input name="code" value="{{ old('code', $account?->code) }}" class="input" required @disabled($account?->is_system)>
        @if($account?->is_system)<input type="hidden" name="code" value="{{ $account->code }}">@endif
        @error('code')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="mb-1 block text-sm">Name</label>
        <input name="name" value="{{ old('name', $account?->name) }}" class="input" required>
        @error('name')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="mb-1 block text-sm">Account group</label>
        <select name="account_group_id" class="input" required>
            @foreach($groups as $group)
                <option value="{{ $group->id }}" @selected((string) old('account_group_id', $account?->account_group_id) === (string) $group->id)>
                    {{ $group->code }} — {{ $group->name }}
                </option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="mb-1 block text-sm">Parent (group account)</label>
        <select name="parent_id" class="input">
            <option value="">— None —</option>
            @foreach($parents as $parent)
                <option value="{{ $parent->id }}" @selected((string) old('parent_id', $account?->parent_id) === (string) $parent->id)>
                    {{ $parent->code }} — {{ $parent->name }}
                </option>
            @endforeach
        </select>
    </div>
</div>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_group" value="1" @checked(old('is_group', $account?->is_group))> Group account</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_postable" value="1" @checked(old('is_postable', $account?->is_postable ?? true))> Postable</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_bank_or_cash" value="1" @checked(old('is_bank_or_cash', $account?->is_bank_or_cash))> Bank / cash</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account?->is_active ?? true))> Active</label>
</div>
@error('is_active')<p class="text-sm text-rose-300">{{ $message }}</p>@enderror
@error('is_postable')<p class="text-sm text-rose-300">{{ $message }}</p>@enderror
@error('parent_id')<p class="text-sm text-rose-300">{{ $message }}</p>@enderror
