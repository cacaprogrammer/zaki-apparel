<?php

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use App\Models\AdminNotification;

new class extends Component {
    public bool $active = false;

    public function mount(bool $active = false): void
    {
        $this->active = $active;
    }

    #[Computed]
    public function hasUnread(): bool
    {
        return AdminNotification::whereNull('read_at')->exists();
    }

    // Dipanggil saat halaman Notifikasi menandai notifikasi sudah dibaca,
    // supaya titik merah langsung hilang tanpa menunggu polling berikutnya.
    #[On('notifications-updated')]
    public function refreshBell(): void
    {
    }
};
?>

<a wire:poll.10s
   class="admin-icon-btn {{ $active ? 'active' : '' }}"
   style="position:relative;"
   href="{{ route('admin.notifications') }}"
   aria-label="{{ __('admin-notifications.page_title') }}"
   title="{{ __('admin-notifications.page_title') }}">
    <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
    @if($this->hasUnread)
        <span style="position:absolute; top:8px; right:9px; width:9px; height:9px; border-radius:50%; background:#E5636B; border:2px solid #fff;"></span>
    @endif
</a>