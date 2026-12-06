<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Pravilo (quickstart.md, Ustav §7): SVI podaci uneseni ovim seederom moraju biti
     * sintetički. Nikad ne unositi realne pacijente, licence ili kontakt podatke, ni u
     * lokalnom/demo okruženju.
     *
     * TODO (T001-T003 su obim ovog fajla samo kao placeholder; stvarno punjenje ide u
     * kasnijim taskovima iz tasks.md, npr. T101+). Kreirati 5 demo persona iz
     * .specify/specs/001-core-platform/quickstart.md:
     *   - platform.admin@example.test (platformski administrator)
     *   - owner@example.test          (vlasnik/administrator ordinacije)
     *   - dentist@example.test        (stomatolog/provider)
     *   - reception@example.test      (recepcija ordinacije)
     *   - patient@example.test        (pacijent)
     */
    public function run(): void
    {
        // T1007: praznici su globalna referentna tabela (bez organization_id), ne tenant
        // podatak — sigurno ih je seedati u svakom okruženju. Lista u PublicHolidaySeeder je
        // pravno NEPROVJERENA (vidi docblock tog fajla) i mora proći ljudsku provjeru prije
        // produkcije.
        $this->call(PublicHolidaySeeder::class);

        // Geo šifarnik (države/gradovi) je isto globalna referentna tabela bez organization_id.
        // Ide POSLIJE praznika samo radi čitljivosti ispisa — nema zavisnosti između njih.
        // Šifarnik je predlog/autocomplete i osnova filtera, nikad ograničenje: `locations.city`
        // i `locations.country_code` namjerno nemaju FK na te tabele (migracija 000016, grupa 5).
        $this->call(GeoReferenceSeeder::class);

        // Demo persone (TODO iznad) i dalje čekaju kasnije taskove — namjerno prazno.
    }
}
