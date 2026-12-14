<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\PatientIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stranica /privatnost-i-sigurnost, sekcija na pocetnoj i preuzimanje vlastitih podataka iz portala.
 */
final class TrustPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_trust_page_renders_in_every_locale_with_legal_links(): void
    {
        foreach (['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'] as $locale) {
            $html = (string) $this->withSession(['ui_locale' => $locale])->get('/privatnost-i-sigurnost')
                ->assertOk()
                ->assertSee(__('trust.title', [], $locale))
                ->assertSee(__('trust.tech_8', [], $locale))
                ->getContent();

            $this->assertDoesNotMatchRegularExpression('/trust\.[a-z_0-9]+/', $html, $locale);
            foreach (['/uslovi-koristenja', '/politika-privatnosti', '/politika-kolacica', '/pravne-informacije'] as $path) {
                $this->assertStringContainsString($path.'"', $html, $locale.' '.$path);
            }
        }
    }

    public function test_landing_and_footer_link_to_trust_page(): void
    {
        $this->withSession(['ui_locale' => 'bs'])->get('/')
            ->assertOk()
            ->assertSee(__('trust.landing_title', [], 'bs'))
            ->assertSee('/privatnost-i-sigurnost', false);
    }

    public function test_patient_downloads_only_own_data(): void
    {
        $user = User::create(['email' => 'pac-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('x'), 'locale' => 'bs']);
        PatientIdentity::create(['user_id' => $user->id, 'legal_name_enc' => EncryptedBinary::encrypt('Amina Izvoz')]);

        $this->get('/pacijent/moji-podaci')->assertRedirect();

        $response = $this->actingAs($user)->get('/pacijent/moji-podaci')->assertOk();
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertArrayHasKey('identity', (array) json_decode((string) $response->getContent(), true));

        $staff = User::create(['email' => 'osoblje-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('x'), 'locale' => 'bs']);
        $this->actingAs($staff)->get('/pacijent/moji-podaci')->assertNotFound();
    }
}
