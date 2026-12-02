<?php

// Which websites may call this API from a browser.
// Only the Clinic frontend is allowed. Set FRONTEND_URL in .env to its exact address
// (comma separated if there is more than one, e.g. "http://clinic.local,http://192.168.1.60:8080").

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],

    'allowed_origins' => array_filter(array_map('trim', explode(',', env('FRONTEND_URL', 'http://localhost:5173')))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => [],

    // Browsers may reuse a preflight answer for 2 hours instead of asking before every request
    'max_age' => 7200,

    // Login uses a Bearer token, not cookies
    'supports_credentials' => false,

];
