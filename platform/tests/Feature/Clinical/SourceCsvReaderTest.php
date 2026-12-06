<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Patient\Import\SourceCsvReader;
use Tests\TestCase;

/**
 * Čitanje CSV izvoza iz TUĐEG sistema (`SourceCsvReader`).
 *
 * Ovaj test namjerno koristi fajlove kakvi STVARNO dolaze iz regionalnih ordinacija, ne uredne
 * UTF-8 zarezom-odvojene fajlove: `;` separator iz lokalizovanog Excela, Windows-1250 encoding,
 * kolone na bosanskom, i datumi u obliku `31.12.1980.`.
 *
 * Zašto to zaslužuje test: bez ovog sloja neko mora ručno preurediti izvoz prije migracije, a to
 * je najveći pojedinačni razlog zašto prelazak sa postojećeg softvera propadne.
 */
final class SourceCsvReaderTest extends TestCase
{
    private string $path = '';

    protected function tearDown(): void
    {
        if ($this->path !== '' && is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_reads_regional_export_with_semicolons_local_columns_and_dotted_dates(): void
    {
        $csv = $this->write(
            "Ime i prezime;Datum rođenja;JMBG;Telefon;Broj kartona\n"
            ."Amina Hodžić;31.12.1980.;1234567890123;+387 61 111 222;K-001\n"
            ."Marko Marković;5.3.1975;;061/222-333;K-002\n"
        );

        $result = (new SourceCsvReader)->read($csv);

        $this->assertSame(';', $result['dialect']['separator']);
        $this->assertSame([], $result['unmapped']);

        $first = $result['rows'][2];
        $this->assertSame('Amina Hodžić', $first['legal_name']);
        $this->assertSame('1980-12-31', $first['date_of_birth'], 'Regionalni oblik 31.12.1980. mora dati kanonski datum.');
        $this->assertSame('1234567890123', $first['national_id']);
        $this->assertSame('K-001', $first['local_record_number']);

        // Jednocifreni dan/mjesec bez vodece nule i bez tacke na kraju.
        $this->assertSame('1975-03-05', $result['rows'][3]['date_of_birth']);
        // Prazan JMBG je dozvoljen (runbook § Format) — ne smije postati smece.
        $this->assertSame('', $result['rows'][3]['national_id']);
    }

    public function test_reads_windows_1250_export_without_mangling_diacritics(): void
    {
        // Stariji regionalni sistemi izvoze Windows-1250. U UTF-8 citanju "Hodžić" postane
        // smece, a dedup po imenu prestane raditi.
        $utf8 = "Ime i prezime;Datum rođenja;JMBG;Telefon;Broj kartona\n"
            ."Željko Đurić;01.02.1990.;;061111222;K-010\n";

        // iconv, ne mb_convert_encoding: mbstring ne podrzava Windows-1250 (samo 1251/1252), pa je
        // ovaj poziv bacao ValueError i test nikad nije ni stigao do citanja — vidi
        // SourceCsvReader::isEncoding().
        $csv = $this->write((string) iconv('UTF-8', 'Windows-1250', $utf8));

        $result = (new SourceCsvReader)->read($csv);

        $this->assertSame('Windows-1250', $result['dialect']['encoding']);
        $this->assertSame('Željko Đurić', $result['rows'][2]['legal_name']);
    }

    public function test_ambiguous_date_is_always_read_as_day_first(): void
    {
        // 03.04.1980 je 3. april, ne 4. mart — regionalni redoslijed je dan.mjesec.
        // Pogadjanje po vrijednosti bi na istom fajlu dalo razlicito tumacenje po redovima.
        $csv = $this->write(
            "Ime i prezime;Datum rođenja;JMBG;Telefon;Broj kartona\n"
            ."Test Pacijent;03.04.1980;;061;K-1\n"
        );

        $this->assertSame('1980-04-03', (new SourceCsvReader)->read($csv)['rows'][2]['date_of_birth']);
    }

    public function test_unknown_columns_are_reported_instead_of_guessed(): void
    {
        $csv = $this->write(
            "Ime i prezime;Datum rođenja;Napomena ordinacije;Broj kartona\n"
            ."Test Pacijent;01.01.1990;alergičan na penicilin;K-5\n"
        );

        $result = (new SourceCsvReader)->read($csv);

        $this->assertContains('Napomena ordinacije', $result['unmapped'], 'Nepoznata kolona se prijavljuje, nikad ne pogađa.');
        // Klinicka napomena NE SMIJE zavrsiti ni u jednoj kanonskoj koloni.
        $this->assertStringNotContainsString('penicilin', implode('|', $result['rows'][2]));
    }

    public function test_manual_mapping_overrides_auto_detection(): void
    {
        $csv = $this->write(
            "Naziv pacijenta;Rodjen dana;Broj kartona\n"
            ."Test Pacijent;01.01.1990;K-9\n"
        );

        $result = (new SourceCsvReader)->read($csv, [
            'Naziv pacijenta' => 'legal_name',
            'Rodjen dana' => 'date_of_birth',
        ]);

        $this->assertSame([], $result['unmapped']);
        $this->assertSame('Test Pacijent', $result['rows'][2]['legal_name']);
        $this->assertSame('1990-01-01', $result['rows'][2]['date_of_birth']);
    }

    public function test_inspect_reports_missing_canonical_columns_before_any_import(): void
    {
        // Operater ovo vidi PRIJE nego ista dodirne bazu.
        $csv = $this->write("Ime i prezime;Telefon\nTest Pacijent;061\n");

        $inspection = (new SourceCsvReader)->inspect($csv);

        $this->assertContains('date_of_birth', $inspection['missing']);
        $this->assertContains('local_record_number', $inspection['missing']);
        $this->assertNotContains('legal_name', $inspection['missing']);
    }

    public function test_excel_bom_does_not_break_first_column_mapping(): void
    {
        $csv = $this->write("\u{FEFF}Ime i prezime;Datum rođenja;Broj kartona\nTest;01.01.1990;K-1\n");

        $result = (new SourceCsvReader)->read($csv);

        $this->assertSame('Test', $result['rows'][2]['legal_name'], 'BOM iz Excela ne smije pokvariti prvu kolonu.');
    }

    private function write(string $contents): string
    {
        $this->path = tempnam(sys_get_temp_dir(), 'import').'.csv';
        file_put_contents($this->path, $contents);

        return $this->path;
    }
}
