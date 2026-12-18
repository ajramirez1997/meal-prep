<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Messenger relay chat widget
    |--------------------------------------------------------------------------
    |
    | The chat bubble renders on the storefronts only when this is enabled:
    | relaying messages into Messenger needs a public HTTPS URL so Meta's
    | webhook can reach the site (see README → Facebook Page & Messenger).
    |
    */

    'widget_enabled' => env('CHAT_WIDGET_ENABLED', false),

];
