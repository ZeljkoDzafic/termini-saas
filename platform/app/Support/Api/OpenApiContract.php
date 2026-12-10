<?php

declare(strict_types=1);

namespace App\Support\Api;

/**
 * Citac OpenAPI ugovora bez YAML zavisnosti (stack je zakljucan): ugovor ima stalan oblik
 * (`paths:` -> `  /putanja:` -> `    metoda:`), pa je dovoljan citac po redovima. Koristi ga test koji
 * pada kad ruta nije u ugovoru i javna stranica `/api-docs`.
 *
 * Izvor istine je `.specify/specs/001-core-platform/contracts/openapi.yaml`; kopija koja se servira
 * (u kontejneru nema `.specify`) je `resources/api/openapi.yaml`, a test pada ako se razilaze.
 */
final class OpenApiContract
{
    public const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public static function servedPath(): string
    {
        return resource_path('api/openapi.yaml');
    }

    public static function sourcePath(): string
    {
        return base_path('../.specify/specs/001-core-platform/contracts/openapi.yaml');
    }

    /**
     * @return list<array{method: string, path: string, summary: string, tag: string, secured: bool}>
     */
    public static function operations(?string $yaml = null): array
    {
        $yaml ??= (string) file_get_contents(self::servedPath());
        $inPaths = false;
        $path = null;
        /** @var array{method: string, path: string, summary: string, tag: string, secured: bool}|null $current */
        $current = null;
        /** @var list<array{method: string, path: string, summary: string, tag: string, secured: bool}> $ops */
        $ops = [];

        foreach (preg_split('/\R/', $yaml) ?: [] as $line) {
            if (preg_match('/^paths:\s*$/', $line) === 1) {
                $inPaths = true;

                continue;
            }

            if ($inPaths && preg_match('/^\S/', $line) === 1) {
                break;
            }

            if (! $inPaths) {
                continue;
            }

            if (preg_match('#^  (/\S*):\s*$#', $line, $m) === 1) {
                if ($current !== null) {
                    $ops[] = $current;
                    $current = null;
                }
                $path = $m[1];

                continue;
            }

            if ($path !== null && preg_match('/^    ('.implode('|', self::METHODS).'):\s*$/', $line, $m) === 1) {
                if ($current !== null) {
                    $ops[] = $current;
                }
                $current = ['method' => $m[1], 'path' => $path, 'summary' => '', 'tag' => '', 'secured' => true];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/^      summary:\s*(.+)$/', $line, $m) === 1) {
                $current['summary'] = trim($m[1], " '\"");
            } elseif (preg_match('/^      tags:\s*\[(.+)\]\s*$/', $line, $m) === 1) {
                $current['tag'] = trim(explode(',', $m[1])[0], " '\"");
            } elseif (preg_match('/^      security:\s*\[\]\s*$/', $line) === 1) {
                $current['secured'] = false;
            }
        }

        if ($current !== null) {
            $ops[] = $current;
        }

        return $ops;
    }

    /** Putanja bez imena parametara: `/a/{x}/b` i `/a/{id}/b` su ista operacija. */
    public static function normalize(string $path): string
    {
        return '/'.trim((string) preg_replace('/\{[^}]+\}/', '{}', $path), '/');
    }
}
