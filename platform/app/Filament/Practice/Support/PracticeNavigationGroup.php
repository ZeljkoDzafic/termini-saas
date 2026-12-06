<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use Filament\Navigation\NavigationGroup;
use Filament\Support\Contracts\HasLabel;

/**
 * Navigacione grupe Practice panela, redom kojim se pojavljuju u meniju.
 *
 * Enum (a ne string) jer Filament labelu grupe tada racuna po requestu preko getLabel(), pa
 * prati jezik korisnika. String u `$navigationGroup` bi se izracunao jednom pri boot-u, prije
 * SetUiLocale middleware-a (spec 002, plan.md § Prevodi).
 */
enum PracticeNavigationGroup: string implements HasLabel
{
    case Schedule = 'schedule';
    case Patients = 'patients';
    case Billing = 'billing';
    case Team = 'team';
    case Practice = 'practice';

    public function getLabel(): string
    {
        return PracticeLang::t('practice.nav.'.$this->value);
    }

    /**
     * Grupe za PracticePanelProvider::navigationGroups(), kljucevane imenom case-a (tako ih
     * Filament NavigationManager uparuje sa `$navigationGroup` resursa).
     *
     * NE `->navigationGroups(self::class)`: Filament tada zove NavigationGroup::fromEnum(), koji
     * labelu racuna ODMAH, pri boot-u panela, prije SetUiLocale — meni bi ostao na osnovnom
     * jeziku za sve korisnike. Closure se evaluira pri renderu, u jeziku korisnika.
     *
     * @return array<string, NavigationGroup>
     */
    public static function navigationGroups(): array
    {
        $groups = [];

        foreach (self::cases() as $case) {
            $groups[$case->name] = NavigationGroup::make()->label(fn (): string => $case->getLabel());
        }

        return $groups;
    }
}
