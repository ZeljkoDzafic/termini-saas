<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\LabOrder;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class LabOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(PracticeLang::t('practice.lab.label'))
                ->columns(2)
                ->schema([
                    Select::make('patient_identity_id')
                        ->label(PracticeLang::t('practice.ui.pacijent'))
                        ->options(fn (): array => PracticeOptions::patients())
                        ->searchable()
                        ->required(),
                    Select::make('provider_id')
                        ->label(PracticeLang::t('practice.consent.doctor'))
                        ->options(fn (): array => PracticeOptions::providers())
                        ->searchable(),
                    TextInput::make('lab_name')->label(PracticeLang::t('practice.lab.fields.lab_name'))->required()->maxLength(160)
                        ->datalist(fn (): array => array_values(array_filter(LabOrder::query()->distinct()->pluck('lab_name')->all(), 'is_string'))),
                    TextInput::make('lab_contact')->label(PracticeLang::t('practice.lab.fields.lab_contact'))->maxLength(160),
                    Select::make('work_type')
                        ->label(PracticeLang::t('practice.lab.fields.work_type'))
                        ->options(fn (): array => self::workTypes())
                        ->required(),
                    TextInput::make('teeth')->label(PracticeLang::t('practice.lab.fields.teeth'))->maxLength(120),
                    TextInput::make('shade')->label(PracticeLang::t('practice.lab.fields.shade'))->maxLength(40),
                    DatePicker::make('due_date')->label(PracticeLang::t('practice.lab.fields.due_date'))->native(false)->minDate(now()),
                    Textarea::make('instructions')->label(PracticeLang::t('practice.lab.fields.instructions'))->helperText(PracticeLang::t('practice.lab.fields.instructions_hint'))->rows(4)->maxLength(2000)->columnSpanFull(),
                ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function workTypes(): array
    {
        $options = [];

        foreach (LabOrder::WORK_TYPES as $type) {
            $options[$type] = PracticeLang::t('practice.lab.types.'.$type);
        }

        return $options;
    }
}
