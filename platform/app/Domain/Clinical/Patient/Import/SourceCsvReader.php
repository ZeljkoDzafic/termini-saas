<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient\Import;

use InvalidArgumentException;
use RuntimeException;

/**
 * Čita CSV izvoz iz TUĐEG sistema i svodi ga na kanonske kolone koje `PilotPatientImporter`
 * očekuje.
 *
 * ZAŠTO POSTOJI: bez ovoga migracija traži da neko RUČNO preuredi izvoz — preimenuje kolone,
 * konvertuje encoding, prebaci datume i zamijeni separator. Za ordinaciju sa nekoliko hiljada
 * pacijenata to je dan-dva posla po ordinaciji, i to je najveći pojedinačni razlog zašto
 * prelazak sa postojećeg softvera propadne. Cilj je: operater otvori izvoz kakav jeste.
 *
 * Četiri stvarna problema regionalnih izvoza, svaki riješen ovdje:
 *
 *  1. **Separator.** Excel na lokalizovanom Windowsu izvozi sa `;`, ne `,` — jer je zarez
 *     decimalni separator. Detektuje se iz header reda, ne pretpostavlja.
 *  2. **Encoding.** Stariji sistemi izvoze Windows-1250 / ISO-8859-2. U UTF-8 čitanju to daje
 *     `Ä‡` umjesto `ć` — ime pacijenta postane smeće, a dedup po imenu prestane raditi.
 *  3. **Nazivi kolona.** Nijedan tuđi sistem nema kolonu `legal_name`. Ima `Ime i prezime`,
 *     `Pacijent`, `Prezime i ime`... Mapa aliasa pokriva uobičajene, a nepoznate se prijave
 *     operateru da ih mapira ručno — nikad se ne pogađa.
 *  4. **Format datuma.** Regionalni standard je `31.12.1980.`, ne `1980-12-31`. Pogrešno
 *     protumačen datum rođenja je pogrešan pacijent u kartonu, ne kozmetika — zato se
 *     dvosmislen oblik (`03.04.1980` vs `04.03.1980`) NE pogađa nego se tretira po redoslijedu
 *     dan-mjesec, koji je jedini u upotrebi u regionu, i to je eksplicitno zabilježeno.
 *
 * Klasa NE dira bazu i ne zna za tenant — samo čita i normalizuje. Sadržaj reda se NIKAD ne
 * loguje ni ne vraća u poruci greške (AGENTS.md pravilo 7).
 */
final class SourceCsvReader
{
    /** Kanonske kolone koje PilotPatientImporter očekuje. */
    public const array CANONICAL_COLUMNS = [
        'legal_name', 'date_of_birth', 'national_id', 'contact', 'local_record_number',
    ];

    /**
     * Poznati nazivi kolona iz regionalnih izvoza → kanonska kolona.
     *
     * Ključevi su normalizovani (mala slova, bez dijakritike i razmaka) da `Ime i prezime`,
     * `IME I PREZIME` i `ime_i_prezime` daju isti pogodak. Lista je namjerno konzervativna:
     * bolje tražiti od operatera da mapira nepoznatu kolonu nego pogoditi pogrešnu.
     *
     * @var array<string, string>
     */
    private const array ALIASES = [
        // legal_name
        'legalname' => 'legal_name',
        'imeiprezime' => 'legal_name',
        'prezimeiime' => 'legal_name',
        'imeprezime' => 'legal_name',
        'pacijent' => 'legal_name',
        'ime' => 'legal_name',
        'name' => 'legal_name',
        'fullname' => 'legal_name',
        'patientname' => 'legal_name',
        // date_of_birth
        'dateofbirth' => 'date_of_birth',
        'datumrodjenja' => 'date_of_birth',
        'datumrodenja' => 'date_of_birth',
        'datrodjenja' => 'date_of_birth',
        'rodjen' => 'date_of_birth',
        'dob' => 'date_of_birth',
        'birthdate' => 'date_of_birth',
        // national_id
        'nationalid' => 'national_id',
        'jmbg' => 'national_id',
        'maticnibroj' => 'national_id',
        'jmb' => 'national_id',
        'embg' => 'national_id',
        'oib' => 'national_id',
        // contact
        'contact' => 'contact',
        'telefon' => 'contact',
        'mobitel' => 'contact',
        'mobilni' => 'contact',
        'brojtelefona' => 'contact',
        'kontakt' => 'contact',
        'phone' => 'contact',
        'email' => 'contact',
        // local_record_number
        'localrecordnumber' => 'local_record_number',
        'brojkartona' => 'local_record_number',
        'brkartona' => 'local_record_number',
        'karton' => 'local_record_number',
        'sifra' => 'local_record_number',
        'id' => 'local_record_number',
        'recordnumber' => 'local_record_number',
    ];

    /** Separatori koji se probavaju, redom vjerovatnoće u regionalnim izvozima. */
    private const array SEPARATORS = [';', ',', "\t", '|'];

