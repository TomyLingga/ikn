<?php

// Price quote requests (RFQ) and sample requests (ASUMSI A-100, A-101).
return [
    'kind' => [
        'rfq' => 'Quote request',
        'sample' => 'Sample request',
    ],

    'status' => [
        'rfq' => [
            'new' => 'New',
            'in_progress' => 'In progress',
            'quoted' => 'Offer sent',
            'accepted' => 'Offer accepted',
            'ordered' => 'Ordered',
            'closed' => 'Closed',
            'cancelled' => 'Cancelled',
        ],
        'sample' => [
            'new' => 'New',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'shipped' => 'Shipped',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
        ],
        'contact' => [
            'new' => 'New',
            'in_progress' => 'In progress',
            'done' => 'Done',
        ],
    ],

    'payer' => [
        'ikn' => 'Paid by PT IKN',
        'customer' => 'Paid by the requester',
    ],

    'received' => 'We have received request :number. A tracking link has been sent to your email.',
    'not_found' => 'Request not found. Check the number and email you entered.',
    'invalid_transition' => 'The status cannot change from :from to :to.',
    'region_invalid' => 'Choose a province and regency/city from the list.',
    'product_invalid' => 'Product not found or not listed.',
    'no_attachment' => 'This request has no attachment.',

    'mail' => [
        'track_button' => 'View request',
        'track_hint' => 'Keep this email. The link below opens your request at any time, without logging in.',
        'open_admin' => 'Open in admin panel',
        'received' => [
            'subject' => ':kind :number received',
            'intro' => 'Thank you. We have received your :kind with number :number. Our team will review it and update you by email.',
        ],
        'status' => [
            'subject' => 'Request :number: :status',
            'intro' => [
                'default' => 'The status of request :number is now: :status.',
                'rfq' => [
                    'in_progress' => 'Our team is working on quote request :number.',
                    'closed' => 'Quote request :number has been handled and closed.',
                    'cancelled' => 'Quote request :number has been cancelled.',
                ],
                'sample' => [
                    'approved' => 'Sample request :number has been approved. We will prepare and ship the samples.',
                    'rejected' => 'We are sorry, we cannot fulfil sample request :number.',
                    'shipped' => 'The samples for request :number have been shipped.',
                    'delivered' => 'The samples for request :number are recorded as delivered.',
                    'cancelled' => 'Sample request :number has been cancelled.',
                ],
            ],
            'payer' => [
                'ikn' => 'PT IKN pays the sample shipping cost.',
                'customer' => 'The requester pays the sample shipping cost. Our team will contact you about the payment.',
            ],
        ],
        'admin' => [
            'subject' => 'New :kind :number from :company',
            'intro' => 'A new :kind :number came in from :company. Details below.',
        ],
        'contact' => [
            'subject' => 'New contact message from :name',
            'intro' => ':name sent a message through the site contact form.',
        ],
        'label' => [
            'company' => 'Company',
            'pic' => 'PIC',
            'address' => 'Company address',
            'shipping_address' => 'Sample shipping address',
            'remark' => 'Remark',
            'note' => 'Note from our team',
            'reason' => 'Reason',
            'courier' => 'Courier',
            'tracking_number' => 'Tracking number',
            'shipped_at' => 'Ship date',
            'phone' => 'Phone',
            'subject' => 'Subject',
        ],
    ],

    'attributes' => [
        'companyName' => 'company name',
        'businessType' => 'type of business',
        'businessTypeOther' => 'other type of business',
        'companyAddress.countryCode' => 'country',
        'companyAddress.provinceCode' => 'province',
        'companyAddress.regencyCode' => 'regency/city',
        'companyAddress.province' => 'province/state',
        'companyAddress.city' => 'city',
        'companyAddress.addressLine' => 'address',
        'companyAddress.lat' => 'map pin',
        'companyAddress.lng' => 'map pin',
        'shippingAddress.countryCode' => 'country',
        'shippingAddress.provinceCode' => 'province',
        'shippingAddress.regencyCode' => 'regency/city',
        'shippingAddress.province' => 'province/state',
        'shippingAddress.city' => 'city',
        'shippingAddress.addressLine' => 'address',
        'shippingAddress.postalCode' => 'postal code',
        'shippingAddress.lat' => 'map pin',
        'shippingAddress.lng' => 'map pin',
        'picName' => 'PIC name',
        'picPhone' => 'PIC mobile/WhatsApp',
        'picEmail' => 'PIC email',
        'remark' => 'remark',
        'items' => 'products',
        'items.*.productId' => 'product',
        'items.*.quantity' => 'quantity',
        'items.*.specNote' => 'specification note',
        'attachment' => 'attachment',
        'shippingPayer' => 'shipping payer',
        'note' => 'note',
        'courier' => 'courier',
        'trackingNumber' => 'tracking number',
        'shippedAt' => 'ship date',
        'number' => 'request number',
        'email' => 'email',
    ],
];
