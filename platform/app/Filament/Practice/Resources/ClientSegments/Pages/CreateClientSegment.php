<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments\Pages;

use App\Filament\Practice\Resources\ClientSegments\ClientSegmentResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateClientSegment extends CreateRecord
{
    protected static string $resource = ClientSegmentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();
        $data['created_by_user_id'] = auth()->id();
        $data['rules'] = self::cleanRules($data['rules'] ?? []);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function cleanRules(mixed $rules): array
    {
        if (! is_array($rules)) {
            return [];
        }

        $clean = [];

        foreach ($rules as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $clean[(string) $key] = $value;
            }
        }

        return $clean;
    }
}
