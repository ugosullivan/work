<?php

// Site settings. Values come from the root .env; there is no settings table.

return [

    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // Bearer token the hub (me.ugosullivan.com) sends to read /api/hub/*.
    // Leave it empty to switch the API off.
    'hub_token' => env('HUB_API_TOKEN'),

    // Bearer token the iPhone widget sends to read /api/widget/summary.
    // Leave it empty to switch the widget API off.
    'widget_token' => env('WIDGET_API_TOKEN'),

    'currency' => env('SITE_CURRENCY', 'GBP'),

];
