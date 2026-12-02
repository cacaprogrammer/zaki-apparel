<x-layouts.user :title="__('wishlist.title') . ' — Zaki Apparel'">
    @vite(['resources/css/landing.css', 'resources/css/profile.css', 'resources/css/wishlist.css'])

    <livewire:wishlist />
</x-layouts.user>