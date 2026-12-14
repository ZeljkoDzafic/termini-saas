<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Mail\ContactMessageMail;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ContactPageTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return array_combine(['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'], array_map(fn (string $l): array => [$l], ['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en']));
    }

    /** @return array<string, string> */
    private function valid(int $age = 10): array
    {
        return [
            'name' => 'Test Person', 'email' => 'person@example.com', 'message' => 'A question about the platform.',
            'consent' => '1', 'website' => '', 'stamp' => Crypt::encryptString((string) (now()->timestamp - $age)),
        ];
    }

    #[Test]
    #[DataProvider('locales')]
    public function page_renders_in_every_locale_with_and_without_an_address(string $locale): void
    {
        config(['site.contact_email' => null, 'legal.company.email' => null]);
        $off = $this->withSession(['ui_locale' => $locale])->get('/kontakt')->assertOk();
        $off->assertDontSee('name="message"', false);
        $this->assertStringNotContainsString('contact.', (string) $off->getContent());

        config(['site.contact_email' => 'hello@example.com']);
        $on = $this->withSession(['ui_locale' => $locale])->get('/kontakt')->assertOk();
        $on->assertSee('name="message"', false)->assertSee('name="website"', false);
        $this->assertStringNotContainsString('contact.', (string) $on->getContent());
    }

    #[Test]
    public function imprint_address_is_the_fallback_and_valid_submission_queues_mail(): void
    {
        Mail::fake();
        config(['site.contact_email' => null, 'legal.company.email' => 'imprint@example.com']);

        $this->post('/kontakt', $this->valid())->assertRedirect('/kontakt')->assertSessionHas('contact_sent', true);

        Mail::assertQueued(ContactMessageMail::class, fn ($m) => $m->hasTo('imprint@example.com') && $m->hasReplyTo('person@example.com'));
    }

    #[Test]
    public function validation_honeypot_and_timing_drop_spam(): void
    {
        Mail::fake();
        config(['site.contact_email' => 'hello@example.com']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post('/kontakt', ['name' => '', 'email' => 'nope', 'message' => 'x'] + $this->valid())->assertSessionHasErrors(['name', 'email', 'message']);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/kontakt', ['website' => 'http://spam.example'] + $this->valid())->assertSessionHasErrors('website');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->post('/kontakt', ['consent' => null] + $this->valid())->assertSessionHasErrors('consent');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4'])->post('/kontakt', $this->valid(0))->assertRedirect('/kontakt');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->post('/kontakt', ['stamp' => 'forged'] + $this->valid())->assertRedirect('/kontakt');

        Mail::assertNothingQueued();
    }

    #[Test]
    public function submissions_are_rate_limited(): void
    {
        Mail::fake();
        config(['site.contact_email' => 'hello@example.com']);

        $this->post('/kontakt', $this->valid())->assertRedirect();
        $this->post('/kontakt', $this->valid())->assertRedirect();
        $this->post('/kontakt', $this->valid())->assertStatus(429);
    }

    #[Test]
    public function post_is_not_found_without_any_address(): void
    {
        config(['site.contact_email' => null, 'legal.company.email' => null]);
        $this->post('/kontakt', $this->valid())->assertNotFound();
    }

    #[Test]
    public function error_pages_are_branded_standalone_and_not_indexed(): void
    {
        $r = $this->get('/ova-stranica-ne-postoji')->assertNotFound();
        $html = (string) $r->getContent();

        $this->assertStringContainsString('noindex', $html);
        $this->assertStringContainsString(config('app.name'), $html);
        $this->assertStringContainsString(__('errors.404.title'), html_entity_decode($html));
        $this->assertStringNotContainsString('rel="canonical"', $html);
        // Only third-party hosts are forbidden: asset() renders same-origin absolute URLs.
        $this->assertDoesNotMatchRegularExpression('#<(?:script|link)[^>]+(?:src|href)="https?://#', str_replace(url('/'), '', $html), 'no external requests from the error page');

        foreach ([403, 419, 429, 500, 503] as $code) {
            $this->assertStringContainsString(html_entity_decode(__("errors.$code.title")), html_entity_decode(view("errors.$code")->render()), (string) $code);
        }
    }
}
