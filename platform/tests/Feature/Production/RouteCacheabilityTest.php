<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Tests\TestCase;

/**
 * Produkcijski entrypoint (`platform/docker/entrypoint.sh`) pokrece `php artisan route:cache` pri
 * startu SVAKOG kontejnera. Ako ta komanda pukne, ne podize se ni app, ni worker, ni scheduler —
 * cijela produkcija stoji. Lokalno se to nikad ne primijeti jer se u razvoju rute ne kesiraju
 * (`APP_PRODUCTION_BOOT=false` u docker-compose.yml).
 *
 * Test namjerno pokrece STVARNU komandu umjesto da provjerava neki uslov "koji bi je oborio":
 * Laravel od v9 serijalizuje i Closure rute (`laravel/serializable-closure`), a `/storage/{path}`
 * i tri Filament rute u ovoj aplikaciji jesu Closure i uredno se kesiraju. Spisak stvari koje
 * `route:cache` ne podnosi nije stabilan izmedju verzija — sama komanda jeste.
 */
final class RouteCacheabilityTest extends TestCase
{
    public function test_route_cache_command_succeeds(): void
    {
        $this->artisanCommand('route:cache')->assertSuccessful();

        // Kesirane rute se NE smiju ostaviti iza sebe: svaki sljedeci test u istom procesu bi
        // onda radio nad zamrznutim rutama iz bootstrap/cache umjesto nad stvarnim routes/*.php.
        $this->artisanCommand('route:clear')->assertSuccessful();
    }

    public function test_config_and_event_cache_commands_succeed(): void
    {
        // Isti razlog: entrypoint radi i `config:cache` i `event:cache` prije nego pusti FrankenPHP.
        $this->artisanCommand('config:cache')->assertSuccessful();
        $this->artisanCommand('config:clear')->assertSuccessful();

        $this->artisanCommand('event:cache')->assertSuccessful();
        $this->artisanCommand('event:clear')->assertSuccessful();
    }
}
