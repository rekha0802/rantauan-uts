<?php

return [
    'secret' => env('JWT_SECRET'),
    'issuer' => env('JWT_ISSUER', 'http://localhost:8000'),
    'audience' => 'rantauan-inventory',
    'ttl' => 900,
];
