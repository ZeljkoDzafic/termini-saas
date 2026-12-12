<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use Illuminate\Contracts\Translation\Translator;

/**
 * Pretvara deklarativni preset (kodovi + kljucevi prevoda) u RAZRIJESEN oblik sa doslovnim
 * tekstovima na trazenom jeziku. Razrijesen oblik je jedini koji PresetValidator, PresetApplier,
 * izvoz/uvoz i vlastiti presetovi poznaju, pa je vlastiti preset samo razrijesen preset sa
 * `literal => true`.
 *
 * Kljuc prevoda koji ne postoji ostaje u rezultatu kao `presets.…` — validator to prepoznaje kao
 * nedostajuci prevod, pa test paritenta jezika puca umjesto da korisnik vidi kljuc.
 */
final class PresetResolver
{
    public function __construct(private readonly Translator $translator) {}

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function resolve(array $raw, string $locale): array
    {
        if (($raw['literal'] ?? false) === true) {
            return $raw;
        }

        $key = $this->str($raw['key'] ?? '');
        $base = 'presets.'.$key;
        $terminology = is_array($raw['terminology'] ?? null) ? $raw['terminology'] : [];

        return [
            'literal' => false,
            'key' => $key,
            'version' => is_int($raw['version'] ?? null) ? $raw['version'] : 1,
            'name' => $this->t($base.'.name', $locale),
            'description' => $this->t($base.'.description', $locale),
            'currency' => $this->str($raw['currency'] ?? 'BAM'),
            'recommended_plan' => $this->str($raw['recommended_plan'] ?? 'free'),
            'terminology' => [
                'client' => $this->str($terminology['client'] ?? 'client'),
                'resource_label' => $this->t($base.'.resources.'.$this->str($terminology['resource'] ?? 'room'), $locale, 'presets.common.resources.'.$this->str($terminology['resource'] ?? 'room')),
            ],
            'requires' => $this->strings($raw['requires'] ?? []),
            'deposit_required_groups' => $this->strings($raw['deposit_required_groups'] ?? []),
            'groups' => array_map(fn (string $g): array => ['code' => $g, 'name' => $this->t($base.'.groups.'.$g, $locale)], $this->strings($raw['groups'] ?? [])),
            'services' => $this->services($raw, $base, $locale),
            'resources' => $this->resources($raw, $base, $locale),
            'opening_hours' => is_array($raw['opening_hours'] ?? null) ? $raw['opening_hours'] : [],
            'booking_rules' => is_array($raw['booking_rules'] ?? null) ? $raw['booking_rules'] : [],
            'packages' => $this->packages($raw, $base, $locale),
            'vouchers' => is_array($raw['vouchers'] ?? null) ? array_values($raw['vouchers']) : [],
            'messages' => $this->messages($raw, $base, $locale),
            'tags' => $this->tags($raw, $base, $locale),
            'forms' => $this->forms($raw, $base, $locale),
            'tables' => $this->tables($raw, $base, $locale),
            'checklist' => array_map(fn (string $c): array => ['code' => $c, 'text' => $this->t($base.'.checklist.'.$c, $locale, 'presets.common.checklist.'.$c)], $this->strings($raw['checklist'] ?? [])),
        ];
    }

