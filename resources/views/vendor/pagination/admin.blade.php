@if ($paginator->hasPages())
    <div class="pages">
        {{-- Previous --}}
        @if ($paginator->onFirstPage())
            <button type="button" class="admin-page-btn" disabled style="opacity:.4; cursor:default;">&laquo;</button>
        @else
            <button type="button" class="admin-page-btn" wire:click="previousPage" wire:loading.attr="disabled">&laquo;</button>
        @endif

        {{-- Page numbers --}}
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="admin-page-btn" style="border:none; background:none; cursor:default;">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <button type="button" class="admin-page-btn active">{{ $page }}</button>
                    @else
                        <button type="button" class="admin-page-btn" wire:click="gotoPage({{ $page }})">{{ $page }}</button>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Next --}}
        @if ($paginator->hasMorePages())
            <button type="button" class="admin-page-btn" wire:click="nextPage" wire:loading.attr="disabled">&raquo;</button>
        @else
            <button type="button" class="admin-page-btn" disabled style="opacity:.4; cursor:default;">&raquo;</button>
        @endif
    </div>
@endif