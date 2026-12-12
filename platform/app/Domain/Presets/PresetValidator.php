<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use App\Enums\BookingMode;
use App\Enums\ResourceType;
use App\Models\ClientTag;

/**
 * Validira RAZRIJESEN preset (PresetResolver): trajanja, bufferi, cijene, depozit, kodovi, rasporedi,
 * paketi, poruke, oznake, obrasci i zdravstvena polja. Granice prate CHECK ogranicenja u bazi, pa
 * preset koji prodje validator ne moze pasti na INSERT-u.
 *
 * Zdravstvena polja su dozvoljena samo u presetima iz `business_presets.health_allowed` (ili u
 * kopiji takvog preseta, `derived_from`), moraju biti opciona i uz polje saglasnosti `scope=health`.
 */
final class PresetValidator
{
    private const string CODE = '/^[a-z][a-z0-9_]{1,39}$/';

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /** @var list<string> */
    private const array FIELD_TYPES = ['text', 'longtext', 'bool', 'date', 'file', 'consent', 'choice'];

    /**
     * @param  array<string, mixed>  $p  razrijesen preset
     * @return list<string> greske (prazno = ispravno)
     */
    public function validate(array $p): array
    {
        $e = [];
        $key = is_string($p['key'] ?? null) ? $p['key'] : '';
        $literal = ($p['literal'] ?? false) === true;

        if (preg_match(self::CODE, $key) !== 1) {
            $e[] = 'key: neispravan kljuc';
        }

        $this->text($e, 'name', $p['name'] ?? null, 1, 80);
        $this->text($e, 'description', $p['description'] ?? null, 0, 300);

        if (preg_match('/^[A-Z]{3}$/', is_string($p['currency'] ?? null) ? $p['currency'] : '') !== 1) {
            $e[] = 'currency: mora biti trocifreni ISO kod';
        }

        if (! array_key_exists(is_string($p['recommended_plan'] ?? null) ? $p['recommended_plan'] : '', (array) config('plans.plans'))) {
            $e[] = 'recommended_plan: nepoznat plan';
        }

        $terminology = is_array($p['terminology'] ?? null) ? $p['terminology'] : [];

        if (! in_array($terminology['client'] ?? null, ['client', 'patient'], true)) {
            $e[] = 'terminology.client: mora biti client ili patient';
        }

        $this->text($e, 'terminology.resource_label', $terminology['resource_label'] ?? null, 1, 40);

        $known = array_values(array_filter((array) config('business_presets.known_capabilities'), 'is_string'));

        foreach ($this->list($p['requires'] ?? []) as $cap) {
            if (! is_string($cap) || ! in_array($cap, $known, true)) {
                $e[] = 'requires: nepoznata mogucnost';
            }
        }

        $groups = $this->groups($e, $p['groups'] ?? null);
        $services = $this->services($e, $p, $groups, $known);
        $this->resources($e, $p['resources'] ?? [], $groups, $known);
        $this->hours($e, $p['opening_hours'] ?? []);
        $this->rules($e, $p['booking_rules'] ?? []);
        $this->packages($e, $p['packages'] ?? [], $services);
        $this->vouchers($e, $p['vouchers'] ?? []);
        $this->messages($e, $p['messages'] ?? []);
        $this->tags($e, $p['tags'] ?? []);
        $this->forms($e, $p, $known, $literal);
        $this->tables($e, $p['tables'] ?? [], $groups, $known);
        $this->checklist($e, $p['checklist'] ?? []);

        foreach ($this->untranslated($p) as $path) {
            $e[] = $path.': nedostaje prevod';
        }

        return $e;
    }

    /**
     * Prevodi koji nedostaju: tekst koji je ostao kljuc `presets.…` ili je prazan.
     *
     * @param  array<array-key, mixed>  $node
     * @return list<string>
     */
    public function untranslated(array $node, string $path = ''): array
    {
        $missing = [];

        foreach ($node as $k => $v) {
            $at = $path === '' ? (string) $k : $path.'.'.$k;

            if (is_array($v)) {
                array_push($missing, ...$this->untranslated($v, $at));
            } elseif (is_string($v) && in_array((string) $k, ['name', 'description', 'label', 'title', 'body', 'text', 'resource_label', 'aftercare'], true) && (str_starts_with($v, 'presets.') || trim($v) === '')) {
                if (! ($k === 'description' && $v === '')) {
                    $missing[] = $at;
                }
            }
        }

        return $missing;
    }

