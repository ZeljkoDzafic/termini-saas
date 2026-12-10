<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientTag;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class ClientSegmentForm
{
    public static function configure(Schema $schema): Schema
    {
        $tags = fn (): array => ClientTag::query()->orderBy('name')->pluck('name', 'id')->all();
        $int = fn (string $key, int $min = 0, int $max = 100000): TextInput => TextInput::make('rules.'.$key)
            ->label(PracticeLang::t('growth.segments.'.$key))->numeric()->integer()->minValue($min)->maxValue($max);

        return $schema->components([
            Section::make()->description(PracticeLang::t('growth.segments.hint'))->columns(2)->schema([
                TextInput::make('name')->label(PracticeLang::t('growth.segments.name'))->required()->maxLength(80)->columnSpanFull(),
                Select::make('rules.tags_any')->label(PracticeLang::t('growth.segments.tags_any'))->multiple()->options($tags),
                Select::make('rules.tags_all')->label(PracticeLang::t('growth.segments.tags_all'))->multiple()->options($tags),
                $int('min_visits'),
                $int('max_visits'),
                $int('inactive_days', 1, 3650),
                $int('active_within_days', 1, 3650),
                $int('min_no_shows', 1, 1000),
                $int('min_loyalty_points', 1),
                $int('birthday_month', 1, 12),
                Toggle::make('rules.marketing_only')->label(PracticeLang::t('growth.segments.marketing_only'))->default(true),
            ]),
        ]);
    }
}