    /**
     * Rezervacija stolova (spec 006): zone, stolovi, smjene, trajanje boravka i podesavanja kao primjer; prazno za presete bez stolova.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function tables(array $raw, string $base, string $locale): array
    {
        $t = is_array($raw['tables'] ?? null) ? $raw['tables'] : [];

        if ($t === []) {
            return [];
        }

        $areas = [];

        foreach ($this->rows($t['areas'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $areas[] = ['code' => $code, 'name' => $this->t($base.'.areas.'.$code, $locale), 'groups' => $this->strings($row['groups'] ?? [])];
        }

        $tables = [];

        foreach ($this->rows($t['tables'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $tables[] = [
                'code' => $code,
                'name' => $this->t($base.'.tables.'.$code, $locale),
                'area' => $this->str($row['area'] ?? ''),
                'count' => $row['count'] ?? 1,
                'min' => $row['min'] ?? 1,
                'max' => $row['max'] ?? 2,
                'chain' => ($row['chain'] ?? false) === true,
                'groups' => $this->strings($row['groups'] ?? []),
            ];
        }

        $shifts = [];

        foreach ($this->rows($t['shifts'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $shifts[] = [
                'code' => $code,
                'name' => $this->t($base.'.shifts.'.$code, $locale),
                'days' => is_array($row['days'] ?? null) ? array_values($row['days']) : [],
                'starts' => $this->str($row['starts'] ?? ''),
                'last' => $this->str($row['last'] ?? ''),
                'ends' => $this->str($row['ends'] ?? ''),
                'groups' => $this->strings($row['groups'] ?? []),
            ];
        }

        return [
            'settings' => is_array($t['settings'] ?? null) ? $t['settings'] : [],
            'dwell' => is_array($t['dwell'] ?? null) ? array_values($t['dwell']) : [],
            'areas' => $areas,
            'tables' => $tables,
            'shifts' => $shifts,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function services(array $raw, string $base, string $locale): array
    {
        $out = [];

        foreach ($this->rows($raw['services'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $aftercare = isset($row['aftercare']) ? $this->t($base.'.aftercare.'.$this->str($row['aftercare']), $locale) : null;
            $out[] = [
                'code' => $code,
                'group' => $this->str($row['group'] ?? ''),
                'name' => $this->t($base.'.services.'.$code, $locale),
                'duration' => $row['duration'] ?? null,
                'buffer_before' => $row['buffer_before'] ?? 0,
                'buffer_after' => $row['buffer_after'] ?? 0,
                'price' => $row['price'] ?? [],
                'deposit' => $row['deposit'] ?? null,
                'booking_mode' => $this->str($row['booking_mode'] ?? 'direct'),
                'aftercare' => $aftercare,
                'requires' => $this->strings($row['requires'] ?? []),
                'phases' => is_array($row['phases'] ?? null) ? array_values($row['phases']) : [],
                'group_capacity' => is_int($row['group_capacity'] ?? null) ? $row['group_capacity'] : null,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function resources(array $raw, string $base, string $locale): array
    {
        $out = [];

        foreach ($this->rows($raw['resources'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $out[] = [
                'code' => $code,
                'type' => $this->str($row['type'] ?? ''),
                'count' => $row['count'] ?? 1,
                'name' => $this->t($base.'.resources.'.$code, $locale, 'presets.common.resources.'.$code),
                'capabilities' => $this->strings($row['capabilities'] ?? []),
                'groups' => $this->strings($row['groups'] ?? []),
                'requires' => $this->strings($row['requires'] ?? []),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function packages(array $raw, string $base, string $locale): array
    {
        $out = [];

        foreach ($this->rows($raw['packages'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $out[] = [
                'code' => $code,
                'service' => $this->str($row['service'] ?? ''),
                'name' => $this->t($base.'.packages.'.$code, $locale),
                'sessions' => $row['sessions'] ?? null,
                'price' => $row['price'] ?? null,
                'validity_days' => $row['validity_days'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function messages(array $raw, string $base, string $locale): array
    {
        $out = [];

        foreach ($this->strings($raw['messages'] ?? []) as $code) {
            $specific = $base.'.messages.'.$code;
            $prefix = $this->has($specific.'.name', $locale) ? $specific : 'presets.common.messages.'.$code;
            $out[] = ['code' => $code, 'name' => $this->t($prefix.'.name', $locale), 'body' => $this->t($prefix.'.body', $locale)];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function tags(array $raw, string $base, string $locale): array
    {
        $out = [];

        foreach ($this->rows($raw['tags'] ?? []) as $row) {
            $code = $this->str($row['code'] ?? '');
            $out[] = ['code' => $code, 'name' => $this->t($base.'.tags.'.$code, $locale, 'presets.common.tags.'.$code), 'color' => $this->str($row['color'] ?? 'gray')];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, array<string, mixed>>
     */
    private function forms(array $raw, string $base, string $locale): array
    {
        $forms = [];

        foreach (is_array($raw['forms'] ?? null) ? $raw['forms'] : [] as $formKey => $form) {
            if (! is_string($formKey) || ! is_array($form)) {
                continue;
            }

            $fields = [];

            foreach ($this->rows($form['fields'] ?? []) as $field) {
                $code = $this->str($field['code'] ?? '');
                $options = [];

                foreach ($this->strings($field['options'] ?? []) as $option) {
                    $options[] = ['code' => $option, 'label' => $this->t($base.'.options.'.$option, $locale, 'presets.common.options.'.$option)];
                }

                $fields[] = [
                    'code' => $code,
                    'label' => $this->t($base.'.fields.'.$code, $locale, 'presets.common.fields.'.$code),
                    'type' => $this->str($field['type'] ?? 'text'),
                    'required' => ($field['required'] ?? false) === true,
                    'health' => ($field['health'] ?? false) === true,
                    'scope' => isset($field['scope']) ? $this->str($field['scope']) : null,
                    'options' => $options,
                    'requires' => $this->strings($field['requires'] ?? []),
                ];
            }

            $forms[$formKey] = ['title' => $this->t('presets.common.forms.'.$formKey, $locale), 'fields' => $fields];
        }

        return $forms;
    }

    private function has(string $key, string $locale): bool
    {
        return $this->translator->has($key, $locale, false);
    }

    private function t(string $key, string $locale, ?string $fallbackKey = null): string
    {
        foreach (array_filter([$key, $fallbackKey]) as $candidate) {
            if ($this->has($candidate, $locale)) {
                $value = $this->translator->get($candidate, [], $locale);

                return is_string($value) ? $value : $candidate;
            }
        }

        return $key;
    }

    private function str(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $value): array
    {
        return PresetArr::rows($value);
    }
}
