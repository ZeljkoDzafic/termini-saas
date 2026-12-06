<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents\Schemas;

use App\Domain\Clinical\Consent\TreatmentConsentService;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

final class TreatmentConsentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(PracticeLang::t('practice.consent.label'))
                ->columns(2)
                ->schema([
                    Select::make('patient_identity_id')
                        ->label(PracticeLang::t('practice.ui.pacijent'))
                        ->options(fn (): array => PracticeOptions::patients())
                        ->default(fn (): ?string => is_string(request()->query('patient')) ? request()->query('patient') : null)
                        ->searchable()
                        ->required(),
                    Select::make('provider_id')
                        ->label(PracticeLang::t('practice.consent.doctor'))
                        ->options(fn (): array => PracticeOptions::providers())
                        ->searchable(),
                    Select::make('template_key')
                        ->label(PracticeLang::t('practice.consent.template'))
                        ->options(fn (): array => self::templateOptions())
                        ->default('general')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $key = in_array($state, TreatmentConsentService::TEMPLATES, true) ? $state : 'general';
                            $set('title', PracticeLang::t('practice.consent.'.$key.'_title'));
                            $set('body', PracticeLang::t('practice.consent.'.$key.'_body'));
                        })
                        ->columnSpanFull(),
                    TextInput::make('title')
                        ->label(PracticeLang::t('practice.consent.title'))
                        ->default(fn (): string => PracticeLang::t('practice.consent.general_title'))
                        ->required()
                        ->maxLength(200)
                        ->columnSpanFull(),
                    Textarea::make('body')
                        ->label(PracticeLang::t('practice.consent.body'))
                        ->helperText(PracticeLang::t('practice.consent.body_hint'))
                        ->default(fn (): string => PracticeLang::t('practice.consent.general_body'))
                        ->rows(10)
                        ->required()
                        ->maxLength(8000)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function templateOptions(): array
    {
        $options = [];

        foreach (TreatmentConsentService::TEMPLATES as $key) {
            $options[$key] = PracticeLang::t('practice.consent.tpl_'.$key);
        }

        return $options;
    }
}
