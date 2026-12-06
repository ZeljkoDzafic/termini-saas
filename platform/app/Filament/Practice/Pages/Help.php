<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Help\HelpAssistant;
use App\Domain\Help\HelpCenter;
use App\Filament\Practice\Support\PracticeLang;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Url;

/**
 * Pomoc (spec 002 PX-22): uputstva sa pretragom i AI odgovor iskljucivo iz uputstava.
 */
class Help extends Page
{
    protected string $view = 'filament.practice.pages.help';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 99;

    protected static ?string $slug = 'pomoc';

    #[Url(except: '')]
    public string $q = '';

    public ?string $open = null;

    public ?string $answer = null;

    /** @var list<string> */
    public array $sources = [];

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.help.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.help.nav');
    }

    public function ask(): void
    {
        $this->answer = null;
        $this->sources = [];
        $question = trim($this->q);

        if (mb_strlen($question) < 5 || ! HelpAssistant::enabled()) {
            return;
        }

        $key = 'help-ai|'.(string) auth()->id();

        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->answer = PracticeLang::t('practice.help.too_many');

            return;
        }

        RateLimiter::hit($key, 3600);
        $result = app(HelpAssistant::class)->answer($question);

        if ($result === null) {
            $this->answer = PracticeLang::t('practice.help.unavailable');

            return;
        }

        $this->answer = $result['answer'];
        $this->sources = $result['sources'];
    }

    public function toggle(string $slug): void
    {
        $this->open = $this->open === $slug ? null : $slug;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $help = app(HelpCenter::class);

        return [
            'articles' => trim($this->q) !== '' ? $help->search($this->q, 8) : $help->articles(),
            'aiEnabled' => HelpAssistant::enabled(),
        ];
    }
}
