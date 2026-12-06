<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Identity\OwnerAsDentistService;
use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Pages\MyDay;
use App\Filament\Practice\Pages\WaitingRoom;
use App\Models\EngagementSchedule;
use App\Models\Invoice;
use App\Models\LocationOpeningHour;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Vlasnik koji je i stomatolog: vidi sve kao vlasnik i svoj dan kao stomatolog.
 */
final class OwnerAsDentistTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_becomes_dentist_with_calendar_column_and_schedule(): void
    {
        $practice = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($practice);
        $openDays = LocationOpeningHour::query()->where('location_id', $practice['location']->id)->whereNotNull('opens_at')->whereRaw('effective_range @> current_date')->count();

        $before = OwnerAsDentistService::providerFor($practice['user'], $practice['organization']->id);
        $this->assertNotInstanceOf(Provider::class, $before);

        $page = Livewire::test(MyDay::class);
        $page->assertSee(__('practice.my_day.no_provider_title'));
        $page->callAction('becomeDentist', ['display_name' => 'dr Vlasnik', 'title' => 'Doktor stomatologije', 'location' => $practice['location']->id]);

        $provider = Provider::query()->where('user_id', $practice['user']->id)->sole();
        $this->assertInstanceOf(Provider::class, OwnerAsDentistService::providerFor($practice['user'], $practice['organization']->id));
        $this->assertSame('dr Vlasnik', $provider->display_name);

        $engagement = ProviderEngagement::query()->where('provider_id', $provider->id)->sole();
        $this->assertTrue($engagement->booking_enabled);
        $this->assertSame($openDays, EngagementSchedule::query()->where('engagement_id', $engagement->id)->count());
        $this->assertTrue(OrganizationMembership::query()->where('user_id', $practice['user']->id)->where('role', 'dentist')->exists());
        $this->assertTrue(OrganizationMembership::query()->where('user_id', $practice['user']->id)->where('role', 'owner_admin')->exists());

        // Kao vlasnik i dalje vidi sve (naplata, izvjestaji), a u kalendaru i "Samo moji".
        $this->assertTrue($practice['user']->can('viewAny', Invoice::class));
        $calendar = Livewire::test(Calendar::class);
        $calendar->assertSee(__('practice.my_day.only_mine'));
        $calendar->assertSee('dr Vlasnik');
        $room = Livewire::test(WaitingRoom::class);
        $room->assertSee(__('practice.my_day.only_mine'));
    }

    public function test_my_day_lists_only_my_patients_with_next_patient(): void
    {
        $practice = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($practice);
        // Provider iz fixture-a postaje "moj": vezujemo ga za prijavljenog vlasnika.
        $practice['provider']->forceFill(['user_id' => $practice['user']->id])->save();
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Moj Pacijent'), $this->tomorrowAt('10:00'));
        // "Danas" je sutra u 08:00, pa je termin u 10:00 danasnji i buduci.
        $this->travelTo($this->tomorrowAt('08:00'));

        $day = Livewire::test(MyDay::class);
        $day->assertSee('Moj Pacijent');
        $day->assertSee(__('practice.my_day.next'));
    }

    public function test_reception_does_not_see_become_dentist(): void
    {
        $practice = $this->makeBookablePractice(Role::Reception);
        $this->actAs($practice);

        Livewire::test(MyDay::class)->assertActionHidden('becomeDentist');
    }
}
