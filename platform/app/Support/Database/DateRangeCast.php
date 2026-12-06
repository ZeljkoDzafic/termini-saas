<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * @implements CastsAttributes<DateRange|null, DateRange|null>
 */
final class DateRangeCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?DateRange
    {
        if ($value === null) {
            return null;
        }

        $bounds = RangeLiteral::parse((string) $value);

        return new DateRange(
            start: $bounds['start'] !== null ? CarbonImmutable::parse($bounds['start'])->startOfDay() : null,
            end: $bounds['end'] !== null ? CarbonImmutable::parse($bounds['end'])->startOfDay() : null,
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

        if (! $value instanceof DateRange) {
            throw new InvalidArgumentException(sprintf('%s ocekuje instancu %s.', self::class, DateRange::class));
        }

        return RangeLiteral::format(
            startInclusive: $value->startInclusive,
            start: $value->start?->toDateString(),
            end: $value->end?->toDateString(),
            endInclusive: $value->endInclusive,
        );
    }
}
