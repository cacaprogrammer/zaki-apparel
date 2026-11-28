<?php

return [
    'card_title' => 'Shipping',
    'courier' => 'Courier',
    'destination' => 'Destination',
    'weight' => 'Weight',
    'tracking_number' => 'Tracking Number',
    'no_tracking' => 'No tracking number yet',

    'tracking_placeholder' => 'Example: JNE1234567890',
    'tracking_help' => 'Enter the tracking number from the courier. 5 to 40 characters: letters, numbers, and hyphens.',
    'save_tracking' => 'Save Tracking Number',
    'tracking_saved' => 'Tracking number saved.',

    'tracking_required' => 'The tracking number is required.',
    'tracking_min' => 'The tracking number must be at least 5 characters.',
    'tracking_max' => 'The tracking number may not be longer than 40 characters.',
    'tracking_format' => 'The tracking number may only contain letters, numbers, and hyphens.',
    'tracking_taken' => 'This tracking number is already used by another order.',
    'cannot_edit_cancelled' => 'The tracking number cannot be changed for a cancelled order.',
    'cannot_edit_delivered' => 'The tracking number cannot be changed after the order is delivered.',

    'resi_required' => 'Enter and save the tracking number first before changing the status to Shipped or Delivered.',
    'status_hint' => 'Shipped and Delivered statuses require a tracking number.',
];