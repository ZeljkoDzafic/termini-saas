<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Support\Api\OpenApiContract;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * PX-43: ugovor (openapi.yaml) i rute su sinhronizovani — test pada kad API ruta nije u ugovoru.
 */
final class OpenApiContractTest extends TestCase
{
    /** Rute koje namjerno nisu u ugovoru (isti presedan kao ranije: oblik tijela diktira treca strana). */
    private const array EXEMPT_PREFIXES = ['webhooks/', 'up'];

    public function test_every_api_route_is_documented_in_the_contract(): void
    {
        $documented = [];
        foreach (OpenApiContract::operations() as $op) {
            $documented[$op['method'].' '.OpenApiContract::normalize($op['path'])] = true;
        }

        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            $isApi = preg_match('#^(public|patient|patients|staff|integration)/#', $uri) === 1 && ! str_starts_with($uri, 'patient/login');
            $exempt = collect(self::EXEMPT_PREFIXES)->contains(fn (string $p): bool => str_starts_with($uri, $p));

            if (! $isApi || $exempt || ! in_array('api', $route->gatherMiddleware(), true)) {
                continue;
            }

            /** @var list<string> $methods */
            $methods = $route->methods();

            foreach ($methods as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $key = strtolower($method).' '.OpenApiContract::normalize($uri);
                if (! isset($documented[$key])) {
                    $missing[] = strtoupper($method).' /'.$uri;
                }
            }
        }

        $this->assertSame([], $missing, "Rute koje nisu u openapi.yaml:\n".implode("\n", $missing));
    }

    public function test_served_copy_matches_the_source_contract(): void
    {
        $source = OpenApiContract::sourcePath();

        if (! is_file($source)) {
            $this->markTestSkipped('Izvorni ugovor nije dostupan (kontejner bez .specify).');
        }

        $this->assertSame(file_get_contents($source), file_get_contents(OpenApiContract::servedPath()), 'Kopiraj ugovor u platform/resources/api/openapi.yaml.');
    }

    public function test_contract_has_parsable_operations_and_the_integration_scheme(): void
    {
        $this->assertNotEmpty(OpenApiContract::operations());
        $this->assertStringContainsString('apiKeyAuth', (string) file_get_contents(OpenApiContract::servedPath()));
    }
}
