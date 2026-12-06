<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Coding;

/**
 * Sifarnik MKB-10 (ICD-10) za stomatologiju: poglavlje K00-K14 (bolesti usne duplje, pljuvacnih
 * zlijezda i vilica) i S02.5 (fraktura zuba). Nazivi na bosanskom (isti za srpski i hrvatski
 * latinicom; cirilica se dobija transliteracijom) i engleskom. Sifra je univerzalna, pa je za
 * zbirne izvjestaje jezik naziva nebitan.
 */
final class Mkb10Dental
{
    /** @var array<string, array{0: string, 1: string}> sifra => [bs, en] */
    public const array CODES = [
        'K00.0' => ['Anodoncija (nedostatak zuba)', 'Anodontia'],
        'K00.6' => ['Poremećaji nicanja zuba', 'Disturbances in tooth eruption'],
        'K01.1' => ['Impaktirani zub', 'Impacted tooth'],
        'K02.0' => ['Karijes ograničen na gleđ', 'Caries limited to enamel'],
        'K02.1' => ['Karijes dentina', 'Caries of dentine'],
        'K02.2' => ['Karijes cementa', 'Caries of cementum'],
        'K02.3' => ['Zaustavljeni karijes', 'Arrested dental caries'],
        'K02.9' => ['Karijes zuba, nespecificiran', 'Dental caries, unspecified'],
        'K03.0' => ['Prekomjerno trošenje zuba (atricija)', 'Excessive attrition of teeth'],
        'K03.1' => ['Abrazija zuba', 'Abrasion of teeth'],
        'K03.2' => ['Erozija zuba', 'Erosion of teeth'],
        'K03.6' => ['Naslage na zubima (kamenac)', 'Deposits on teeth (calculus)'],
        'K03.7' => ['Promjene boje tvrdih tkiva zuba nakon nicanja', 'Posteruptive colour changes of dental hard tissues'],
        'K04.0' => ['Pulpitis', 'Pulpitis'],
        'K04.1' => ['Nekroza pulpe', 'Necrosis of pulp'],
        'K04.4' => ['Akutni apikalni periodontitis pulpnog porijekla', 'Acute apical periodontitis of pulpal origin'],
        'K04.5' => ['Hronični apikalni periodontitis', 'Chronic apical periodontitis'],
        'K04.6' => ['Periapikalni apsces sa fistulom', 'Periapical abscess with sinus'],
        'K04.7' => ['Periapikalni apsces bez fistule', 'Periapical abscess without sinus'],
        'K04.8' => ['Radikularna cista', 'Radicular cyst'],
        'K05.0' => ['Akutni gingivitis', 'Acute gingivitis'],
        'K05.1' => ['Hronični gingivitis', 'Chronic gingivitis'],
        'K05.2' => ['Akutni periodontitis', 'Acute periodontitis'],
        'K05.3' => ['Hronični periodontitis', 'Chronic periodontitis'],
        'K05.4' => ['Periodontoza', 'Periodontosis'],
        'K06.0' => ['Povlačenje desni (recesija)', 'Gingival recession'],
        'K06.1' => ['Hiperplazija gingive', 'Gingival enlargement'],
        'K07.2' => ['Anomalije odnosa zubnih lukova (malokluzija)', 'Anomalies of dental arch relationship'],
        'K07.3' => ['Anomalije položaja zuba', 'Anomalies of tooth position'],
        'K07.6' => ['Poremećaji temporomandibularnog zgloba', 'Temporomandibular joint disorders'],
        'K08.1' => ['Gubitak zuba zbog nesreće, vađenja ili bolesti periodoncija', 'Loss of teeth due to accident, extraction or local periodontal disease'],
        'K08.3' => ['Zaostali korijen zuba', 'Retained dental root'],
        'K08.8' => ['Zubobolja, nespecificirana', 'Toothache NOS'],
        'K09.0' => ['Razvojne odontogene ciste', 'Developmental odontogenic cysts'],
        'K10.3' => ['Alveolitis vilice (suha alveola)', 'Alveolitis of jaws (dry socket)'],
        'K12.0' => ['Recidivirajuće aftozne ulceracije', 'Recurrent oral aphthae'],
        'K12.2' => ['Celulitis i apsces usta', 'Cellulitis and abscess of mouth'],
        'K13.0' => ['Bolesti usana (heilitis)', 'Diseases of lips'],
        'K14.0' => ['Glositis', 'Glossitis'],
        'S02.5' => ['Fraktura zuba', 'Fracture of tooth'],
    ];

    /**
     * @return array<string, string> sifra => "K02.1 · naziv" za izbor u formi
     */
    public static function options(): array
    {
        $options = [];

        foreach (array_keys(self::CODES) as $code) {
            $options[$code] = $code.' · '.self::label($code);
        }

        return $options;
    }

    public static function label(string $code): string
    {
        $names = self::CODES[$code] ?? null;

        if ($names === null) {
            return $code;
        }

        return match (app()->getLocale()) {
            'en' => $names[1],
            'sr-Cyrl' => self::cyrillic($names[0]),
            default => $names[0],
        };
    }

    private static function cyrillic(string $latin): string
    {
        $text = str_replace(['dž', 'Dž', 'lj', 'Lj', 'nj', 'Nj'], ['џ', 'Џ', 'љ', 'Љ', 'њ', 'Њ'], $latin);

        return strtr($text, [
            'a' => 'а', 'b' => 'б', 'c' => 'ц', 'č' => 'ч', 'ć' => 'ћ', 'd' => 'д', 'đ' => 'ђ', 'e' => 'е', 'f' => 'ф', 'g' => 'г', 'h' => 'х', 'i' => 'и', 'j' => 'ј', 'k' => 'к', 'l' => 'л', 'm' => 'м', 'n' => 'н', 'o' => 'о', 'p' => 'п', 'r' => 'р', 's' => 'с', 'š' => 'ш', 't' => 'т', 'u' => 'у', 'v' => 'в', 'z' => 'з', 'ž' => 'ж',
            'A' => 'А', 'B' => 'Б', 'C' => 'Ц', 'Č' => 'Ч', 'Ć' => 'Ћ', 'D' => 'Д', 'Đ' => 'Ђ', 'E' => 'Е', 'F' => 'Ф', 'G' => 'Г', 'H' => 'Х', 'I' => 'И', 'J' => 'Ј', 'K' => 'К', 'L' => 'Л', 'M' => 'М', 'N' => 'Н', 'O' => 'О', 'P' => 'П', 'R' => 'Р', 'S' => 'С', 'Š' => 'Ш', 'T' => 'Т', 'U' => 'У', 'V' => 'В', 'Z' => 'З', 'Ž' => 'Ж',
        ]);
    }
}
