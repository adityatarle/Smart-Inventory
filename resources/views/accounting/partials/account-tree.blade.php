@php
    /** @var \Illuminate\Support\Collection|\App\Models\ChartOfAccount[] $nodes */
    $depth = $depth ?? 0;
@endphp
<ul class="space-y-1 {{ $depth ? 'ml-4 border-l border-white/10 pl-3' : '' }}">
    @foreach($nodes as $node)
        <li>
            <div class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 hover:bg-white/5">
                <div class="min-w-0">
                    <span class="font-mono text-xs text-ss-muted">{{ $node->code }}</span>
                    <span class="ml-2 {{ $node->is_group ? 'font-semibold' : '' }}">{{ $node->name }}</span>
                    @if($node->is_group)
                        <span class="ml-2 text-xs text-ss-muted">group</span>
                    @elseif(! $node->is_postable)
                        <span class="ml-2 text-xs text-amber-300">non-postable</span>
                    @endif
                </div>
                <a href="{{ route('accounting.accounts.show', $node) }}" class="text-xs font-semibold text-sky-300">Open</a>
            </div>
            @if($node->children && $node->children->isNotEmpty())
                @include('accounting.partials.account-tree', ['nodes' => $node->children, 'depth' => $depth + 1])
            @endif
        </li>
    @endforeach
</ul>
