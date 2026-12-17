<?php

return [
    'messages' => [
        'vouchers_create' => [
            'success' => 'Created and activated :shortcode :start to :shortcode :end',
            'overlap' => 'Some vouchers in that range already exist; no vouchers were created.',
            'failure' => 'Database error, unable to create vouchers.',
            'width_padded' => 'This area\'s vouchers are zero-padded to :width digits; type the start and end the same way. No vouchers were created.',
            'width_unpadded' => 'This area\'s vouchers have no leading zeros and the shortest has :width digits; a zero-padded start cannot be longer than that. No vouchers were created.',
            'width_mixed' => 'This area already has vouchers zero-padded to more than one width, so new zero-padded or shorter batches cannot be added. No vouchers were created.',
        ],
        'vouchers_batchretiretransition' => [
            'blocked' => 'The voucher range given does not contain any vouchers that are voidable',
            'success' => ':success_codes have been :transition_to. :fail_code_details',
        ],
        'vouchers_delivery' => [
            'blocked' => 'The voucher range given contains some vouchers that have already been delivered',
            'success' => 'Delivery to :centre_name created',
            'failure' => 'Database error, unable to create a delivery'
        ],
    ],
];
