<?php

use Livewire\Component;
use App\Models\ChatMessage;

new class extends Component {
    /**
     * Jumlah pesan pembeli yang belum dibaca admin, untuk lencana di menu sidebar.
     */
    public function getUnreadProperty(): int
    {
        return ChatMessage::where('is_from_admin', false)->whereNull('read_at')->count();
    }
};
?>

<span class="admin-nav-badge-slot" wire:poll.10s>
    @if($this->unread > 0)
        <span class="admin-nav-badge">{{ $this->unread > 99 ? '99+' : $this->unread }}</span>
    @endif
</span>