<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\PriceItem;
use App\Models\ProviderAbsence;
use App\Models\PublicProfile;
use App\Models\Resource;
use App\Models\ResourceBlock;
use App\Models\Service;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Tabele iz migracije 000305 pod PRODUKCIJSKOM DB ulogom: bez konteksta nema redova (fail-closed), kontekst biznisa A ne vidi i ne upisuje biznis B,
 * platformski admin vidi sve, a javne SELECT politike otkrivaju samo ono sto je javno (objavljena lokacija, javna usluga, objavljen profil, objavljeno zatvaranje,
 * dijeljeno odsustvo).
 */
final class PublicAndPlatformTablesRlsTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    public static function tables(): array
    {
        return [
            'locations' => [Location::class, 'locations'],
            'location_opening_hours' => [LocationOpeningHour::class, 'location_opening_hours'],
            'location_languages' => [LocationLanguage::class, 'location_languages'],
            'location_closures' => [LocationClosure::class, 'location_closures'],
            'services' => [Service::class, 'services'],
            'price_items' => [PriceItem::class, 'price_items'],
            'public_profiles' => [PublicProfile::class, 'public_profiles'],
            'resources' => [Resource::class, 'resources'],
            'resource_blocks' => [ResourceBlock::class, 'resource_blocks'],
            'provider_absences' => [ProviderAbsence::class, 'provider_absences'],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tables')]
    public function test_tenant_context_platform_admin_and_fail_closed_under_restricted_role(string $model, string $table): void
    {
        $this->prepareRestrictedRole();
        $factory = new TenantOwnedRowFactory;
        $a = $this->organization();
        $b = $this->organization();
        $rowA = $factory->create($model, $a->id)->getKey();
        $rowB = $factory->create($model, $b->id)->getKey();
        assert(is_string($rowA) && is_string($rowB));
        // Javne politike ovdje ne smiju igrati ulogu: red je neobjavljen/nedijeljen (zadano), pa vidljivost daje samo tenant ili platforma.
        DB::table($table)->whereIn('id', [$rowA, $rowB])->update($this->privateColumns($table));

        $this->asRestricted();
        $this->assertSame([], $this->ids($table, [$rowA, $rowB]), 'bez konteksta nema redova');

        /** @var list<string> $seenByA */
        $seenByA = RunsInTenant::run($a->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowA], $seenByA, 'biznis A vidi samo svoj red');

        /** @var list<string> $seenByB */
        $seenByB = RunsInTenant::run($b->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowB], $seenByB);

        /** @var list<string> $seenByPlatform */
        $seenByPlatform = CrossTenantAccess::asPlatformAdmin(fn (): array => $this->ids($table, [$rowA, $rowB]));
        sort($seenByPlatform);
        $expected = [$rowA, $rowB];
        sort($expected);
        $this->assertSame($expected, $seenByPlatform, 'platformski admin vidi oba');

        $this->asRestricted();
        $touched = RunsInTenant::run($a->id, fn (): int => DB::table($table)->where('id', $rowB)->delete());
        $this->assertSame(0, $touched, 'biznis A ne moze brisati red biznisa B');
    }

    public function test_tenant_cannot_insert_a_row_for_another_business(): void
    {
        $this->prepareRestrictedRole();
        $a = $this->organization();
        $b = $this->organization();

        $this->asRestricted();
        $this->expectException(QueryException::class);
        RunsInTenant::run($a->id, fn (): bool => DB::table('locations')->insert(['organization_id' => $b->id, 'name' => 'Tudja', 'timezone' => 'Europe/Sarajevo']));
    }

    public function test_public_policies_expose_only_public_rows(): void
    {
        $this->prepareRestrictedRole();
        $factory = new TenantOwnedRowFactory;
        $org = $this->organization();
        $location = $factory->create(Location::class, $org->id);
        $service = $factory->create(Service::class, $org->id);
        $closure = $factory->create(LocationClosure::class, $org->id);
        $profile = $factory->create(PublicProfile::class, $org->id);
        $absence = $factory->create(ProviderAbsence::class, $org->id);
        DB::table('locations')->where('id', $location->getKey())->update(['public_listed' => false]);
        DB::table('services')->where('id', $service->getKey())->update(['public' => false]);
        DB::table('location_closures')->where('id', $closure->getKey())->update(['published' => false]);
        DB::table('public_profiles')->where('id', $profile->getKey())->update(['published' => false]);
        DB::table('provider_absences')->where('id', $absence->getKey())->update(['cross_practice_shared' => false]);

        $private = fn (): array => [
            DB::table('locations')->where('id', $location->getKey())->count(),
            DB::table('services')->where('id', $service->getKey())->count(),
            DB::table('location_closures')->where('id', $closure->getKey())->count(),
            DB::table('public_profiles')->where('id', $profile->getKey())->count(),
            DB::table('provider_absences')->where('id', $absence->getKey())->count(),
        ];

        $this->asRestricted();
        $this->assertSame([0, 0, 0, 0, 0], $private(), 'privatni redovi se ne vide bez konteksta');

        $this->asOwner();
        DB::table('locations')->where('id', $location->getKey())->update(['public_listed' => true]);
        DB::table('services')->where('id', $service->getKey())->update(['public' => true]);
        DB::table('location_closures')->where('id', $closure->getKey())->update(['published' => true]);
        DB::table('public_profiles')->where('id', $profile->getKey())->update(['published' => true]);
        DB::table('provider_absences')->where('id', $absence->getKey())->update(['cross_practice_shared' => true]);

        $this->asRestricted();
        $this->assertSame([1, 1, 1, 1, 1], $private(), 'javni redovi se vide bez konteksta');

        $this->asRestricted();
        $this->assertSame(0, DB::table('locations')->where('id', $location->getKey())->update(['name' => 'Hakovano']), 'javno citanje ne daje pravo pisanja');
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function ids(string $table, array $ids): array
    {
        $found = [];

        foreach (DB::table($table)->whereIn('id', $ids)->pluck('id') as $id) {
            if (is_string($id)) {
                $found[] = $id;
            }
        }

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    private function privateColumns(string $table): array
    {
        return match ($table) {
            'locations' => ['public_listed' => false],
            'services' => ['public' => false],
            'location_closures' => ['published' => false],
            'public_profiles' => ['published' => false],
            'provider_absences' => ['cross_practice_shared' => false],
            default => ['organization_id' => DB::raw('organization_id')],
        };
    }

    private function organization(): Organization
    {
        return Organization::create(['legal_name' => 'RLS Public '.uniqid(), 'public_name' => 'RLS Public', 'country_code' => 'BA']);
    }
}