    /**
     * Encodinzi koji se probavaju kad sadržaj nije validan UTF-8. Windows-1250 je centralno-
     * evropska Windows kodna strana (č, ć, ž, š, đ), ISO-8859-2 njen ISO parnjak.
     */
    private const array FALLBACK_ENCODINGS = ['Windows-1250', 'ISO-8859-2'];

    /**
     * Pročitaj izvoz i vrati kanonske redove, ključevane brojem reda u fajlu (header je red 1).
     *
     * @param  array<string, string>  $manualMap  ručno mapiranje `naziv kolone u fajlu` →
     *                                            `kanonska kolona`, za ono što auto-detekcija
     *                                            nije prepoznala
     * @return array{
     *     rows: array<int, array<string, string>>,
     *     mapping: array<string, string>,
     *     unmapped: list<string>,
     *     dialect: array{separator: string, encoding: string}
     * }
     */
    public function read(string $path, array $manualMap = []): array
    {
        if (! is_readable($path)) {
            throw new InvalidArgumentException(sprintf('CSV fajl "%s" ne postoji ili nije čitljiv.', $path));
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException(sprintf('CSV fajl "%s" se ne može pročitati.', $path));
        }

        $encoding = $this->detectEncoding($contents);
        $contents = $this->toUtf8($contents, $encoding);

        $lines = preg_split('/\R/u', $contents) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));

        if ($lines === []) {
            throw new InvalidArgumentException('CSV fajl je prazan — obavezan je header red.');
        }

        $separator = $this->detectSeparator($lines[0]);
        $header = $this->parseLine($lines[0], $separator);

        // BOM iz Excel izvoza bi tiho pokvario ime PRVE kolone, pa i njeno mapiranje.
        if (isset($header[0])) {
            $header[0] = ltrim($header[0], "\u{FEFF}");
        }

        [$mapping, $unmapped] = $this->mapColumns($header, $manualMap);

        $rows = [];

        foreach (array_slice($lines, 1) as $index => $line) {
            $values = $this->parseLine($line, $separator);
            $row = array_fill_keys(self::CANONICAL_COLUMNS, '');

            foreach ($header as $position => $sourceColumn) {
                $canonical = $mapping[$sourceColumn] ?? null;

                if ($canonical === null) {
                    continue;
                }

                $value = trim($values[$position] ?? '');

                if ($canonical === 'date_of_birth') {
                    $value = $this->normalizeDate($value);
                }

                // Kad vise izvornih kolona gadja istu kanonsku (npr. `telefon` i `email` -> contact),
                // prva NEPRAZNA pobjedjuje — ne spajaju se, da se ne napravi besmislena vrijednost.
                if ($row[$canonical] === '') {
                    $row[$canonical] = $value;
                }
            }

            // +2 jer je header red 1, a array_slice krece od 0.
            $rows[$index + 2] = $row;
        }

        return [
            'rows' => $rows,
            'mapping' => $mapping,
            'unmapped' => $unmapped,
            'dialect' => ['separator' => $separator, 'encoding' => $encoding],
        ];
    }

    /**
     * Prijedlog mapiranja za dati fajl — bez čitanja redova. Koristi UI prije uvoza, da operater
     * potvrdi ili ispravi mapiranje prije nego išta dodirne bazu.
     *
     * @return array{header: list<string>, mapping: array<string, string>, unmapped: list<string>, missing: list<string>}
     */
    public function inspect(string $path): array
    {
        $result = $this->read($path);
        $mapped = array_values($result['mapping']);

        return [
            'header' => array_keys($result['mapping']) === [] ? [] : array_keys($result['mapping']),
            'mapping' => $result['mapping'],
            'unmapped' => $result['unmapped'],
            'missing' => array_values(array_diff(self::CANONICAL_COLUMNS, $mapped)),
        ];
    }

    /**
     * @param  list<string>  $header
     * @param  array<string, string>  $manualMap
     * @return array{0: array<string, string>, 1: list<string>}
     */
    private function mapColumns(array $header, array $manualMap): array
    {
        $mapping = [];
        $unmapped = [];

        foreach ($header as $column) {
            $trimmed = trim($column);

            if ($trimmed === '') {
                continue;
            }

            // Rucno mapiranje ima prednost nad auto-detekcijom — operater zna svoj izvoz bolje.
            if (isset($manualMap[$trimmed])) {
                $mapping[$trimmed] = $manualMap[$trimmed];

                continue;
            }

            $canonical = self::ALIASES[$this->normalizeColumnName($trimmed)] ?? null;

            if ($canonical === null) {
                $unmapped[] = $trimmed;

                continue;
            }

            $mapping[$trimmed] = $canonical;
        }

        return [$mapping, $unmapped];
    }

    /**
     * Mala slova, bez dijakritike, bez razmaka/podvlaka/tačaka — da `Datum rođenja`,
     * `datum_rodjenja` i `DATUM RODENJA` daju isti ključ.
     */
    private function normalizeColumnName(string $column): string
    {
        $lower = mb_strtolower($column, 'UTF-8');

        $lower = strtr($lower, [
            'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'š' => 's', 'đ' => 'd', 'dž' => 'd',
        ]);

        return preg_replace('/[^a-z0-9]/', '', $lower) ?? '';
    }

    /**
     * Datum u kanonski `YYYY-MM-DD`.
     *
     * VAŽNO: dvosmislen oblik (`03.04.1980`) se tumači kao **dan.mjesec.godina**, jer je to
     * jedini oblik u upotrebi u regionu. Nema pogađanja po vrijednosti (npr. „ako je prvi broj
     * > 12 onda je dan") — takvo pogađanje bi na istom fajlu dalo različito tumačenje za
     * različite redove, što je gore od dosljedne greške koju operater može uočiti.
     *
     * Neprepoznat oblik se vraća NEPROMIJENJEN — `PilotPatientImporter::validate()` ga tada
     * odbije sa jasnim razlogom, umjesto da ovdje tiho nastane pogrešan datum.
     */
    private function normalizeDate(string $value): string
    {
        $trimmed = rtrim(trim($value), '.');

        if ($trimmed === '') {
            return '';
        }

        // Vec kanonski.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return $trimmed;
        }

        // D.M.YYYY / DD.MM.YYYY / D/M/YYYY / DD-MM-YYYY
        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $trimmed, $matches) === 1) {
            return sprintf('%04d-%02d-%02d', (int) $matches[3], (int) $matches[2], (int) $matches[1]);
        }

        // YYYY/MM/DD ili YYYY.MM.DD
        if (preg_match('/^(\d{4})[.\/](\d{1,2})[.\/](\d{1,2})$/', $trimmed, $matches) === 1) {
            return sprintf('%04d-%02d-%02d', (int) $matches[1], (int) $matches[2], (int) $matches[3]);
        }

        return $trimmed;
    }

    /**
     * Separator se bira po tome koji daje NAJVIŠE kolona u header redu — a ne po prvom pogotku.
     * Header `Ime i prezime;JMBG` sadrži i zarez u nekim izvozima, pa bi „prvi pogodak" dao
     * jednu kolonu umjesto dvije.
     */
    private function detectSeparator(string $headerLine): string
    {
        $best = self::SEPARATORS[0];
        $bestCount = 0;

        foreach (self::SEPARATORS as $separator) {
            $count = count($this->parseLine($headerLine, $separator));

            if ($count > $bestCount) {
                $bestCount = $count;
                $best = $separator;
            }
        }

        return $best;
    }

    /**
     * @return list<string>
     */
    private function parseLine(string $line, string $separator): array
    {
        $parsed = str_getcsv($line, $separator, '"', '');

        return array_map(static fn (?string $value): string => (string) $value, $parsed);
    }

    private function detectEncoding(string $contents): string
    {
        if (mb_check_encoding($contents, 'UTF-8')) {
            return 'UTF-8';
        }

        foreach (self::FALLBACK_ENCODINGS as $encoding) {
            if ($this->isEncoding($contents, $encoding)) {
                return $encoding;
            }
        }

        // Zadnja linija: Windows-1250 je najvjerovatniji u regionu. Konverzija tada moze dati
        // pokoji pogresan znak, ali je bolja od odbijanja fajla — operater vidi rezultat u
        // dry-run pregledu prije nego ista udje u bazu.
        return self::FALLBACK_ENCODINGS[0];
    }

    /**
     * Da li se sadrzaj moze procitati kao dato kodiranje.
     *
     * NE koristi `mb_check_encoding`: mbstring NE PODRZAVA Windows-1250 (podrzava 1251 i 1252,
     * ali ne 1250 — provjereno na PHP 8.4, `mb_list_encodings()`), pa je poziv sa tim imenom u
     * PHP-u 8 bacao `ValueError` i rusio citanje svakog ne-UTF-8 izvoza. A Windows-1250 je bas
     * ono sto lokalizovani Excel u regionu izvozi — dakle najcesci slucaj, ne rubni.
     */
    private function isEncoding(string $contents, string $encoding): bool
    {
        // `//IGNORE` bi tiho progutao neispravne bajtove i uvijek vratio "da"; bez njega iconv
        // vrati false cim naidje na sekvencu koja u tom kodiranju ne postoji — sto je upravo
        // provjera koja nam treba.
        return @iconv($encoding, 'UTF-8', $contents) !== false;
    }

    private function toUtf8(string $contents, string $encoding): string
    {
        if ($encoding === 'UTF-8') {
            return $contents;
        }

        // iconv, ne mb_convert_encoding — vidi isEncoding() za razlog (Windows-1250).
        $converted = @iconv($encoding, 'UTF-8', $contents);

        // Vracamo original umjesto da rusimo uvoz: isto rezonovanje kao u detectEncoding() —
        // operater vidi rezultat u dry-run pregledu prije nego ijedan red udje u bazu.
        return $converted === false ? $contents : $converted;
    }
}
