<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Str;
use App\Models\ChatConversation;
use App\Models\ChatMessage;

new class extends Component {
    #[Locked]
    public ?int $activeConversationId = null;

    public string $search = '';
    public string $newMessage = '';
    public int $lastCount = 0;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
    }

    /**
     * Ringkasan untuk subjudul halaman: jumlah percakapan dan pesan pembeli yang belum dibaca.
     */
    public function getSummaryProperty(): array
    {
        return [
            'total' => ChatConversation::whereHas('messages')->count(),
            'unread' => ChatMessage::where('is_from_admin', false)->whereNull('read_at')->count(),
        ];
    }

    /**
     * Daftar percakapan (hanya yang sudah ada pesannya), yang terbaru di atas,
     * lengkap dengan pesan terakhir dan jumlah pesan pembeli yang belum dibaca.
     */
    public function getConversationsProperty()
    {
        return ChatConversation::query()
            ->with(['user:id,name,email', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn($q) => $q->where('is_from_admin', false)->whereNull('read_at')])
            ->whereHas('messages')
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->whereHas('user', fn($u) => $u->where('name', 'like', $term));
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function getActiveConversationProperty(): ?ChatConversation
    {
        return $this->activeConversationId
            ? ChatConversation::with('user:id,name,email')->find($this->activeConversationId)
            : null;
    }

    public function getThreadMessagesProperty()
    {
        if (! $this->activeConversationId) {
            return collect();
        }

        return ChatMessage::where('chat_conversation_id', $this->activeConversationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function selectConversation(int $id): void
    {
        $conversation = ChatConversation::find($id);

        if (! $conversation) {
            return;
        }

        $this->activeConversationId = $conversation->id;
        $this->newMessage = '';

        $this->markCustomerMessagesRead();
        $this->lastCount = ChatMessage::where('chat_conversation_id', $conversation->id)->count();
        $this->dispatch('chat-scroll-bottom');
    }

    public function sendMessage(): void
    {
        $body = mb_substr(trim($this->newMessage), 0, 1000);

        if ($body === '' || ! $this->activeConversationId) {
            return;
        }

        $conversation = ChatConversation::findOrFail($this->activeConversationId);

        ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'sender_id' => auth()->id(),
            'is_from_admin' => true,
            'body' => $body,
        ]);

        $conversation->update(['last_message_at' => now()]);

        $this->newMessage = '';
        $this->lastCount = ChatMessage::where('chat_conversation_id', $conversation->id)->count();
        $this->dispatch('chat-scroll-bottom');
    }

    /**
     * Dipanggil polling tiap 5 detik: tandai pesan pembeli yang baru masuk sebagai dibaca
     * (selama percakapannya sedang dibuka), dan gulir ke bawah kalau ada pesan baru.
     */
    public function refresh(): void
    {
        if (! $this->activeConversationId) {
            return;
        }

        $this->markCustomerMessagesRead();

        $count = ChatMessage::where('chat_conversation_id', $this->activeConversationId)->count();

        if ($count > $this->lastCount) {
            $this->lastCount = $count;
            $this->dispatch('chat-scroll-bottom');
        }
    }

    private function markCustomerMessagesRead(): void
    {
        ChatMessage::where('chat_conversation_id', $this->activeConversationId)
            ->where('is_from_admin', false)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-chat.page_title') }}</h1>
            <p>{{ __('admin-chat.subtitle', ['total' => $this->summary['total'], 'unread' => $this->summary['unread']]) }}</p>
        </div>
    </div>

    <div class="admin-chat-shell" wire:poll.5s="refresh">

        {{-- KIRI: DAFTAR PERCAKAPAN --}}
        <div class="admin-chat-list">
            <div class="admin-chat-list-head">
                <div class="admin-search-box" style="width:100%; max-width:none;">
                    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                    <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('admin-chat.search_placeholder') }}">
                </div>
            </div>

            <div class="admin-chat-list-body">
                @forelse($this->conversations as $conv)
                    @php
                        $last = $conv->latestMessage;
                        $lastTime = $last?->created_at;
                    @endphp
                    <button type="button"
                            class="admin-chat-item {{ $activeConversationId === $conv->id ? 'active' : '' }}"
                            wire:key="conv-{{ $conv->id }}"
                            wire:click="selectConversation({{ $conv->id }})">
                        <div class="admin-chat-avatar">{{ mb_strtoupper(mb_substr(trim($conv->user->name ?? '?'), 0, 1)) }}</div>
                        <div class="txt">
                            <div class="top">
                                <span class="name">{{ $conv->user->name ?? '-' }}</span>
                                @if($lastTime)
                                    <span class="time">{{ $lastTime->isToday() ? $lastTime->format('H:i') : $lastTime->translatedFormat('j M') }}</span>
                                @endif
                            </div>
                            <div class="bottom">
                                <span class="preview">
                                    @if($last)
                                        {{ $last->is_from_admin ? __('admin-chat.you_prefix') : '' }}{{ Str::limit($last->body, 38) }}
                                    @endif
                                </span>
                                @if($conv->unread_count > 0)
                                    <span class="admin-chat-unread">{{ $conv->unread_count }}</span>
                                @endif
                            </div>
                        </div>
                    </button>
                @empty
                    <div class="admin-chat-note">
                        {{ trim($search) !== '' ? __('admin-chat.no_results') : __('admin-chat.no_conversations') }}
                    </div>
                @endforelse
            </div>
        </div>

        {{-- KANAN: ISI PERCAKAPAN --}}
        <div class="admin-chat-thread">
            @if($this->activeConversation)
                <div class="admin-chat-thread-head">
                    <div class="admin-chat-avatar">{{ mb_strtoupper(mb_substr(trim($this->activeConversation->user->name ?? '?'), 0, 1)) }}</div>
                    <div>
                        <div class="name">{{ $this->activeConversation->user->name ?? '-' }}</div>
                        <div class="email">{{ $this->activeConversation->user->email ?? '' }}</div>
                    </div>
                </div>

                <div class="admin-chat-messages"
                     wire:key="thread-{{ $activeConversationId }}"
                     x-data="{ scrollDown() { this.$el.scrollTop = this.$el.scrollHeight } }"
                     x-init="$nextTick(() => scrollDown())"
                     x-on:chat-scroll-bottom.window="$nextTick(() => scrollDown())">

                    @foreach($this->threadMessages->groupBy(fn ($m) => $m->created_at->toDateString()) as $date => $dayMessages)
                        @php
                            $day = \Illuminate\Support\Carbon::parse($date)->locale(app()->getLocale());
                            $dayLabel = $day->isToday()
                                ? __('admin-chat.today')
                                : ($day->isYesterday() ? __('admin-chat.yesterday') : $day->translatedFormat('d F Y'));
                        @endphp

                        <div class="admin-chat-date-sep" wire:key="sep-{{ $date }}"><span>{{ $dayLabel }}</span></div>

                        @foreach($dayMessages as $msg)
                            <div class="admin-chat-bubble {{ $msg->is_from_admin ? 'from-admin' : 'from-customer' }}" wire:key="msg-{{ $msg->id }}">
                                <span class="text">{{ $msg->body }}</span>
                                <span class="time">
                                    {{ $msg->created_at->format('H:i') }}
                                    @if($msg->is_from_admin)
                                        <span class="tick {{ $msg->read_at ? 'read' : '' }}">{{ $msg->read_at ? '✓✓' : '✓' }}</span>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    @endforeach
                </div>

                <div class="admin-chat-input-row">
                    <input type="text" wire:model="newMessage" wire:keydown.enter="sendMessage" maxlength="1000" autocomplete="off" placeholder="{{ __('admin-chat.type_message') }}">
                    <button type="button" class="admin-btn-primary" wire:click="sendMessage">{{ __('admin-chat.send') }}</button>
                </div>
            @else
                <div class="admin-chat-blank">
                    <div class="icon-box">
                        <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    </div>
                    <p>{{ __('admin-chat.select_prompt') }}</p>
                </div>
            @endif
        </div>

    </div>
</div>