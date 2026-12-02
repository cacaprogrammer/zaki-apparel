<?php

return [
    'page_title' => 'My Notifications',
    'unread_count' => ':count unread notifications',
    'mark_all_read' => 'Mark all as read',
    'today' => 'Today',
    'yesterday' => 'Yesterday',
    'this_week' => 'This Week',
    'earlier' => 'Earlier',
    'no_notifications' => 'No notifications yet.',
    'view_order' => 'View order details',
    'view_product' => 'View product',
    'write_review' => 'Write a review',
    'load_more' => 'Load more',
    'generic_title' => 'New notification',

    'items' => [
        'payment_paid' => [
            'title' => 'Payment received',
            'desc' => 'Payment for order #:order was confirmed. We are preparing your order.',
        ],
        'payment_failed' => [
            'title' => 'Payment failed',
            'desc' => 'Payment for order #:order failed, so the order was cancelled.',
        ],
        'payment_expired' => [
            'title' => 'Payment time expired',
            'desc' => 'The payment time for order #:order has run out, so the order was cancelled.',
        ],
        'order_processing' => [
            'title' => 'Your order is being processed',
            'desc' => 'Order #:order is being prepared by our team.',
        ],
        'order_shipped' => [
            'title' => 'Your order has been shipped',
            'desc' => 'Order #:order is on its way to your address.',
        ],
        'order_delivered' => [
            'title' => 'Order marked as received',
            'desc' => 'Order #:order has been marked as received. You can now review your items.',
        ],
        'order_cancelled' => [
            'title' => 'Order cancelled',
            'desc' => 'Order #:order was cancelled.',
        ],
        'review_reply_seller' => [
            'title' => 'The seller replied to your review',
            'desc' => 'On :product: “:preview”',
        ],
        'review_reply_user' => [
            'title' => 'New reply to your review',
            'desc' => 'On :product: “:preview”',
        ],
        'promo_new' => [
            'title' => 'New promo for you',
            'desc' => 'Use code :code at Checkout to get :discount off.',
        ],
    ],
];