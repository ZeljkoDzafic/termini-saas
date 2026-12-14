<?php

namespace App\Support\MailRotation;

/** Reads config/mail_rotation.php (credentials come from env only) into ProviderConfig objects. */
class ProviderRegistry
{
    /** @return array<string, ProviderConfig> every defined provider, in config order */
    public function all(): array
    {
        $out = [];
        foreach ((array) config('mail_rotation.providers', []) as $name => $c) {
            $out[(string) $name] = ProviderConfig::fromArray((string) $name, array_filter(is_array($c) ? $c : [], 'is_string', ARRAY_FILTER_USE_KEY));
        }

        return $out;
    }

    public function find(string $name): ?ProviderConfig
    {
        return $this->all()[$name] ?? null;
    }

    public function environment(): string
    {
        return Cast::string(config('app.env', 'production'));
    }

    /**
     * Why a provider is out of the rotation by configuration alone (null = eligible). Outside
     * production, when a sandbox provider is usable, it is the only one: nothing real is sent.
     */
    public function ineligibleReason(ProviderConfig $p): ?string
    {
        if (! $p->enabled) {
            return 'disabled';
        }
        if (! $p->isConfigured()) {
            return 'not_configured';
        }
        if (! $p->allowedIn($this->environment())) {
            return 'not_allowed_in_environment';
        }
        if ($this->environment() !== 'production' && ! $p->sandbox && $this->sandboxExclusive()) {
            return 'sandbox_only_environment';
        }

        return null;
    }

    /** @return list<ProviderConfig> */
    public function eligible(): array
    {
        return array_values(array_filter($this->all(), fn (ProviderConfig $p) => $this->ineligibleReason($p) === null));
    }

    private function sandboxExclusive(): bool
    {
        if (! config('mail_rotation.sandbox_exclusive', true)) {
            return false;
        }
        foreach ($this->all() as $p) {
            if ($p->sandbox && $p->enabled && $p->isConfigured() && $p->allowedIn($this->environment())) {
                return true;
            }
        }

        return false;
    }
}
