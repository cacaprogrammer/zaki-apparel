<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use App\Models\ChatMessage;

new class extends Component {
    // 'count' = angka merah di menu sidebar, 'dot' = titik kecil di ikon akun navbar.
    public string $mode = 'count';

    public function mount(string $mode = 'count'): void
    {
        $this->mode = $mode === 'dot' ? 'dot' : 'count';
    }

    /**
     * Jumlah balasan admin yang belum dibaca pembeli yang sedang login.
     * Pesan ditandai dibaca otomatis saat pembeli membuka halaman Chat,
     * jadi angkanya selalu akurat dan hilang dengan sendirinya.
     */
    public function getUnreadProperty(): int
    {
        if (! Auth::check()) {
            return 0;
        }

        return ChatMessage::where('is_from_admin', true)
            ->whereNull('read_at')
            ->whereHas('conversation', fn ($q) => $q->where('user_id', Auth::id()))
            ->count();
    }
};
?>

{{-- display:contents supaya lencana ikut tata letak induknya (menu sidebar atau tombol ikon akun) --}}
<span style="display:contents;" wire:poll.10s>
    @if($this->unread > 0)
        @if($mode === 'dot')
            {{-- Gaya sama dengan titik notifikasi di navbar (nav-notif-dot) --}}
            <span class="nav-notif-dot"></span>
        @else
            <span class="nav-badge-count">{{ $this->unread > 99 ? '99+' : $this->unread }}</span>
        @endif
    @endif
</span>