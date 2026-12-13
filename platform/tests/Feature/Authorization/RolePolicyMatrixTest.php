<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Audit matrice uloga (spec 001 T602): za svaki model sa politikom i svaku ulogu biznisa bilježi se odgovor politike za
 * `viewAny` i `create` (odluka koja ne zavisi od konkretnog reda). Matrica je snimljena u `role-matrix.json`; svaka
 * promjena pristupa obara test i traži svjestan pregled (`UPDATE_ROLE_MATRIX=1` je ponovo upisuje). Uz snimak vaze
 * invarijante: korisnik bez uloge ne smije nista, a uloge bez upisa (nadzor, vanjski specijalista, staratelj) ne smiju kreirati.
 *
 * Ovo je evidencija za ljudski pregled, ne dokaz da je matrica ispravna.
 */
final class RolePolicyMatrixTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private const string FILE = __DIR__.'/role-matrix.json';

    /**
     * @return array<string, array<string, array{viewAny: bool, create: bool}>>
     */
    private function matrix(): array
    {
        $practice = $this->makeBookablePractice();
        $organization = $practice['organization'];
        $users = ['no_membership' => User::create(['email' => 'bez-uloge-'.uniqid().'@example.test', 'password_hash' => bcrypt('x'), 'locale' => 'bs'])->refresh()];

        foreach (Role::cases() as $role) {
            $users[$role->value] = $this->makeMember($organization, $role)->refresh();
        }

        $models = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (is_subclass_of($class, Model::class) && Gate::getPolicyFor($class) !== null) {
                $models[] = $class;
            }
        }

        sort($models);
        $matrix = [];

        foreach ($users as $roleName => $user) {
            $this->actingAs($user);
            app(TenantContext::class)->set($organization->id);

            foreach ($models as $class) {
                $policy = Gate::getPolicyFor($class);
                $matrix[$roleName][class_basename($class)] = [
                    'viewAny' => is_object($policy) && method_exists($policy, 'viewAny') ? Gate::forUser($user)->allows('viewAny', $class) : false,
                    'create' => is_object($policy) && method_exists($policy, 'create') ? Gate::forUser($user)->allows('create', $class) : false,
                ];
            }
        }

        return $matrix;
    }

    public function test_role_matrix_matches_the_reviewed_snapshot(): void
    {
        $matrix = $this->matrix();

        if (getenv('UPDATE_ROLE_MATRIX') === '1') {
            file_put_contents(self::FILE, json_encode($matrix, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        }

        $expected = json_decode((string) file_get_contents(self::FILE), true);
        $this->assertSame($expected, $matrix, 'Matrica uloga se promijenila: pregledati razlike i svjesno ponovo upisati (UPDATE_ROLE_MATRIX=1).');
    }

    public function test_roles_without_write_access_can_never_create(): void
    {
        $matrix = $this->matrix();

        foreach (['no_membership', Role::AuditorDpo->value, Role::ExternalSpecialist->value] as $role) {
            foreach ($matrix[$role] as $model => $verdict) {
                $this->assertFalse($verdict['create'], "{$role} ne smije kreirati {$model}");
            }
        }

        foreach ($matrix['no_membership'] as $model => $verdict) {
            $this->assertFalse($verdict['viewAny'], "korisnik bez uloge ne smije vidjeti listu {$model}");
        }
    }

    public function test_finance_and_reception_cannot_read_clinical_content_lists(): void
    {
        $matrix = $this->matrix();

        foreach ([Role::Finance->value, Role::Reception->value] as $role) {
            $this->assertFalse($matrix[$role]['Document']['viewAny'] ?? false, "{$role} ne smije vidjeti dokumente (klinicki sadrzaj)");
        }
    }

    /**
     * Nalaz audita: AppointmentPolicy za `patient_guardian` (uloga portala) vraca true za viewAny/create, jer mu RolePermissionMap
     * daje AppointmentManage. Politika se nije mijenjala (portal je koristi); panel biznisa se zato zatvara na nivou pristupa.
     */
    public function test_patient_guardian_membership_does_not_open_the_business_panel(): void
    {
        $practice = $this->makeBookablePractice();
        $guardian = $this->makeMember($practice['organization'], Role::PatientGuardian)->refresh();
        $staff = $this->makeMember($practice['organization'], Role::Reception)->refresh();
        $panel = Filament::getPanel('practice');
        $this->assertInstanceOf(Panel::class, $panel);

        $this->assertFalse($guardian->canAccessPanel($panel));
        $this->assertTrue($staff->canAccessPanel($panel));
    }
}
