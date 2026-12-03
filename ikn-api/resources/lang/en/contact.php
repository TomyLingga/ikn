<?php

// Contact message categories (ASUMSI A-114).
return [
    'category_required' => 'Choose a message category.',
    'category_inactive' => 'This category is no longer available. Choose another one.',
    'category_in_use' => 'This category still has :count messages. Move them to another category first.',
    'category_default_delete' => 'The default category cannot be deleted.',
    'category_default_inactive' => 'The default category cannot be deactivated.',
    'category_move_same' => 'Choose a different target category.',
    'help_url_invalid' => 'The link must be a site page address (starting with /) or a full http(s) address.',
    'admin_invalid' => 'This account is not an admin account.',

    'attributes' => [
        'categoryId' => 'category',
        'name' => 'category name',
        'name.id' => 'category name (ID)',
        'name.en' => 'category name (EN)',
        'emails' => 'recipient emails',
        'emails.*' => 'recipient email',
        'adminIds' => 'admin accounts',
        'adminIds.*' => 'admin account',
        'helpText.id' => 'help text (ID)',
        'helpText.en' => 'help text (EN)',
        'helpUrl' => 'help link',
        'helpLinkLabel.id' => 'link label (ID)',
        'helpLinkLabel.en' => 'link label (EN)',
        'sortOrder' => 'order',
        'isActive' => 'active status',
        'moveTo' => 'target category',
    ],
];
