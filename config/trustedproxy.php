<?php

return [
    // Load balancers allowed to set X-Forwarded-*: "*" on a PaaS like Render, empty on a plain server.
    'proxies' => env('TRUSTED_PROXIES'),
];
