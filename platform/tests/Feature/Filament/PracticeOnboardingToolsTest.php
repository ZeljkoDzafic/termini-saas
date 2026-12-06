<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ListOrganizationPatientRecords;
use App\Filament\Practice\Resources\PriceItems\Pages\ListPriceItems;
use App\Models\OrganizationPatientRecord;
use App\Models\PriceItem;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-11 — standardni cjenovnik i uvoz pacijenata iz CSV-a.
 */
final class PracticeOnboardingToolsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_starter_price_list_is_loaded_once(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        Livewire::test(ListPriceItems::class)->callAction('loadStarter');
        $count = PriceItem::query()->count();
        $this->assertSame(count(ListPriceItems::STARTER_ITEMS), $count);

        Livewire::test(ListPriceItems::class)->callAction('loadStarter');
        $this->assertSame($count, PriceItem::query()->count(), 'Drugo ucitavanje ne smije duplirati stavke.');
    }

    public function test_csv_import_dry_run_writes_nothing_and_real_run_imports_and_file_is_deleted(): void
    {
        Storage::fake('local');
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $csv = "legal_name,date_of_birth,national_id,contact,local_record_number\nUvoz Jedan,1990-05-01,,+38761000001,K-1\nUvoz Dva,1985-02-10,,+38761000002,K-2\n";

        Livewire::test(ListOrganizationPatientRecords::class)
            ->callAction('importPatients', ['file' => UploadedFile::fake()->createWithContent('pacijenti.csv', $csv), 'dry_run' => true]);
        $this->assertSame(0, OrganizationPatientRecord::query()->count());

        Livewire::test(ListOrganizationPatientRecords::class)
            ->callAction('importPatients', ['file' => UploadedFile::fake()->createWithContent('pacijenti.csv', $csv), 'dry_run' => false]);
        $this->assertSame(2, OrganizationPatientRecord::query()->count());

        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'Fajl sa podacima pacijenata mora biti obrisan.');
    }
}
