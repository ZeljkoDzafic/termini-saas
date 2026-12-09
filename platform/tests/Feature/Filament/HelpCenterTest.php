<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Help\HelpAssistant;
use App\Domain\Help\HelpCenter;
use App\Filament\Practice\Pages\Help;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-22 — uputstva i AI pomoc iskljucivo iz uputstava.
 */
final class HelpCenterTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_search_finds_relevant_article_without_diacritics(): void
    {
        $results = app(HelpCenter::class)->search('kako premjestiti termin');

        $this->assertNotEmpty($results);
        $this->assertSame('kalendar', $results[0]['slug']);
        $this->assertNotEmpty(app(HelpCenter::class)->search('cjenovnik racun uplata'));
    }

    public function test_without_api_key_page_is_search_only(): void
    {
        config(['services.anthropic.key' => '']);
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->actAs($this->makeBookablePractice());

        $this->assertFalse(HelpAssistant::enabled());
        $page = Livewire::test(Help::class);
        $page->set('q', 'cjenovnik');
        $page->assertSee('Naplata i računi');
        $page->call('ask');
        $page->assertSet('answer', null);
    }

    public function test_ai_gets_only_question_and_articles_and_returns_answer(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Prevucite termin na novo vrijeme.']]])]);
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->actAs($this->makeBookablePractice());

        $page = Livewire::test(Help::class);
        $page->set('q', 'kako premjestiti termin');
        $page->call('ask');
        $page->assertSet('answer', 'Prevucite termin na novo vrijeme.');

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->hasHeader('x-api-key', 'test-key')
                && is_string($body['system'] ?? null)
                && str_contains($body['system'], 'ONLY from the help articles')
                && ! array_key_exists('tools', $body);
        });
    }
}