    /**
     * @param  list<string>  $e
     * @return list<string> kodovi podgrupa
     */
    private function groups(array &$e, mixed $groups): array
    {
        $codes = [];

        foreach ($this->list($groups) as $i => $g) {
            $code = is_array($g) && is_string($g['code'] ?? null) ? $g['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "groups.{$i}.code: neispravan ili dupliran kod";
            }

            $this->text($e, "groups.{$i}.name", is_array($g) ? ($g['name'] ?? null) : null, 1, 40);
            $codes[] = $code;
        }

        if ($codes === []) {
            $e[] = 'groups: najmanje jedna podgrupa';
        }

        return $codes;
    }

    /**
     * @param  list<string>  $e
     * @param  array<string, mixed>  $p
     * @param  list<string>  $groups
     * @param  list<string>  $known
     * @return list<string> kodovi usluga
     */
    private function services(array &$e, array $p, array $groups, array $known): array
    {
        $codes = [];
        $services = $this->list($p['services'] ?? []);
        $requiredGroups = array_values(array_filter($this->list($p['deposit_required_groups'] ?? []), 'is_string'));

        if (($services === [] && ! (is_array($p['tables'] ?? null) && $p['tables'] !== [])) || count($services) > 80) {
            $e[] = 'services: od 1 do 80 usluga';
        }

        foreach ($services as $i => $s) {
            $s = is_array($s) ? $s : [];
            $at = "services.{$i}";
            $code = is_string($s['code'] ?? null) ? $s['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "{$at}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "{$at}.name", $s['name'] ?? null, 1, 80);

            if (! in_array($s['group'] ?? null, $groups, true)) {
                $e[] = "{$at}.group: nepoznata podgrupa";
            }

            $this->int($e, "{$at}.duration", $s['duration'] ?? null, 5, 600);
            $this->int($e, "{$at}.buffer_before", $s['buffer_before'] ?? null, 0, 120);
            $this->int($e, "{$at}.buffer_after", $s['buffer_after'] ?? null, 0, 120);

            if (! in_array($s['booking_mode'] ?? null, BookingMode::values(), true)) {
                $e[] = "{$at}.booking_mode: nepoznat nacin";
            }

            if (is_array($s['phases'] ?? null) && $s['phases'] !== []) {
                $this->phases($e, "{$at}.phases", is_array($s['phases']) ? array_values($s['phases']) : [], is_int($s['duration'] ?? null) ? $s['duration'] : 0);
            }

            if (($s['group_capacity'] ?? null) !== null) {
                $this->int($e, "{$at}.group_capacity", $s['group_capacity'], 2, 500);
            }

            $price = is_array($s['price'] ?? null) ? array_values($s['price']) : [];
            $this->price($e, "{$at}.price", $price);
            $deposit = $s['deposit'] ?? null;

            if ($deposit !== null) {
                $this->deposit($e, "{$at}.deposit", is_array($deposit) ? array_values($deposit) : [], $price);
            } elseif (in_array($s['group'] ?? null, $requiredGroups, true) && $this->requires($s) === []) {
                $e[] = "{$at}.deposit: depozit je obavezan za ovu podgrupu";
            }

            foreach ($this->list($s['requires'] ?? []) as $cap) {
                if (! is_string($cap) || ! in_array($cap, $known, true)) {
                    $e[] = "{$at}.requires: nepoznata mogucnost";
                }
            }

            if (isset($s['aftercare']) && is_string($s['aftercare']) && mb_strlen($s['aftercare']) > 2000) {
                $e[] = "{$at}.aftercare: predugo";
            }
        }

        return $codes;
    }

    /**
     * @param  list<string>  $e
     * @param  list<mixed>  $price
     */
    private function price(array &$e, string $at, array $price): void
    {
        $type = $price[0] ?? null;
        $min = $price[1] ?? null;
        $max = $price[2] ?? null;

        if ($type === 'fixed') {
            if (! is_numeric($min) || $min < 0 || $min > 10000 || $max !== null) {
                $e[] = "{$at}: fiksna cijena trazi iznos 0-10000";
            }
        } elseif ($type === 'range') {
            if (! is_numeric($min) || ! is_numeric($max) || $min < 0 || $max > 10000 || $min >= $max) {
                $e[] = "{$at}: raspon trazi min < max u granicama 0-10000";
            }
        } elseif ($type !== 'estimate' || $min !== null) {
            $e[] = "{$at}: nepoznat tip cijene";
        }
    }

    /**
     * Faze usluge: lista [vrsta, minute]; prva i zadnja su aktivne, zbir minuta je trajanje usluge (isto pravilo kao PhasePlan).
     *
     * @param  list<string>  $e
     * @param  list<mixed>  $phases
     */
    private function phases(array &$e, string $at, array $phases, int $duration): void
    {
        $sum = 0;
        $kinds = [];

        foreach ($phases as $i => $phase) {
            $row = is_array($phase) ? array_values($phase) : [];

            if (! in_array($row[0] ?? null, ['active', 'passive'], true) || ! is_int($row[1] ?? null) || $row[1] < 1) {
                $e[] = "{$at}.{$i}: faza mora biti [active|passive, minute]";

                return;
            }

            $kinds[] = $row[0];
            $sum += $row[1];
        }

        if ($kinds === [] || $kinds[0] !== 'active' || end($kinds) !== 'active') {
            $e[] = "{$at}: prva i zadnja faza moraju biti aktivne";
        }

        if ($sum !== $duration) {
            $e[] = "{$at}: zbir faza ({$sum}) mora biti jednak trajanju usluge ({$duration})";
        }
    }

    /**
     * @param  list<string>  $e
     * @param  list<mixed>  $deposit
     * @param  list<mixed>  $price
     */
    private function deposit(array &$e, string $at, array $deposit, array $price): void
    {
        $type = $deposit[0] ?? null;
        $value = $deposit[1] ?? null;

        if ($type === 'percent') {
            if (! is_numeric($value) || $value < 1 || $value > 100) {
                $e[] = "{$at}: posto mora biti 1-100";
            }
        } elseif ($type === 'fixed') {
            $floor = is_numeric($price[1] ?? null) ? (float) $price[1] : null;

            if (! is_numeric($value) || $value <= 0 || ($floor !== null && $floor > 0 && $value > $floor)) {
                $e[] = "{$at}: fiksni depozit mora biti veci od 0 i ne veci od najmanje cijene";
            }
        } else {
            $e[] = "{$at}: nepoznat tip depozita";
        }
    }

    /**
     * Rezervacija stolova u presetu (spec 006): zone, stolovi, smjene (ISO dani 1-7, pocetak <= zadnje sjedanje <= zatvaranje), raspon
     * trajanja boravka bez preklapanja i podesavanja unutar granica baze.
     *
     * @param  list<string>  $e
     * @param  list<string>  $groups
     * @param  list<string>  $known
     */
    private function tables(array &$e, mixed $tables, array $groups, array $known): void
    {
        $t = is_array($tables) ? $tables : [];

        if ($t === []) {
            return;
        }

        $areas = [];

        foreach ($this->list($t['areas'] ?? []) as $i => $a) {
            $a = is_array($a) ? $a : [];
            $code = is_string($a['code'] ?? null) ? $a['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $areas, true)) {
                $e[] = "tables.areas.{$i}.code: neispravan ili dupliran kod";
            }

            $areas[] = $code;
            $this->text($e, "tables.areas.{$i}.name", $a['name'] ?? null, 1, 60);
            $this->groupRefs($e, "tables.areas.{$i}.groups", $a['groups'] ?? [], $groups);
        }

        $codes = [];

        foreach ($this->list($t['tables'] ?? []) as $i => $r) {
            $r = is_array($r) ? $r : [];
            $code = is_string($r['code'] ?? null) ? $r['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "tables.tables.{$i}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "tables.tables.{$i}.name", $r['name'] ?? null, 1, 26);
            $this->int($e, "tables.tables.{$i}.count", $r['count'] ?? null, 1, 40);
            $this->int($e, "tables.tables.{$i}.min", $r['min'] ?? null, 1, 100);
            $this->int($e, "tables.tables.{$i}.max", $r['max'] ?? null, 1, 100);

            if (is_int($r['min'] ?? null) && is_int($r['max'] ?? null) && $r['min'] > $r['max']) {
                $e[] = "tables.tables.{$i}: najmanje gostiju ne smije biti vece od najvise";
            }

            if (! in_array($r['area'] ?? null, $areas, true)) {
                $e[] = "tables.tables.{$i}.area: nepoznata zona";
            }

            $this->groupRefs($e, "tables.tables.{$i}.groups", $r['groups'] ?? [], $groups);
        }

        foreach ($this->list($t['shifts'] ?? []) as $i => $s) {
            $s = is_array($s) ? $s : [];
            $this->text($e, "tables.shifts.{$i}.name", $s['name'] ?? null, 1, 60);
            $starts = $s['starts'] ?? null;
            $last = $s['last'] ?? null;
            $ends = $s['ends'] ?? null;

            if (! is_string($starts) || ! is_string($last) || ! is_string($ends) || preg_match(self::TIME, $starts) !== 1 || preg_match(self::TIME, $last) !== 1 || preg_match(self::TIME, $ends) !== 1 || $starts > $last || $last > $ends) {
                $e[] = "tables.shifts.{$i}: neispravna vremena (pocetak <= zadnje sjedanje <= zatvaranje)";
            }

            $days = $this->list($s['days'] ?? []);

            if ($days === []) {
                $e[] = "tables.shifts.{$i}.days: najmanje jedan dan";
            }

            foreach ($days as $d) {
                if (! is_int($d) || $d < 1 || $d > 7) {
                    $e[] = "tables.shifts.{$i}.days: dan mora biti 1-7";
                }
            }

            $this->groupRefs($e, "tables.shifts.{$i}.groups", $s['groups'] ?? [], $groups);
        }

        $previousMax = 0;

        foreach ($this->list($t['dwell'] ?? []) as $i => $d) {
            $d = is_array($d) ? array_values($d) : [];

            if (! is_int($d[0] ?? null) || ! is_int($d[1] ?? null) || ! is_int($d[2] ?? null) || $d[0] < 1 || $d[1] > 100 || $d[0] > $d[1] || $d[2] < 15 || $d[2] > 480 || $d[0] <= $previousMax) {
                $e[] = "tables.dwell.{$i}: neispravan raspon (rastuci, bez preklapanja) ili trajanje 15-480";
            } else {
                $previousMax = $d[1];
            }
        }

        $settings = is_array($t['settings'] ?? null) ? $t['settings'] : [];
        $this->int($e, 'tables.settings.slot_interval_min', $settings['slot_interval_min'] ?? 15, 5, 120);
        $this->int($e, 'tables.settings.buffer_min', $settings['buffer_min'] ?? 10, 0, 120);
        $this->int($e, 'tables.settings.default_dwell_min', $settings['default_dwell_min'] ?? 90, 15, 480);
        $this->int($e, 'tables.settings.max_party_size', $settings['max_party_size'] ?? 10, 1, 100);
        $this->int($e, 'tables.settings.max_advance_days', $settings['max_advance_days'] ?? 60, 1, 365);

        if (! in_array('restaurant_tables', $known, true)) {
            $e[] = 'tables: mogucnost restaurant_tables nije poznata';
        }
    }

    /**
     * @param  list<string>  $e
     * @param  list<string>  $groups
     */
    private function groupRefs(array &$e, string $at, mixed $refs, array $groups): void
    {
        foreach ($this->list($refs) as $g) {
            if (! is_string($g) || ! in_array($g, $groups, true)) {
                $e[] = "{$at}: nepoznata podgrupa";
            }
        }
    }

    /**
     * @param  list<string>  $e
     * @param  list<string>  $groups
     * @param  list<string>  $known
     */
    private function resources(array &$e, mixed $resources, array $groups, array $known): void
    {
        $codes = [];

        foreach ($this->list($resources) as $i => $r) {
            $r = is_array($r) ? $r : [];
            $code = is_string($r['code'] ?? null) ? $r['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "resources.{$i}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "resources.{$i}.name", $r['name'] ?? null, 1, 60);
            $this->int($e, "resources.{$i}.count", $r['count'] ?? null, 1, 20);

            if (! in_array($r['type'] ?? null, ResourceType::values(), true)) {
                $e[] = "resources.{$i}.type: nepoznat tip resursa";
            }

            foreach ($this->list($r['groups'] ?? []) as $g) {
                if (! in_array($g, $groups, true)) {
                    $e[] = "resources.{$i}.groups: nepoznata podgrupa";
                }
            }

            foreach ($this->list($r['capabilities'] ?? []) as $cap) {
                if (! is_string($cap) || preg_match(self::CODE, $cap) !== 1) {
                    $e[] = "resources.{$i}.capabilities: neispravan kod";
                }
            }

            foreach ($this->list($r['requires'] ?? []) as $cap) {
                if (! is_string($cap) || ! in_array($cap, $known, true)) {
                    $e[] = "resources.{$i}.requires: nepoznata mogucnost";
                }
            }
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function hours(array &$e, mixed $hours): void
    {
        foreach (is_array($hours) ? $hours : [] as $weekday => $range) {
            $open = is_array($range) ? ($range[0] ?? null) : null;
            $close = is_array($range) ? ($range[1] ?? null) : null;

            if (! is_int($weekday) || $weekday < 0 || $weekday > 6) {
                $e[] = 'opening_hours: dan u sedmici mora biti 0-6';
            }

            if (! is_string($open) || ! is_string($close) || preg_match(self::TIME, $open) !== 1 || preg_match(self::TIME, $close) !== 1 || $open >= $close) {
                $e[] = "opening_hours.{$weekday}: neispravno vrijeme (HH:MM, otvaranje prije zatvaranja)";
            }
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function rules(array &$e, mixed $rules): void
    {
        $r = is_array($rules) ? $rules : [];
        $this->int($e, 'booking_rules.min_notice_minutes', $r['min_notice_minutes'] ?? null, 0, 10080);
        $this->int($e, 'booking_rules.max_advance_days', $r['max_advance_days'] ?? null, 1, 730);
        $this->int($e, 'booking_rules.patient_cancel_notice_hours', $r['patient_cancel_notice_hours'] ?? null, 0, 168);

        if (($r['max_bookings_per_day'] ?? null) !== null) {
            $this->int($e, 'booking_rules.max_bookings_per_day', $r['max_bookings_per_day'], 1, 1000);
        }

        foreach (['patient_self_cancel', 'patient_self_reschedule'] as $flag) {
            if (! is_bool($r[$flag] ?? null)) {
                $e[] = "booking_rules.{$flag}: mora biti true/false";
            }
        }
    }

    /**
     * @param  list<string>  $e
     * @param  list<string>  $services
     */
    private function packages(array &$e, mixed $packages, array $services): void
    {
        $codes = [];

        foreach ($this->list($packages) as $i => $p) {
            $p = is_array($p) ? $p : [];
            $code = is_string($p['code'] ?? null) ? $p['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "packages.{$i}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "packages.{$i}.name", $p['name'] ?? null, 1, 80);
            $this->int($e, "packages.{$i}.sessions", $p['sessions'] ?? null, 2, 100);
            $this->int($e, "packages.{$i}.validity_days", $p['validity_days'] ?? null, 1, 3650);

            if (! is_numeric($p['price'] ?? null) || $p['price'] <= 0 || $p['price'] > 100000) {
                $e[] = "packages.{$i}.price: mora biti veca od 0";
            }

            if (! in_array($p['service'] ?? null, $services, true)) {
                $e[] = "packages.{$i}.service: nepoznata usluga";
            }
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function vouchers(array &$e, mixed $vouchers): void
    {
        foreach ($this->list($vouchers) as $i => $v) {
            if (! is_int($v) || $v < 5 || $v > 1000) {
                $e[] = "vouchers.{$i}: iznos mora biti 5-1000";
            }
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function messages(array &$e, mixed $messages): void
    {
        $codes = [];

        foreach ($this->list($messages) as $i => $m) {
            $m = is_array($m) ? $m : [];
            $code = is_string($m['code'] ?? null) ? $m['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "messages.{$i}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "messages.{$i}.name", $m['name'] ?? null, 1, 80);
            $this->text($e, "messages.{$i}.body", $m['body'] ?? null, 1, 1000);
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function tags(array &$e, mixed $tags): void
    {
        $codes = [];

        foreach ($this->list($tags) as $i => $t) {
            $t = is_array($t) ? $t : [];
            $code = is_string($t['code'] ?? null) ? $t['code'] : '';

            if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                $e[] = "tags.{$i}.code: neispravan ili dupliran kod";
            }

            $codes[] = $code;
            $this->text($e, "tags.{$i}.name", $t['name'] ?? null, 1, 40);

            if (! in_array($t['color'] ?? null, ClientTag::COLORS, true)) {
                $e[] = "tags.{$i}.color: nepoznata boja";
            }
        }
    }

    /**
     * @param  list<string>  $e
     * @param  array<string, mixed>  $p
     * @param  list<string>  $known
     */
    private function forms(array &$e, array $p, array $known, bool $literal): void
    {
        $key = is_string($p['key'] ?? null) ? $p['key'] : '';
        $origin = $literal ? (is_string($p['derived_from'] ?? null) ? $p['derived_from'] : '') : $key;
        $healthAllowed = in_array($origin, (array) config('business_presets.health_allowed'), true);

        foreach (is_array($p['forms'] ?? null) ? $p['forms'] : [] as $formKey => $form) {
            if (! is_string($formKey) || preg_match(self::CODE, $formKey) !== 1 || ! is_array($form)) {
                $e[] = 'forms: neispravan kljuc obrasca';

                continue;
            }

            $this->text($e, "forms.{$formKey}.title", $form['title'] ?? null, 1, 120);
            $codes = [];
            $hasConsent = false;
            $fields = $this->list($form['fields'] ?? []);

            if (count($fields) > 30) {
                $e[] = "forms.{$formKey}: najvise 30 polja";
            }

            foreach ($fields as $i => $f) {
                $f = is_array($f) ? $f : [];
                $at = "forms.{$formKey}.fields.{$i}";
                $code = is_string($f['code'] ?? null) ? $f['code'] : '';

                if (preg_match(self::CODE, $code) !== 1 || in_array($code, $codes, true)) {
                    $e[] = "{$at}.code: neispravan ili dupliran kod";
                }

                $codes[] = $code;
                $this->text($e, "{$at}.label", $f['label'] ?? null, 1, 160);

                if (! in_array($f['type'] ?? null, self::FIELD_TYPES, true)) {
                    $e[] = "{$at}.type: nepoznat tip polja";
                }

                if (($f['type'] ?? null) === 'choice' && $this->list($f['options'] ?? []) === []) {
                    $e[] = "{$at}.options: izbor trazi opcije";
                }

                foreach ($this->list($f['options'] ?? []) as $oi => $o) {
                    $this->text($e, "{$at}.options.{$oi}.label", is_array($o) ? ($o['label'] ?? null) : null, 1, 60);
                }

                foreach ($this->list($f['requires'] ?? []) as $cap) {
                    if (! is_string($cap) || ! in_array($cap, $known, true)) {
                        $e[] = "{$at}.requires: nepoznata mogucnost";
                    }
                }

                if (($f['type'] ?? null) === 'consent' && ($f['scope'] ?? null) === 'health') {
                    $hasConsent = true;
                }

                if (($f['health'] ?? false) === true) {
                    if (! $healthAllowed) {
                        $e[] = "{$at}: zdravstvena pitanja nisu dozvoljena u ovom presetu";
                    }

                    if (($f['required'] ?? false) === true) {
                        $e[] = "{$at}: zdravstveno polje mora biti opciono";
                    }
                }
            }

            $hasHealth = array_filter($fields, static fn (mixed $f): bool => is_array($f) && ($f['health'] ?? false) === true) !== [];

            if ($hasHealth && ! $hasConsent) {
                $e[] = "forms.{$formKey}: zdravstvena polja traze polje saglasnosti (consent, scope=health)";
            }
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function checklist(array &$e, mixed $items): void
    {
        foreach ($this->list($items) as $i => $c) {
            $c = is_array($c) ? $c : [];

            if (! is_string($c['code'] ?? null) || preg_match(self::CODE, $c['code']) !== 1) {
                $e[] = "checklist.{$i}.code: neispravan kod";
            }

            $this->text($e, "checklist.{$i}.text", $c['text'] ?? null, 1, 200);
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function text(array &$e, string $at, mixed $value, int $min, int $max): void
    {
        if (! is_string($value) || mb_strlen($value) < $min || mb_strlen($value) > $max) {
            $e[] = "{$at}: tekst od {$min} do {$max} znakova";
        }
    }

    /**
     * @param  list<string>  $e
     */
    private function int(array &$e, string $at, mixed $value, int $min, int $max): void
    {
        if (! is_int($value) || $value < $min || $value > $max) {
            $e[] = "{$at}: cijeli broj {$min}-{$max}";
        }
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    /**
     * @param  array<array-key, mixed>  $service
     * @return list<mixed>
     */
    private function requires(array $service): array
    {
        return $this->list($service['requires'] ?? []);
    }
}
