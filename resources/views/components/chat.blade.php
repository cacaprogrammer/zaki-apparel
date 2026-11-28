<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use App\Models\ChatConversation;
use App\Models\ChatMessage;

new class extends Component {
    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    #[Locked]
    public ?int $conversationId = null;
    public int $lastCount = 0;
    public string $newMessage = '';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name ?? 'Queenza';
        $this->email = $user->email ?? 'quincaa@email.com';
        $this->avatarInitial = strtoupper(substr(trim($this->name), 0, 1)) ?: 'U';

        if (Auth::check()) {
            $this->conversationId = ChatConversation::where('user_id', Auth::id())->value('id');
        }

        if ($this->conversationId) {
            $this->markAdminMessagesRead();
            $this->lastCount = ChatMessage::where('chat_conversation_id', $this->conversationId)->count();
        }
    }

    /**
     * Jumlah notifikasi belum dibaca milik pengguna yang login (untuk lencana di sidebar).
     */
    public function getUnreadNotificationCountProperty(): int
    {
        return Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
    }

    /**
     * Semua pesan pada percakapan pengguna ini, dari yang paling lama.
     */
    public function getChatMessagesProperty()
    {
        if (! $this->conversationId) {
            return collect();
        }

        return ChatMessage::where('chat_conversation_id', $this->conversationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function startChat(): void
    {
        $conversation = ChatConversation::firstOrCreate(['user_id' => Auth::id()]);

        $this->conversationId = $conversation->id;
        $this->lastCount = ChatMessage::where('chat_conversation_id', $conversation->id)->count();
    }

    public function sendMessage(): void
    {
        $body = mb_substr(trim($this->newMessage), 0, 1000);

        if ($body === '' || ! $this->conversationId) {
            return;
        }

        $conversation = ChatConversation::where('id', $this->conversationId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'sender_id' => Auth::id(),
            'is_from_admin' => false,
            'body' => $body,
        ]);

        $conversation->update(['last_message_at' => now()]);

        $this->newMessage = '';
        $this->lastCount = ChatMessage::where('chat_conversation_id', $conversation->id)->count();
        $this->dispatch('chat-scroll-bottom');
    }

    /**
     * Dipanggil polling tiap 5 detik: tandai balasan admin sebagai dibaca,
     * dan gulir ke bawah kalau ada pesan baru.
     */
    public function markRead(): void
    {
        if (! $this->conversationId) {
            return;
        }

        $this->markAdminMessagesRead();

        $count = ChatMessage::where('chat_conversation_id', $this->conversationId)->count();

        if ($count > $this->lastCount) {
            $this->lastCount = $count;
            $this->dispatch('chat-scroll-bottom');
        }
    }

    private function markAdminMessagesRead(): void
    {
        ChatMessage::where('chat_conversation_id', $this->conversationId)
            ->where('is_from_admin', true)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
};
?>

<div class="profile-wrap">
    <div class="profile-layout">

        {{-- SIDEBAR (sama seperti Profile) --}}
        <div class="profile-sidebar">
            <div class="profile-sidebar-head">
                <div class="profile-avatar profile-avatar-initial">{{ $avatarInitial }}</div>
                <div>
                    <div class="name">{{ $name }}</div>
                    <div class="email">{{ $email }}</div>
                </div>
            </div>

            <div class="profile-nav">
                <a href="{{ route('profile') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 000 18z" fill="currentColor" stroke="none"/></svg>
                    {{ __('profile.personal_information') }}
                </a>
                <a href="{{ route('my-orders') }}">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v2M16 4v2"/></svg>
                    {{ __('profile.my_orders') }}
                </a>
                <a href="{{ route('address') }}">
                    <svg viewBox="0 0 24 24"><path d="M12 21s-7-6.5-7-11a7 7 0 0114 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    {{ __('profile.address') }}
                </a>
                <a href="{{ route('settings') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 01-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 010-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 014 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 010 4h-.09a1.7 1.7 0 00-1.51 1z"/></svg>
                    {{ __('profile.settings') }}
                </a>
                <a href="{{ route('chat') }}" class="active">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    {{ __('profile.chat') }}
                </a>
                <a href="{{ route('notifications') }}">
                    <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
                    {{ __('profile.notifications') }}
                    @if($this->unreadNotificationCount > 0)
                        <span class="nav-badge-count">{{ $this->unreadNotificationCount }}</span>
                    @endif
                </a>

                <button type="button" class="logout" wire:click="$set('showLogoutModal', true)">
                    <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    {{ __('profile.logout') }}
                </button>
            </div>
        </div>

        @if($showLogoutModal)
            <div class="logout-modal-overlay">
                <div class="logout-modal-box">
                    <div class="logout-modal-icon">
                        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    </div>
                    <h3>{{ __('profile.logout_confirm_title') }}</h3>
                    <p>{{ __('profile.logout_confirm_desc') }}</p>
                    <div class="logout-modal-actions">
                        <button type="button" class="logout-cancel-btn" wire:click="$set('showLogoutModal', false)">{{ __('profile.cancel') }}</button>
                        <form method="POST" action="{{ route('logout') }}" style="flex:1;">
                            @csrf
                            <button type="submit" class="logout-confirm-btn" style="width:100%;">{{ __('profile.confirm_logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- MAIN --}}
        <div class="chat-main">
            <div class="chat-main-head">
                <h2>{{ __('chat.page_title') }}</h2>
                <div class="sub">{{ __('chat.subtitle') }}</div>
            </div>

            @if(! $conversationId)
                <div class="chat-empty">
                    <div class="chat-empty-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                    </div>
                    <h3>{{ __('chat.no_conversations') }}</h3>
                    <p>{{ __('chat.no_conversations_desc') }}</p>
                    <button type="button" class="start-chat-btn" wire:click="startChat">{{ __('chat.start_chat') }}</button>
                </div>
            @else
                <div class="chat-thread" wire:poll.5s="markRead">
                    <div class="chat-thread-head">
                        <div class="chat-thread-avatar">Z</div>
                        <div>
                            <div class="chat-thread-name">{{ __('chat.team_name') }}</div>
                            <div class="chat-thread-sub">{{ __('chat.reply_estimate') }}</div>
                        </div>
                    </div>

                    <div class="chat-messages"
                         x-data="{ scrollDown() { this.$el.scrollTop = this.$el.scrollHeight } }"
                         x-init="$nextTick(() => scrollDown())"
                         x-on:chat-scroll-bottom.window="$nextTick(() => scrollDown())">

                        {{-- Sapaan pembuka (tidak disimpan di database) --}}
                        <div class="chat-row from-team">
                            <div class="chat-mini-avatar">Z</div>
                            <div class="chat-bubble from-team">
                                <span class="chat-text">{{ __('chat.welcome_message') }}</span>
                            </div>
                        </div>

                        @foreach($this->chatMessages->groupBy(fn ($m) => $m->created_at->toDateString()) as $date => $dayMessages)
                            @php
                                $day = \Illuminate\Support\Carbon::parse($date)->locale(app()->getLocale());
                                $dayLabel = $day->isToday()
                                    ? __('chat.today')
                                    : ($day->isYesterday() ? __('chat.yesterday') : $day->translatedFormat('d F Y'));
                            @endphp

                            <div class="chat-date-sep" wire:key="sep-{{ $date }}"><span>{{ $dayLabel }}</span></div>

                            @foreach($dayMessages as $msg)
                                <div class="chat-row {{ $msg->is_from_admin ? 'from-team' : 'from-user' }}" wire:key="msg-{{ $msg->id }}">
                                    @if($msg->is_from_admin)
                                        <div class="chat-mini-avatar">Z</div>
                                    @endif
                                    <div class="chat-bubble {{ $msg->is_from_admin ? 'from-team' : 'from-user' }}">
                                        <span class="chat-text">{{ $msg->body }}</span>
                                        <span class="time">
                                            {{ $msg->created_at->format('H:i') }}
                                            @if(! $msg->is_from_admin)
                                                <span class="tick {{ $msg->read_at ? 'read' : '' }}">{{ $msg->read_at ? '✓✓' : '✓' }}</span>
                                            @endif
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>

                    <div class="chat-input-row">
                        <input type="text"
                               wire:model="newMessage"
                               wire:keydown.enter="sendMessage"
                               maxlength="1000"
                               autocomplete="off"
                               placeholder="{{ __('chat.type_message') }}">
                        <button type="button"
                                wire:click="sendMessage"
                                wire:loading.attr="disabled"
                                wire:target="sendMessage"
                                aria-label="{{ __('chat.send') }}">
                            <svg viewBox="0 0 24 24"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                            <span class="send-label">{{ __('chat.send') }}</span>
                        </button>
                    </div>
                </div>
            @endif
        </div>

    </div>
</div>