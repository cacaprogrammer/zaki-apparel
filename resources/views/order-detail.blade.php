<x-layouts.user :title="'Order ' . $orderId . ' — Zaki Apparel'">
    @vite(array_filter([
        'resources/css/landing.css',
        'resources/css/profile.css',
        file_exists(resource_path('css/order-detail.css')) ? 'resources/css/order-detail.css' : null,
    ]))

    @livewire('order-detail', ['orderId' => $orderId])
</x-layouts.user>