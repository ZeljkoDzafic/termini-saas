<?php

declare(strict_types=1);

namespace Tests\Feature\Marketplace;

use App\Domain\Marketplace\ReviewService;
use App\Enums\AppointmentStatus;
use App\Enums\ReviewStatus;
use App\Filament\Practice\Resources\Reviews\Pages\ListReviews;
use App\Filament\Practice\Resources\Reviews\ReviewResource;
use App\Models\Review;
use App\Policies\ReviewPolicy;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Recenzije klijenata: poslovni odgovor, prijava platformi, javni prikaz sa odgovorom i izolacija.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class ReviewFeedbackTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_business_replies_to_and_flags_a_published_review_but_cannot_moderate(): void
    {
        [$practice, $review] = $this->publishedReview();

        Livewire::test(ListReviews::class)
            ->assertCanSeeTableRecords([$review])
            ->callAction(TestAction::make('reply')->table($review), ['business_reply' => 'Hvala na povjerenju!'])
            ->callAction(TestAction::make('flag')->table($review), ['flag_reason' => 'Nije bio naš klijent']);

        $review->refresh();
        $this->assertSame('Hvala na povjerenju!', $review->business_reply);
        $this->assertNotNull($review->business_reply_at);
        $this->assertNotNull($review->flagged_at);
        $this->assertSame(ReviewStatus::Published, $review->status, 'biznis ne mijenja status recenzije');
        $this->assertFalse(app(ReviewPolicy::class)->update($practice['user'], $review));
        $this->assertTrue(app(ReviewPolicy::class)->reply($practice['user'], $review));
    }

    public function test_reply_is_visible_on_public_profile_only_for_published_reviews(): void
    {
        [$practice, $review] = $this->publishedReview();
        $review->forceFill(['business_reply' => 'Hvala!'])->save();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'rev-'.substr(md5((string) $review->id), 0, 8)])->save();

        $this->get('/biznisi/'.$practice['location']->public_slug)->assertOk()->assertSee('Hvala!');

        $review->forceFill(['status' => ReviewStatus::Removed])->save();
        $this->get('/biznisi/'.$practice['location']->public_slug)->assertOk()->assertDontSee('Hvala!');
    }

    public function test_roles_and_tenant_isolation(): void
    {
        [, $review] = $this->publishedReview();

        $reception = $this->makeBookablePractice(Role::Finance);
        $this->actAs($reception);
        $this->assertFalse(ReviewResource::canViewAny(), 'finansije ne vide recenzije');

        $other = $this->makeBookablePractice();
        $this->actAs($other);
        Livewire::test(ListReviews::class)->assertCanNotSeeTableRecords([$review]);
        $this->assertTrue(ReviewResource::canViewAny());
    }

    /**
     * @return array{0: Practice, 1: Review}
     */
    private function publishedReview(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Recenzent');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));
        $appointment->forceFill(['status' => AppointmentStatus::Completed])->save();
        $review = app(ReviewService::class)->submit($patient->id, $appointment->id, 5, 'Odlična usluga');
        $review->forceFill(['status' => ReviewStatus::Published, 'published_at' => now()])->save();
        app(TenantContext::class)->set($practice['organization']->id);
        DB::statement('SELECT 1');

        return [$practice, $review];
    }
}
