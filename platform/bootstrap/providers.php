<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\PlatformPanelProvider;
use App\Providers\Filament\PracticePanelProvider;
use App\Providers\MailTransportServiceProvider;
use App\Support\Geo\GeoServiceProvider;
use App\Support\MailRotation\MailRotationServiceProvider;

return [
    AppServiceProvider::class,
    PracticePanelProvider::class,
    PlatformPanelProvider::class,
    // Mail::extend() registracije za provajdere bez nativnog Symfony transporta u ovoj
    // instalaciji (sendgrid/brevo/mailchimp/mailgun — vidi klasni komentar zasto i mailgun).
    MailTransportServiceProvider::class,
    GeoServiceProvider::class,
    // MAIL_MAILER=rotating: kvote besplatnih SMTP provajdera, circuit breaker, docs/MAIL-ROTATION.md.
    MailRotationServiceProvider::class,
];
