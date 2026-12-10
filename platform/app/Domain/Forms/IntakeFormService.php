<?php

declare(strict_types=1);

namespace App\Domain\Forms;

use App\Models\PresetForm;
use Illuminate\Validation\Rules\In;

/**
 * Generička forma prvog dolaska (spec 004 X15 / spec 005 O01). Forma dolazi iz `preset_forms`
 * (obrazac `intake` koji je preset postavio biznisu); bez njega vazi neutralna forma bez ijednog
 * zdravstvenog pitanja. Zdravstvena polja postoje samo u presetima physio, massage_spa i tattoo
 * (PresetValidator) i opciona su, uz saglasnost opsega `health`.
 *
 * Poziva se unutar tenant konteksta (PresetForm je tenant tabela).
 *
 * @phpstan-type Field array{code: string, label: string, type: string, required: bool, health: bool, scope: ?string, options: list<array{code: string, label: string}>}
 * @phpstan-type Definition array{key: string, title: string, fields: list<Field>}
 */
final class IntakeFormService
{
    public const string FORM_KEY = 'intake';

    /**
     * @return Definition
     */
    public function definition(string $locale): array
    {
        $form = PresetForm::query()->where('form_key', self::FORM_KEY)->orderByDesc('created_at')->first();
        $raw = $form instanceof PresetForm ? $form->definition : [];
        $fields = [];

        foreach (is_array($raw['fields'] ?? null) ? $raw['fields'] : [] as $field) {
            if (is_array($field) && ($normalized = self::field($field)) !== null) {
                $fields[] = $normalized;
            }
        }

        if ($fields === []) {
            $fields = [
                ['code' => 'visit_reason', 'label' => (string) __('intake_forms.visit_reason', [], $locale), 'type' => 'text', 'required' => false, 'health' => false, 'scope' => null, 'options' => []],
                ['code' => 'notes', 'label' => (string) __('intake_forms.notes', [], $locale), 'type' => 'longtext', 'required' => false, 'health' => false, 'scope' => null, 'options' => []],
            ];
        }

        $title = is_string($raw['title'] ?? null) && $raw['title'] !== '' ? $raw['title'] : (string) __('intake_forms.title', [], $locale);

        return ['key' => self::FORM_KEY, 'title' => $title, 'fields' => $fields];
    }

    /**
     * Laravel pravila validacije za `answers.<code>` i `consents.<code>`.
     *
     * @param  Definition  $definition
     * @return array<string, list<string|In>>
     */
    public static function rules(array $definition): array
    {
        $rules = [];

        foreach ($definition['fields'] as $field) {
            $key = ($field['type'] === 'consent' ? 'consents.' : 'answers.').$field['code'];
            $required = $field['required'] ? 'required' : 'nullable';

            $rules[$key] = match ($field['type']) {
                'longtext' => [$required, 'string', 'max:1000'],
                'bool', 'consent' => [$field['required'] ? 'accepted' : 'nullable', 'boolean'],
                'choice' => [$required, 'string', 'in:'.implode(',', array_column($field['options'], 'code'))],
                default => [$required, 'string', 'max:200'],
            };
        }

        return $rules;
    }

    /**
     * Snapshot odgovora za pohranu (labele u trenutku popunjavanja, da kasnija izmjena preseta ne mijenja zapis).
     *
     * @param  Definition  $definition
     * @param  array<string, mixed>  $answers
     * @return array{v: int, form_key: string, fields: list<array{code: string, label: string, type: string, health: bool}>, answers: array<string, string|bool>}
     */
    public static function snapshot(array $definition, array $answers): array
    {
        $fields = [];
        $values = [];

        foreach ($definition['fields'] as $field) {
            if ($field['type'] === 'consent') {
                continue;
            }

            $value = $answers[$field['code']] ?? null;

            if ($field['type'] === 'bool') {
                $values[$field['code']] = $value === true || $value === '1' || $value === 1;
            } elseif (is_string($value) && trim($value) !== '') {
                $values[$field['code']] = trim($value);
            } else {
                continue;
            }

            $fields[] = ['code' => $field['code'], 'label' => $field['label'], 'type' => $field['type'], 'health' => $field['health']];
        }

        return ['v' => 2, 'form_key' => $definition['key'], 'fields' => $fields, 'answers' => $values];
    }

    /**
     * @param  array<array-key, mixed>  $f
     * @return Field|null
     */
    private static function field(array $f): ?array
    {
        $code = $f['code'] ?? null;
        $label = $f['label'] ?? null;

        if (! is_string($code) || ! is_string($label) || $code === '') {
            return null;
        }

        $options = [];

        foreach (is_array($f['options'] ?? null) ? $f['options'] : [] as $option) {
            if (is_array($option) && is_string($option['code'] ?? null) && is_string($option['label'] ?? null)) {
                $options[] = ['code' => $option['code'], 'label' => $option['label']];
            }
        }

        $type = is_string($f['type'] ?? null) ? $f['type'] : 'text';

        // `file` (upload referenci) jezgro ne podrzava: polje se ne prikazuje.
        if (! in_array($type, ['text', 'longtext', 'bool', 'choice', 'consent'], true)) {
            return null;
        }

        return [
            'code' => $code,
            'label' => $label,
            'type' => $type,
            'required' => ($f['required'] ?? false) === true,
            'health' => ($f['health'] ?? false) === true,
            'scope' => is_string($f['scope'] ?? null) ? $f['scope'] : null,
            'options' => $options,
        ];
    }
}
