<?php

return [

    /*
    |---------------------------------------------------------------------------
    | Izbor provajdera
    |---------------------------------------------------------------------------
    | Jedna env varijabla bira provajdera, bez izmjene koda: MAIL_MAILER =
    | smtp | mailgun | sendgrid | brevo | mailchimp | rotating | log | array
    |
    | Nativno (Symfony/Laravel transport vec u vendor/): smtp, sendmail, log,
    | array, ses, sesv2, failover, roundrobin.
    | Kroz sopstveni HTTP-API transport (app/Mail/Transport/*, registrovan u
    | App\Providers\MailTransportServiceProvider): mailgun, sendgrid, brevo,
    | mailchimp. Mailgun je tu iako Laravel ima `mailgun` drajver — taj drajver
    | trazi paket `symfony/mailgun-mailer` koji nije instaliran; detalji su u
    | docblocku MailTransportServiceProvider.
    */

    'default' => env('MAIL_MAILER', 'smtp'),

    /*
    | MAIL_API_TIMEOUT (sekunde) vazi samo za mailgun/sendgrid/brevo/mailchimp i
    | zivi kao `timeout` kljuc unutar svakog od tih mailera (tako ga Laravel
    | proslijedi u Mail::extend closure). Kratko namjerno: slanje OTP-a i
    | podsjetnika ide kroz queue (Horizon), pa je bolje brzo pasti i ponoviti
    | nego drzati worker zauzet minutu na jednoj poruci.
    */

    'mailers' => [

        // Radi sa BILO CIJIM SMTP-om. Lokalno: Mailpit servis iz docker-compose.yml
        // (host mailpit, port 1025, UI 8025). Produkcijski SMTP: postavi
        // MAIL_HOST/MAIL_PORT/MAIL_USERNAME/MAIL_PASSWORD, po potrebi MAIL_SCHEME=smtps.
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', 'mailpit'),
            'port' => env('MAIL_PORT', 1025),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
        ],

        // App\Mail\Transport\MailgunApiTransport — Basic auth (api:MAILGUN_SECRET),
        // POST {endpoint}/v3/{domain}/messages.mime.
        // MAILGUN_ENDPOINT: api.eu.mailgun.net za EU nalog (preporuceno zbog GDPR-a),
        // api.mailgun.net za US nalog.
        'mailgun' => [
            'transport' => 'mailgun',
            'key' => env('MAILGUN_SECRET'),
            'domain' => env('MAILGUN_DOMAIN'),
            'endpoint' => env('MAILGUN_ENDPOINT', 'api.eu.mailgun.net'),
            'timeout' => env('MAIL_API_TIMEOUT', 15),
        ],

        // App\Mail\Transport\SendGridApiTransport — Authorization: Bearer,
        // POST {endpoint}/v3/mail/send.
        'sendgrid' => [
            'transport' => 'sendgrid',
            'key' => env('SENDGRID_API_KEY'),
            'endpoint' => env('SENDGRID_ENDPOINT', 'https://api.sendgrid.com'),
            'timeout' => env('MAIL_API_TIMEOUT', 15),
        ],

        // App\Mail\Transport\BrevoApiTransport — zaglavlje `api-key`,
        // POST {endpoint}/v3/smtp/email.
        'brevo' => [
            'transport' => 'brevo',
            'key' => env('BREVO_API_KEY'),
            'endpoint' => env('BREVO_ENDPOINT', 'https://api.brevo.com'),
            'timeout' => env('MAIL_API_TIMEOUT', 15),
        ],

        // App\Mail\Transport\MailchimpTransactionalApiTransport (Mandrill) — kljuc ide u
        // TIJELU zahtjeva, POST {endpoint}/api/1.0/messages/send.json.
        'mailchimp' => [
            'transport' => 'mailchimp',
            'key' => env('MAILCHIMP_TRANSACTIONAL_API_KEY'),
            'endpoint' => env('MAILCHIMP_TRANSACTIONAL_ENDPOINT', 'https://mandrillapp.com'),
            'timeout' => env('MAIL_API_TIMEOUT', 15),
        ],

        // SAMO lokalno/test. `log` transport upisuje CIJELU poruku (subject + tijelo) u
        // aplikacioni log, sto je u produkciji direktno krsenje AGENTS.md pravila 7
        // (log ne smije sadrzati anamnezu, simptome, token). Nikad MAIL_MAILER=log u
        // staging/produkciji — za pregled poruka lokalno koristi Mailpit (smtp).
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        // Rotacija besplatnih SMTP provajdera po kvotama; vidi config/mail_rotation.php, docs/MAIL-ROTATION.md.
        'rotating' => [
            'transport' => 'rotating',
        ],

        // Za testove: poruke se drze u memoriji (Mail::fake() ga koristi implicitno).
        'array' => [
            'transport' => 'array',
        ],

    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'no-reply@nadjitermin.com'),
        'name' => env('MAIL_FROM_NAME', 'NađiTermin'),
    ],

];
