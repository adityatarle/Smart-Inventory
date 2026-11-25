@php $group = $group ?? null; @endphp
<div>
    <label class="mb-1 block text-sm">Code</label>
    <input name="code" class="input" value="{{ old('code', $group?->code) }}" required>
    @error('code')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
</div>
<div>
    <label class="mb-1 block text-sm">Name</label>
    <input name="name" class="input" value="{{ old('name', $group?->name) }}" required>
</div>
<div>
    <label class="mb-1 block text-sm">Nature</label>
    <select name="nature" class="input" required>
        @foreach($natures as $nature)
            <option value="{{ $nature }}" @selected(old('nature', $group?->nature) === $nature)>{{ ucfirst($nature) }}</option>
        @endforeach
    </select>
</div>
<div>
    <label class="mb-1 block text-sm">Parent</label>
    <select name="parent_id" class="input">
        <option value="">— None —</option>
        @foreach($parents as $parent)
            <option value="{{ $parent->id }}" @selected((string) old('parent_id', $group?->parent_id) === (string) $parent->id)>{{ $parent->code }} — {{ $parent->name }}</option>
        @endforeach
    </select>
</div>
<div>
    <label class="mb-1 block text-sm">Sort order</label>
    <input type="number" name="sort_order" class="input" value="{{ old('sort_order', $group?->sort_order ?? 0) }}" min="0">
</div>
