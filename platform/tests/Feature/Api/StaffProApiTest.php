<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Identity\PatientApiTokenService;
use App\Http\Middleware\ResolveApiTenant;
use App\Models\Document;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Aplikacija osoblja "NađiTermin Biznis" (ADR-0018): prijava samo za osoblje, dnevni raspored,
 * fotografija uz karton i RLS varijabla u API zahtjevu.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class StaffProApiTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_staff_gets_staff_token_and_non_staff_gets_same_rejection(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['user']->forceFill(['password_hash' => Hash::make('tajna-lozinka'), 'mfa_required' => false])->save();

        $response = $this->postJson(route('staff.token.store'), ['email' => $practice['user']->email, 'password' => 'tajna-lozinka', 'device_name' => 'Test'])
            ->assertOk()
            ->assertJsonPath('status', 'authenticated');

        $token = $response->json('token');
        $this->assertIsString($token);
        $this->withToken($token)->getJson(route('staff.engagements'))->assertOk();
        // Staff token nije pacijentski token.
        $stored = PersonalAccessToken::findToken($token);
        $this->assertInstanceOf(PersonalAccessToken::class, $stored);
        $this->assertTrue($stored->can(PatientApiTokenService::ABILITY_STAFF));
        $this->assertFalse($stored->can(PatientApiTokenService::ABILITY_PATIENT));

        $patientUser = User::create(['email' => 'pac-'.Str::random(6).'@test.test', 'password_hash' => Hash::make('tajna-lozinka'), 'locale' => 'bs']);
        $this->postJson(route('staff.token.store'), ['email' => $patientUser->email, 'password' => 'tajna-lozinka'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Pogresan email ili lozinka.');
    }

    public function test_api_tenant_middleware_sets_rls_variable_inside_transaction(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        $request = Request::create('/x', 'GET', ['organization_id' => $practice['organization']->id]);
        $request->setUserResolver(fn () => $practice['user']);

        $response = app(ResolveApiTenant::class)->handle($request, function (): Response {
            $row = DB::selectOne("SELECT current_setting('termini.organization_id', true) AS v");

            return response(is_object($row) && is_string($row->v ?? null) ? $row->v : '');
        });

        $this->assertSame($practice['organization']->id, $response->getContent());
        $this->assertNull(app(TenantContext::class)->id(), 'Kontekst se cisti nakon zahtjeva.');
    }

    public function test_schedule_shows_own_day_only_and_filters_mine(): void
    {
        $a = $this->makeBookablePractice();
        $start = $this->tomorrowAt();
        $this->bookFor($a, $this->makePatient($a['organization'], 'Pro Pacijent'), $start);
        $b = $this->makeBookablePractice();
        $this->bookFor($b, $this->makePatient($b['organization'], 'Tudji Pro'), $start);
        app(TenantContext::class)->forget();
        $token = $this->staffToken($a['user']);

        $data = $this->withToken($token)
            ->getJson(route('staff.appointments', ['organization_id' => $a['organization']->id, 'location_id' => $a['location']->id, 'date' => $start->toDateString()]))
            ->assertOk()
            ->json('data');

        $this->assertIsArray($data);
        $this->assertSame(['Pro Pacijent'], array_column($data, 'patient_name'));
        $this->assertSame(['confirmed'], array_column($data, 'status'));

        // Tudja lokacija kroz svoju organizaciju: 404.
        $this->withToken($token)
            ->getJson(route('staff.appointments', ['organization_id' => $a['organization']->id, 'location_id' => $b['location']->id]))
            ->assertNotFound();

        // "Samo moji": vlasnik bez profila stomatologa nema svojih termina.
        $mine = $this->withToken($token)
            ->getJson(route('staff.appointments', ['organization_id' => $a['organization']->id, 'location_id' => $a['location']->id, 'date' => $start->toDateString(), 'mine' => 1]))
            ->json('data');
        $this->assertSame([], $mine);

        $this->withToken($token)->getJson(route('staff.locations', ['organization_id' => $a['organization']->id]))
            ->assertOk()->assertJsonPath('data.0.id', $a['location']->id);
    }

    public function test_photo_upload_stores_document_and_rejects_non_images_and_foreign_records(): void
    {
        Storage::fake('s3');
        $a = $this->makeBookablePractice(Role::Dentist);
        $b = $this->makeBookablePractice();
        $record = $this->record($a, 'Foto Pacijent');
        $foreign = $this->record($b, 'Tudja Foto');
        app(TenantContext::class)->forget();
        $token = $this->staffToken($a['user']);

        $this->withToken($token)
            ->post(route('staff.patients.photos', ['record' => $record->id, 'organization_id' => $a['organization']->id]), [
                'photo' => UploadedFile::fake()->image('zub.jpg', 40, 30),
                'note' => 'Prije tretmana',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $document = Document::query()->withoutGlobalScopes()->where('patient_identity_id', $record->patient_identity_id)->sole();
        $this->assertSame('image/jpeg', $document->mime_type);
        $this->assertSame('Prije tretmana', $document->metadata['note'] ?? null);
        $this->assertTrue($document->metadata['sanitized'] ?? false, 'server je sliku ponovo kodirao');
        Storage::disk('s3')->assertExists($document->object_key);
        $this->assertStringStartsWith('organizations/'.$a['organization']->id.'/', $document->object_key);

        $this->withToken($token)
            ->post(route('staff.patients.photos', ['record' => $record->id, 'organization_id' => $a['organization']->id]), [
                'photo' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->withToken($token)
            ->post(route('staff.patients.photos', ['record' => $foreign->id, 'organization_id' => $a['organization']->id]), [
                'photo' => UploadedFile::fake()->image('zub.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertNotFound();

        // Panel prikazuje fotografiju samo osoblju te ordinacije.
        app(TenantContext::class)->forget();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->withoutToken()->actingAs($a['user'], 'web')
            ->withSession(['active_organization_id' => $a['organization']->id])
            ->get(route('filament.practice.document', ['document' => $document->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Nesanitizovan dokument koji skener jos nije provjerio se ne isporucuje.
        $document->forceFill(['metadata' => ['source' => 'web']])->save();
        $this->withoutToken()->actingAs($a['user'], 'web')
            ->withSession(['active_organization_id' => $a['organization']->id])
            ->get(route('filament.practice.document', ['document' => $document->id]))
            ->assertNotFound();

        // Druga ordinacija ne vidi dokument ni kroz tenant scope.
        $this->assertNull(app(TenantContext::class)->runFor($b['organization']->id, fn (): ?Document => Document::query()->find($document->id)));
    }

    private function staffToken(User $user): string
    {
        return app(PatientApiTokenService::class)->issue($user, 'Test', PatientApiTokenService::ABILITY_STAFF)->plainTextToken;
    }

    /**
     * @param  Practice  $practice
     */
    private function record(array $practice, string $name): OrganizationPatientRecord
    {
        $patient = $this->makePatient($practice['organization'], $name);

        return app(TenantContext::class)->runFor($practice['organization']->id, fn (): OrganizationPatientRecord => OrganizationPatientRecord::create([
            'organization_id' => $practice['organization']->id,
            'patient_identity_id' => $patient->id,
            'local_record_number' => 'P-'.Str::random(5),
            'status' => 'active',
        ]));
    }
}
