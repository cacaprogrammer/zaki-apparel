<x-layouts.admin :title="__('admin-orders.order_number_title', ['number' => $orderNumber]) . ' — Admin Zaki Apparel'">
    <livewire:admin.order-detail :order-number="$orderNumber" />
</x-layouts.admin>