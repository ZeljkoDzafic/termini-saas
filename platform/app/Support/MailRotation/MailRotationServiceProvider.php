<?php

namespace App\Support\MailRotation;

use App\Support\MailRotation\Console\MailRotationCheckCommand;
use App\Support\MailRotation\Console\MailRotationStatusCommand;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;

/** Registers the `rotating` mail transport (MAIL_MAILER=rotating) and the mail:rotation:* commands. */
class MailRotationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class);
        $this->app->singleton(ProviderTransportFactory::class);
        $this->app->singleton(RotatingTransport::class);

        // Self-registering mailer entry, so the host app's config/mail.php needs no edit.
        if (config('mail.mailers.rotating') === null) {
            config(['mail.mailers.rotating' => ['transport' => 'rotating']]);
        }
    }

    public function boot(): void
    {
        // callAfterResolving also runs at once when the manager is already resolved (another provider's
        // boot() calling Mail::extend() resolves it before this one runs); a plain afterResolving would miss it.
        $this->callAfterResolving('mail.manager', function (MailManager $manager) {
            $manager->extend('rotating', fn () => $this->app->make(RotatingTransport::class));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([MailRotationStatusCommand::class, MailRotationCheckCommand::class]);
        }
    }
}
