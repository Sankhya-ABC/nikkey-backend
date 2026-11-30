<?php

return [
    'paths' => ['api/*', 'login'],
    'allowed_methods' => ['*'],
    // Em produção, informar o endereço do frontend (ex.: http://erp.optecit.com.br:61874); vários separados por vírgula
    'allowed_origins' => array_filter(array_map('trim', explode(',', env('CORS_ALLOWED_ORIGINS', '*')))),
    'allowed_headers' => ['*'],
    'supports_credentials' => false,
];
