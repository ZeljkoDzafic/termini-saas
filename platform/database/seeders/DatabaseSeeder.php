<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::query()->firstOrCreate(
            ['slug' => 'salon-demo'],
            [
                'name' => 'Salon Demo',
                'type' => 'salon',
                'timezone' => 'Europe/Sarajevo',
                'status' => 'active',
                'settings' => ['currency' => 'BAM'],
                'booking_min_notice_minutes' => 60,
                'booking_max_advance_days' => 60,
                'cancel_min_notice_minutes' => 120,
            ]
        );

        $user = User::query()->firstOrCreate(
            ['email' => 'owner@example.com'],
            [
                'name' => 'Owner Demo',
                'password' => Hash::make('password'),
                'current_organization_id' => $org->id,
                'role' => 'owner',
            ]
        );
        $user->update(['current_organization_id' => $org->id, 'role' => 'owner']);
        $org->users()->syncWithoutDetaching([$user->id => ['role' => 'owner', 'status' => 'active']]);

        $location = Location::query()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Centar'],
            [
                'address' => 'Zmaja od Bosne 1',
                'city' => 'Sarajevo',
                'country_code' => 'BA',
                'timezone' => 'Europe/Sarajevo',
                'phone' => '+38761111222',
                'email' => 'salon@example.com',
                'is_public' => true,
            ]
        );

        foreach ([1, 2, 3, 4, 5, 6] as $dow) {
            LocationOpeningHour::query()->firstOrCreate([
                'organization_id' => $org->id, 'location_id' => $location->id, 'day_of_week' => $dow,
                'opens_at' => '09:00', 'closes_at' => '17:00',
            ]);
        }

        $services = collect([
            ['name' => 'Šišanje', 'category' => 'Frizer', 'duration_minutes' => 30, 'price_cents' => 2500],
            ['name' => 'Feniranje', 'category' => 'Frizer', 'duration_minutes' => 45, 'price_cents' => 3000],
            ['name' => 'Manikir', 'category' => 'Nokti', 'duration_minutes' => 60, 'price_cents' => 3500],
        ])->map(fn ($s) => Service::query()->firstOrCreate(
            ['organization_id' => $org->id, 'name' => $s['name']],
            $s + ['currency' => 'BAM', 'is_active' => true, 'is_public' => true]
        ));

        $staff = collect([
            ['display_name' => 'Amina', 'color' => '#f59e0b'],
            ['display_name' => 'Lejla', 'color' => '#10b981'],
        ])->map(fn ($s) => StaffProfile::query()->firstOrCreate(
            ['organization_id' => $org->id, 'display_name' => $s['display_name']],
            $s + ['is_active' => true, 'is_bookable' => true]
        ));

        foreach ($staff as $member) {
            $member->locations()->syncWithoutDetaching([$location->id => ['organization_id' => $org->id]]);
            foreach ($services as $service) {
                $member->services()->syncWithoutDetaching([$service->id => ['organization_id' => $org->id]]);
            }
            foreach ([1, 2, 3, 4, 5] as $dow) {
                StaffSchedule::query()->firstOrCreate([
                    'organization_id' => $org->id, 'staff_profile_id' => $member->id, 'location_id' => $location->id,
                    'day_of_week' => $dow, 'starts_at' => '09:00', 'ends_at' => '17:00',
                ]);
            }
        }

        Client::query()->firstOrCreate(
            ['organization_id' => $org->id, 'email' => 'klijent@example.com'],
            ['first_name' => 'Test', 'last_name' => 'Klijent', 'phone' => '+38761123456']
        );
    }
}
