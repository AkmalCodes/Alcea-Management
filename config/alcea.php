<?php

return [
    // true only while demo:build renders the static browser demo.
    'demo' => (bool) env('ALCEA_DEMO', false),

    // Requests worth more than this (RM) need the Employer's approval. The Employer can change it
    // on the Team & roles page; this is only the starting value.
    'approval_limit_default' => 100,
];
