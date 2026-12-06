<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Documents\SignedDownloadUrlIssuer;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T704 (docs.md "Produkcija") / AGENTS.md pravilo 7: aplikacioni log ne smije sadrzati anamnezu,
 * opis simptoma, token ni signed URL. Isti obrazac provjere kao
 * Tests\Feature\Directory\CoordinatePrivacyTest::test_client_coordinates_are_not_written_to_application_log_file
 * (uporedjuje samo NOVO-upisani dio laravel.log fajla, ne cijelu istoriju), ovdje primijenjen na
 * dva zabranjena sadrzaja umjesto koordinata: sadrzaj klinicke biljeske (anamneza/simptomi) i
 * potpisan (signed) download URL dokumenta.
 *
 * Ne provjerava SVE moguce zabranjene sadrzaje iz AGENTS.md pravila 7 (npr. hitni triage tekst,
 * pozivni token) — to su odvojeni domeni sa sopstvenim testovima kad postoje; ovaj test dokazuje
 * princip na dva reprezentativna, vec postojeca puta kroz kod.
 */
final class LogRedactionTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_clinical_note_content_is_never_written_to_application_log(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $patientIdentity = PatientIdentity::create([]);

        // Namjerno neobicna, lako prepoznatljiva vrijednost — svako eventualno curenje u log se
        // lako uoci pretragom podstringa (isti princip kao CoordinatePrivacyTest).
        $secretAnamnesis = 'ANAMNEZA-TAJNA-'.Str::random(12).'-jak bol u gornjem lijevom molaru';

        $this->assertLogFileUnchangedContains(function () use ($organization, $patientIdentity, $provider, $secretAnamnesis): void {
            (new ClinicalNoteService)->draft(
                organizationId: $organization->id,
                patientIdentityId: $patientIdentity->id,
                authorProviderId: $provider->id,
                noteType: 'progress',
                content: $secretAnamnesis,
            );
        }, $secretAnamnesis);
    }

    public function test_signed_download_url_is_never_written_to_application_log(): void
    {
        Storage::fake('s3');

        $organization = Organization::create([
            'legal_name' => 'Ordinacija Log Test '.Str::random(6).' d.o.o.',
            'public_name' => 'Ordinacija Log Test',
            'country_code' => 'BA',
        ]);
        $patientIdentity = PatientIdentity::create([]);
        app(TenantContext::class)->set($organization->id);

        $document = Document::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patientIdentity->id,
            'object_key' => 'organizations/'.$organization->id.'/documents/'.Str::uuid().'.pdf',
            'filename' => 'nalaz.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => str_repeat('a', 64),
            'malware_status' => 'clean',
        ]);

        $issuer = new SignedDownloadUrlIssuer('s3');

        // Bez by-reference closure-a (PHPStan ne prati mutaciju kroz &$var kroz dva odvojena
        // closure-a, pa bi test i dalje bio ispravan ali stalno prijavljivao lazno pozitivnu
        // gresku) — url je poznat tek NAKON $issuer->issue(), pa se velicina loga mjeri prije/poslije
        // direktno ovdje, ne kroz generican helper koji ocekuje unaprijed poznat "needle".
        $logPath = storage_path('logs/laravel.log');
        $sizeBefore = is_file($logPath) ? filesize($logPath) : 0;

        $result = $issuer->issue($document);
        $capturedUrl = $result['url'];

        $this->assertNotSame('', $capturedUrl);

        $newContent = $this->newlyWrittenLogContent($logPath, $sizeBefore !== false ? $sizeBefore : 0);

        $this->assertStringNotContainsString(
            $capturedUrl,
            $newContent,
            'Signed URL se pojavio u novo-upisanom dijelu aplikacionog loga.',
        );
    }

    /**
     * @param  callable(): void  $action
     */
    private function assertLogFileUnchangedContains(callable $action, string $forbiddenNeedle): void
    {
        $logPath = storage_path('logs/laravel.log');
        $sizeBefore = is_file($logPath) ? filesize($logPath) : 0;

        $action();

        $newContent = $this->newlyWrittenLogContent($logPath, $sizeBefore !== false ? $sizeBefore : 0);

        $this->assertStringNotContainsString(
            $forbiddenNeedle,
            $newContent,
            'Zabranjen sadrzaj se pojavio u novo-upisanom dijelu aplikacionog loga.',
        );
    }

    private function newlyWrittenLogContent(string $logPath, int $sizeBefore): string
    {
        if (! is_file($logPath)) {
            $this->addToAssertionCount(1);

            return '';
        }

        $handle = fopen($logPath, 'rb');
        $this->assertNotFalse($handle);
        fseek($handle, $sizeBefore);
        $newContent = stream_get_contents($handle);
        fclose($handle);

        return $newContent === false ? '' : $newContent;
    }
}
