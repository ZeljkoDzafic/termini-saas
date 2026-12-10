<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Support\Api\OpenApiContract;
use Tests\TestCase;

final class ApiDocsPageTest extends TestCase
{
    public function test_docs_page_lists_every_operation_of_the_contract_and_serves_the_raw_file(): void
    {
        $response = $this->get('/api-docs')->assertOk();

        foreach (OpenApiContract::operations() as $op) {
            $response->assertSee($op['path'], false);
        }

        $response->assertSee('/integration/appointments', false)->assertDontSee('ntk.0', false);
        $this->get('/api-docs/openapi.yaml')->assertOk()->assertHeader('Content-Type', 'application/yaml; charset=utf-8')->assertSee('openapi: 3.1.0', false);
    }

    public function test_docs_strings_exist_in_all_locales(): void
    {
        foreach (['bs', 'hr', 'sr', 'sr-Cyrl', 'mk', 'sl', 'en'] as $locale) {
            foreach (['docs_title', 'docs_intro', 'docs_auth', 'docs_raw', 'docs_open', 'docs_secured'] as $key) {
                $this->assertNotSame('api_access.'.$key, trans('api_access.'.$key, [], $locale), "{$locale} {$key}");
            }
        }
    }
}
