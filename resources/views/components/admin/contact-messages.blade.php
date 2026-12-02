<?php

use Livewire\Component;
use Illuminate\Support\Str;
use App\Models\ContactMessage;

new class extends Component {
    public string $search = '';
    public string $filter = 'all'; // all | unread | read
    public int $currentPage = 1;
    public int $perPage = 10;

    public ?int $viewingId = null;
    public ?string $notice = null;

    public function mount(): void
    {
        abort_if(! auth()->user()->isAdmin(), 403);
    }

    public function updatedSearch(): void
    {
        $this->currentPage = 1;
    }

    public function updatedFilter(): void
    {
        $this->currentPage = 1;
    }

    private function baseQuery()
    {
        return ContactMessage::query()
            ->when($this->filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($this->filter === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', $term)
                      ->orWhere('email', 'like', $term)
                      ->orWhere('message', 'like', $term);
                });
            });
    }

    public function getTotalProperty(): int
    {
        return $this->baseQuery()->count();
    }

    public function getLastPageProperty(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function getMessagesProperty()
    {
        return $this->baseQuery()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($this->currentPage, $this->perPage)
            ->get();
    }

    public function getSummaryProperty(): array
    {
        return [
            'total' => ContactMessage::count(),
            'unread' => ContactMessage::unread()->count(),
        ];
    }

    public function getViewingProperty(): ?ContactMessage
    {
        return $this->viewingId ? ContactMessage::find($this->viewingId) : null;
    }

    public function goToPage(int $page): void
    {
        $this->currentPage = max(1, min($page, $this->lastPage));
    }

    public function openMessage(int $id): void
    {
        $message = ContactMessage::find($id);

        if (! $message) {
            return;
        }

        if ($message->read_at === null) {
            $message->update(['read_at' => now()]);
        }

        $this->viewingId = $message->id;
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    public function toggleRead(int $id): void
    {
        $message = ContactMessage::find($id);

        if (! $message) {
            return;
        }

        $message->update(['read_at' => $message->read_at === null ? now() : null]);
    }

    public function markAllRead(): void
    {
        ContactMessage::whereNull('read_at')->update(['read_at' => now()]);
        $this->notice = __('admin-contact.all_marked');
    }

    public function delete(int $id): void
    {
        ContactMessage::where('id', $id)->delete();

        if ($this->viewingId === $id) {
            $this->viewingId = null;
        }

        if ($this->currentPage > $this->lastPage) {
            $this->currentPage = $this->lastPage;
        }

        $this->notice = __('admin-contact.deleted');
    }
};
?>

<div class="admin-contact-messages">
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-contact.page_title') }}</h1>
            <p>{{ __('admin-contact.subtitle', ['total' => $this->summary['total'], 'unread' => $this->summary['unread']]) }}</p>
        </div>
        @if($this->summary['unread'] > 0)
            <button type="button" class="admin-btn-secondary" wire:click="markAllRead">{{ __('admin-contact.mark_all_read') }}</button>
        @endif
    </div>

    @if($notice)
        <div class="admin-notice">{{ $notice }}</div>
    @endif

    <div class="admin-filter-row">
        <div class="admin-search-box" style="width:340px;">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('admin-contact.search_placeholder') }}">
        </div>

        <select class="admin-mini-select" wire:model.live="filter">
            <option value="all">{{ __('admin-contact.filter_all') }}</option>
            <option value="unread">{{ __('admin-contact.filter_unread') }}</option>
            <option value="read">{{ __('admin-contact.filter_read') }}</option>
        </select>
    </div>

    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>{{ __('admin-contact.col_status') }}</th>
                    <th>{{ __('admin-contact.col_sender') }}</th>
                    <th>{{ __('admin-contact.col_message') }}</th>
                    <th>{{ __('admin-contact.col_date') }}</th>
                    <th>{{ __('admin-contact.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->messages as $msg)
                    <tr wire:key="msg-{{ $msg->id }}" class="{{ $msg->read_at ? '' : 'admin-row-unread' }}">
                        <td>
                            <span class="admin-status-pill {{ $msg->read_at ? 'read' : 'unread' }}">
                                {{ $msg->read_at ? __('admin-contact.status_read') : __('admin-contact.status_unread') }}
                            </span>
                        </td>
                        <td>
                            <div class="admin-msg-sender">
                                <div class="name">{{ $msg->name }}</div>
                                <div class="email">{{ $msg->email }}</div>
                            </div>
                        </td>
                        <td>
                            <div class="admin-msg-preview">{{ Str::limit($msg->message, 90) }}</div>
                        </td>
                        <td>
                            <div class="admin-msg-date">{{ $msg->created_at->translatedFormat('d M Y') }}<br><span>{{ $msg->created_at->format('H:i') }}</span></div>
                        </td>
                        <td>
                            <div class="admin-msg-actions">
                                <button type="button" class="admin-row-action" title="{{ __('admin-contact.view') }}" wire:click="openMessage({{ $msg->id }})">
                                    <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                                <button type="button" class="admin-row-action" title="{{ $msg->read_at ? __('admin-contact.mark_unread') : __('admin-contact.mark_read') }}" wire:click="toggleRead({{ $msg->id }})">
                                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
                                </button>
                                <button type="button" class="admin-row-action danger" title="{{ __('admin-contact.delete') }}"
                                        wire:click="delete({{ $msg->id }})"
                                        wire:confirm="{{ __('admin-contact.delete_confirm') }}">
                                    <svg viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="admin-empty">
                                {{ (trim($search) !== '' || $filter !== 'all') ? __('admin-contact.no_results') : __('admin-contact.no_messages') }}
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($this->total > 0)
        @php
            $from = (($currentPage - 1) * $perPage) + 1;
            $to = min($currentPage * $perPage, $this->total);
        @endphp
        <div class="admin-pagination">
            <div class="info">{{ __('admin-contact.page_info', ['from' => $from, 'to' => $to, 'total' => $this->total]) }}</div>
            <div class="pages">
                <button type="button" class="admin-page-btn" wire:click="goToPage({{ $currentPage - 1 }})" @disabled($currentPage <= 1)>‹</button>
                @for($p = 1; $p <= $this->lastPage; $p++)
                    <button type="button" class="admin-page-btn {{ $p === $currentPage ? 'active' : '' }}" wire:click="goToPage({{ $p }})">{{ $p }}</button>
                @endfor
                <button type="button" class="admin-page-btn" wire:click="goToPage({{ $currentPage + 1 }})" @disabled($currentPage >= $this->lastPage)>›</button>
            </div>
        </div>
    @endif

    {{-- MODAL DETAIL PESAN --}}
    @if($this->viewing)
        <div class="admin-modal-overlay" wire:click.self="closeView" wire:key="modal-{{ $this->viewing->id }}">
            <div class="admin-modal-box">
                <div class="modal-head">
                    <h3>{{ __('admin-contact.detail_title') }}</h3>
                    <button type="button" class="admin-modal-close" wire:click="closeView" aria-label="{{ __('admin-contact.close') }}">
                        <svg viewBox="0 0 24 24"><path d="M18 6L6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="admin-msg-detail-meta">
                    <div>
                        <div class="lbl">{{ __('admin-contact.from') }}</div>
                        <div class="val">{{ $this->viewing->name }}</div>
                    </div>
                    <div>
                        <div class="lbl">{{ __('admin-contact.email') }}</div>
                        <div class="val">{{ $this->viewing->email }}</div>
                    </div>
                    <div>
                        <div class="lbl">{{ __('admin-contact.sent_at') }}</div>
                        <div class="val">{{ $this->viewing->created_at->translatedFormat('d M Y, H:i') }}</div>
                    </div>
                </div>

                <div class="admin-msg-full">{{ $this->viewing->message }}</div>

                <div class="admin-modal-actions">
                    <button type="button" class="admin-btn-secondary" wire:click="closeView">{{ __('admin-contact.close') }}</button>
                    <a class="admin-btn-primary"
                       href="https://mail.google.com/mail/?view=cm&fs=1&to={{ urlencode($this->viewing->email) }}"
                       target="_blank" rel="noopener">{{ __('admin-contact.reply_email') }}</a>
                </div>
            </div>
        </div>
    @endif
</div>