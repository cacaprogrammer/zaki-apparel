<?php

return [
    'window_title' => 'Notifications — Admin Zaki Apparel',
    'page_title' => 'Notifications',
    'subtitle' => ':unread unread out of :total notifications',
    'mark_all_read' => 'Mark all as read',

    'group_today' => 'Today',
    'group_yesterday' => 'Yesterday',
    'group_this_week' => 'This Week',
    'group_older' => 'Older',
    'time_yesterday' => 'Yesterday, :time',

    'customer_note' => 'Customer note: “:note”',
    'admin_note' => 'Admin note: “:note”',
    'photo_title' => 'View proof photo',
    'photo_alt' => 'Refund proof photo',

    'status_under_review' => 'Awaiting decision',
    'status_approved' => 'Approved',
    'status_rejected' => 'Rejected',
    'status_refunded' => 'Refunded',

    'approve' => 'Approve',
    'reject' => 'Reject',
    'view_order' => 'View order',
    'confirm_approve_title' => 'Approve this refund request?',
    'confirm_reject_title' => 'Reject this refund request?',
    'note_placeholder_approve' => 'Note for the customer (optional)',
    'note_placeholder_reject' => 'Reason for rejection (required)',
    'yes_approve' => 'Yes, approve',
    'yes_reject' => 'Yes, reject',
    'cancel' => 'Cancel',

    'reject_required' => 'A rejection reason is required so the customer knows why.',
    'note_max' => 'Notes can be at most 1000 characters.',

    'refund_new_title' => 'New refund request #:order',
    'refund_new_message' => ':name requested a refund of :amount. Reason: :reason.',

    // Terjemahan alasan refund (kunci = teks alasan persis seperti tersimpan di database).
    // Tambahkan baris lain di sini kalau ada alasan refund lain.
    'refund_reasons' => [
        'Barang rusak atau cacat' => 'Item damaged or defective',
    ],

    'empty' => 'No notifications yet.',
    'load_more' => 'Load more',
];