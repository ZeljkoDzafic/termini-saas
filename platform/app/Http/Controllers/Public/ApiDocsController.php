<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Support\Api\OpenApiContract;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * Javna dokumentacija API-ja (PX-43), generisana iz openapi.yaml — nikad ručno pisana lista, pa ne
 * može tvrditi ono čega nema u ugovoru. Sirovi ugovor je na /api-docs/openapi.yaml.
 */
final class ApiDocsController
{
    public function index(): View
    {
        $groups = [];

        foreach (OpenApiContract::operations() as $op) {
            $groups[$op['tag'] !== '' ? $op['tag'] : self::topLevel($op['path'])][] = $op;
        }

        ksort($groups);

        return view('public.api-docs', ['groups' => $groups]);
    }

    public function contract(): Response
    {
        return response((string) file_get_contents(OpenApiContract::servedPath()), 200, ['Content-Type' => 'application/yaml; charset=utf-8']);
    }

    private static function topLevel(string $path): string
    {
        return ucfirst(explode('/', trim($path, '/'))[0]);
    }
}
