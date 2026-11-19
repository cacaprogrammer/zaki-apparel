<?php

use Livewire\Component;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    public function getUnreadCountProperty(): int
    {
        return Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
    }

    /**
     * Dipanggil saat halaman Notifications menandai semua sebagai dibaca,
     * supaya titik di navbar ikut hilang tanpa menunggu polling.
     * Cukup memicu render ulang; jumlahnya dihitung ulang dari database.
     */
    #[On('notifications-read')]
    public function refreshBadge(): void
    {
    }
};
?>

<span class="nav-notif-badge-wrap" wire:poll.60s>
    @php $count = $this->unreadCount; @endphp
    @if($count > 0)
        <span class="nav-notif-dot" role="img" aria-label="{{ __('notifications.unread_count', ['count' => $count]) }}"></span>
    @endif
</span>