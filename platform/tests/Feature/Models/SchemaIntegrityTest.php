<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\OrganizationMembership;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Hvata typo u $fillable/$table koji bi inace pukao mjesecima kasnije: svaki model iz
 * app/Models mora imati postojecu tabelu, a svaka $fillable kolona mora stvarno postojati
 * u information_schema.columns baze koju vraca "Baza je migrirana i radi" (AGENTS.md).
 */
final class SchemaIntegrityTest extends TestCase
{
    /**
     * OrganizationMembership ima organization_id, ali NAMJERNO ne koristi BelongsToTenant —
     * koristi se da se utvrdi koji je tenant kontekst aktivan (vidi komentar u modelu),
     * pa ne moze zavisiti od vec postavljenog konteksta.
     *
     * @var list<class-string<Model>>
     */
    private const array TENANT_SCOPE_EXCEPTIONS = [
        OrganizationMembership::class,
    ];

    /**
     * PHPUnit sakuplja data providere PRIJE nego Laravel TestCase::setUp() boot-uje aplikaciju,
     * pa app_path()/File facade ovdje nisu dostupni — putanja se racuna direktno iz __DIR__.
     *
     * @return list<array{0: class-string<Model>}>
     */
    public static function modelClassProvider(): array
    {
        $modelsPath = dirname(__DIR__, 3).'/app/Models';
        $classes = [];

        foreach (glob($modelsPath.'/*.php') ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (is_subclass_of($class, Model::class)) {
                $classes[] = [$class];
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelClassProvider')]
    public function test_model_table_exists_in_database(string $class): void
    {
        $model = new $class;

        $exists = DB::table('information_schema.tables')
            ->where('table_schema', 'public')
            ->where('table_name', $model->getTable())
            ->exists();

        $this->assertTrue($exists, sprintf('Tabela "%s" za model %s ne postoji u bazi.', $model->getTable(), $class));
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelClassProvider')]
    public function test_model_fillable_columns_exist_in_database(string $class): void
    {
        $model = new $class;
        $table = $model->getTable();

        /** @var list<string> $columns */
        $columns = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->pluck('column_name')
            ->all();

        $this->assertNotEmpty($columns, sprintf('Tabela "%s" nema kolona po information_schema — vjerovatno pogresan $table.', $table));

        foreach ($model->getFillable() as $column) {
            $this->assertContains(
                $column,
                $columns,
                sprintf('Kolona "%s" iz $fillable modela %s ne postoji u tabeli "%s".', $column, $class, $table)
            );
        }
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelClassProvider')]
    public function test_belongs_to_tenant_usage_matches_organization_id_column(string $class): void
    {
        $model = new $class;

        $usesTrait = in_array(BelongsToTenant::class, class_uses_recursive($class), true);

        $hasOrganizationIdColumn = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $model->getTable())
            ->where('column_name', 'organization_id')
            ->exists();

        if (in_array($class, self::TENANT_SCOPE_EXCEPTIONS, true)) {
            $this->assertTrue($hasOrganizationIdColumn, sprintf(
                '%s je dokumentovan izuzetak i mora imati organization_id kolonu.',
                $class,
            ));
            $this->assertFalse($usesTrait, sprintf(
                '%s je dokumentovan izuzetak i NE smije koristiti BelongsToTenant.',
                $class,
            ));

            return;
        }

        $this->assertSame(
            $usesTrait,
            $hasOrganizationIdColumn,
            sprintf(
                '%s: BelongsToTenant (%s) mora se poklapati sa postojanjem organization_id kolone (%s). '.
                'Ako je ovo namjeravan novi izuzetak, dodaj ga u TENANT_SCOPE_EXCEPTIONS uz obrazlozenje.',
                $class,
                $usesTrait ? 'koristi se' : 'ne koristi se',
                $hasOrganizationIdColumn ? 'postoji' : 'ne postoji',
            )
        );
    }
}
