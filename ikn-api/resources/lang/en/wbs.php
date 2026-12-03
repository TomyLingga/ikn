<?php

// Email telling admins about a new WBS report (ASUMSI A-115). It never carries the report content.
return [
    'mail' => [
        'new' => [
            'subject' => 'New WBS report :code',
            'intro' => 'A new report came in through the Whistle Blowing System.',
            'privacy' => 'The report content is not sent by email. Open the WBS page in the admin panel to read it.',
            'button' => 'Open the WBS page',
        ],
        'label' => [
            'code' => 'Report code',
            'received_at' => 'Received at',
        ],
    ],
];
