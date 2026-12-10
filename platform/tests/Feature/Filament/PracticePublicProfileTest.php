<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Directory\Media\PracticeMediaService;
use App\Filament\Practice\Pages\PublicProfile;
use App\Models\PracticeMedia;
use App\Models\PracticeTeamMember;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Javni profil: opis, logo, galerija, portreti stomatologa i ostali tim (sestre, asistenti...).
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PracticePublicProfileTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_images_are_reencoded_resized_and_only_public_for_listed_locations(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $service = app(PracticeMediaService::class);

        $big = UploadedFile::fake()->image('ordinacija.jpg', 3200, 2000);
        $photo = $service->store($practice['location'], 'gallery', (string) $big->getRealPath());

        $this->assertSame(1600, $photo->width);
        $this->assertSame(1000, $photo->height);
        $this->assertStringStartsWith('organizations/'.$practice['organization']->id.'/public/', $photo->object_key);
        $bytes = (string) Storage::disk('s3')->get($photo->object_key);
        $this->assertStringNotContainsString('Exif', $bytes);

        $practice['location']->forceFill(['public_listed' => false])->save();
        app(TenantContext::class)->forget();
        $this->get(route('public.media', ['media' => $photo->id]))->assertNotFound();

        $this->actAs($practice);
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'profil-'.Str::random(6)])->save();
        app(TenantContext::class)->forget();
        $this->get(route('public.media', ['media' => $photo->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->expectException(InvalidArgumentException::class);
        $this->actAs($practice);
        $fake = UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;');
        $service->store($practice['location'], 'logo', (string) $fake->getRealPath());
    }

    public function test_decompression_bomb_is_rejected_before_decoding(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        // Ispravan PNG od 1x1 piksela kome IHDR tvrdi 30000x30000: malo bajtova, a GD bi za
        // dekodiranje trazio gigabajte. getimagesize cita samo zaglavlje, pa se odbija ranije.
        ob_start();
        imagepng(imagecreatetruecolor(1, 1));
        $png = (string) ob_get_clean();
        $ihdr = 'IHDR'.pack('NN', 30000, 30000).substr($png, 24, 5);
        $png = substr($png, 0, 12).$ihdr.pack('N', crc32($ihdr)).substr($png, 33);
        $path = tempnam(sys_get_temp_dir(), 'bomb');
        file_put_contents($path, $png);

        $this->assertSame([30000, 30000], array_slice((array) getimagesize($path), 0, 2));
        $this->expectExceptionMessage('previse piksela');
        app(PracticeMediaService::class)->store($practice['location'], 'gallery', $path);
    }

    public function test_logo_replaces_previous_one(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $service = app(PracticeMediaService::class);

        // Fajl mora ostati u varijabli: privremeni fajl se brise kad objekat nestane.
        $a = UploadedFile::fake()->image('a.png', 600, 600);
        $b = UploadedFile::fake()->image('b.png', 2000, 1000);
        $first = $service->store($practice['location'], 'logo', (string) $a->getRealPath());
        $second = $service->store($practice['location'], 'logo', (string) $b->getRealPath());

        $this->assertNull(PracticeMedia::query()->find($first->id));
        Storage::disk('s3')->assertMissing($first->object_key);
        $this->assertSame(512, $second->width);
        $this->assertSame(256, $second->height);
    }

    public function test_owner_manages_description_and_team_and_profile_shows_them(): void
    {
        $practice = $this->makeBookablePractice();
        $slug = 'tim-'.Str::random(6);
        $this->actAs($practice);
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => $slug])->save();

        Livewire::test(PublicProfile::class)
            ->callAction('description', ['description' => 'Porodična ordinacija u centru grada.'])
            ->assertNotified();

        Livewire::test(PublicProfile::class)
            ->callAction('member', ['display_name' => 'Amra Sestra', 'role' => 'dental_nurse', 'title' => null, 'short_bio' => 'Sa nama od 2015.', 'public' => true])
            ->assertNotified();
        PracticeTeamMember::create(['organization_id' => $practice['organization']->id, 'location_id' => $practice['location']->id, 'display_name' => 'Skriveni Tehnicar', 'role' => 'dental_technician', 'public' => false]);

        $file = UploadedFile::fake()->image('dr.jpg', 900, 900);
        $portrait = app(PracticeMediaService::class)->store($practice['location'], 'portrait', (string) $file->getRealPath(), providerId: $practice['provider']->id);

        app(TenantContext::class)->forget();
        $this->withSession(['ui_locale' => 'bs'])->get('/biznisi/'.$slug)
            ->assertOk()
            ->assertSee('Porodična ordinacija u centru grada.')
            ->assertSee('Amra Sestra')
            ->assertSee(__('ui.team_role_dental_nurse', [], 'bs'))
            ->assertSee(route('public.media', ['media' => $portrait->id]), false)
            ->assertDontSee('Skriveni Tehnicar');
    }

    public function test_only_owner_can_open_public_profile_page(): void
    {
        $this->actAs($this->makeBookablePractice());
        $this->assertTrue(PublicProfile::canAccess());

        $this->actAs($this->makeBookablePractice(Role::Dentist));
        $this->assertFalse(PublicProfile::canAccess());
    }
}
