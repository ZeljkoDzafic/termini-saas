<?php

return [

    'driver' => env('SESSION_DRIVER', 'redis'),

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => false,

    'encrypt' => env('SESSION_ENCRYPT', false),

    'connection' => env('SESSION_CONNECTION', 'default'),

    'table' => 'sessions',

    'store' => env('SESSION_STORE'),

    'lottery' => [2, 100],

    'cookie' => env('SESSION_COOKIE', 'dentalhub_session'),

    'path' => '/',

    'domain' => env('SESSION_DOMAIN'),

    /*
     * Default je TRUE, ne null: bez Secure atributa browser salje `dentalhub_session` i preko
     * cistog HTTP-a, pa napadac na istoj mrezi (hotelski/kafanski Wi-Fi) preuzme sesiju
     * stomatologa jednim `<img src="http://...">` na bilo kojoj plaintext stranici — http_only i
     * same_site tu ne pomazu. Zdravstveni podaci ne smiju visiti o tome da li je neko postavio
     * env varijablu. Lokalni razvoj preko http://localhost:8090 postavlja
     * SESSION_SECURE_COOKIE=false u svom .env-u (vidi .env.example).
     */
    'secure' => env('SESSION_SECURE_COOKIE', true),

    'http_only' => true,

    'same_site' => 'lax',

    'partitioned' => false,

];
