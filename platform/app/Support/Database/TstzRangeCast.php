<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * @implements CastsAttributes<TimeRange|null, TimeRange|null>
 */
final class TstzRangeCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?TimeRange
    {
        if ($value === null) {
            return null;
        }

        $bounds = RangeLiteral::parse((string) $value);

        return new TimeRange(
            start: $bounds['start'] !== null ? CarbonImmutable::parse($bounds['start']) : null,
            end: $bounds['end'] !== null ? CarbonImmutable::parse($bounds['end']) : null,
            startInclusive: $bounds['startInclusive'],
            endInclusive: $bounds['endInclusive'],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof TimeRange) {
            throw new InvalidArgumentException(sprintf('%s ocekuje instancu %s.', self::class, TimeRange::class));
        }

        return RangeLiteral::format(
            startInclusive: $value->startInclusive,
            start: $value->start?->toIso8601String(),
            end: $value->end?->toIso8601String(),
            endInclusive: $value->endInclusive,
        );
    }
}
