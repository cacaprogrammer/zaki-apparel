<x-layouts.user :title="__('address.page_title') . ' — Zaki Apparel'">
    @vite(array_filter([
        'resources/css/landing.css',
        'resources/css/profile.css',
        file_exists(resource_path('css/address.css')) ? 'resources/css/address.css' : null,
    ]))

    <livewire:address />
</x-layouts.user>