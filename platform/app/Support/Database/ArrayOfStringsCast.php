<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Cast za PostgreSQL `text[]` i `uuid[]` kolone (npr. consent_grants.scopes,
 * consent_grants.source_organization_ids, provider_profiles.languages, tooth_events.surfaces).
 * PDO pgsql vraca ove kolone kao sirov `{a,b,c}` literal — nema native PHP array podrsku.
 *
 * @implements CastsAttributes<list<string>, list<string>>
 */
final class ArrayOfStringsCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [];
        }

        $raw = trim((string) $value);

        if ($raw === '' || $raw === '{}') {
            return [];
        }

        $inner = substr($raw, 1, -1);
        $elements = PostgresLiteralParser::splitTopLevel($inner);

        $values = [];
        foreach ($elements as $element) {
            $unquoted = PostgresLiteralParser::unquoteElement($element);
            if ($unquoted !== null) {
                $values[] = $unquoted;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if ($value === null) {
            $value = [];
        }

        if (! is_array($value)) {
            throw new InvalidArgumentException(sprintf('%s ocekuje niz stringova.', self::class));
        }

        $elements = array_map(
            static fn (mixed $element): string => PostgresLiteralParser::quoteElement((string) $element),
            $value,
        );

        return '{'.implode(',', $elements).'}';
    }
}
