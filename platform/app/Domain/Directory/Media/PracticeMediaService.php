<?php

declare(strict_types=1);

namespace App\Domain\Directory\Media;

use App\Models\Location;
use App\Models\PracticeMedia;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use GdImage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Slike javnog profila ordinacije. Svaka slika se na serveru:
 *  - provjeri (stvarno JPEG/PNG, do 10 MB),
 *  - dekodira i PONOVO KODIRA kroz GD (ostaju samo pikseli: bez EXIF lokacije, bez prikacenog
 *    sadrzaja),
 *  - smanji na mjeru za svoju namjenu (logo 512, portret 800, galerija 1600, naslovna 2000).
 * Logo, naslovna i portret su jedinstveni: nova slika zamjenjuje staru.
 */
final class PracticeMediaService
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** Granica piksela prije dekodiranja (decompression bomb), isto kao PatientPhotoService. */
    public const int MAX_PIXELS = 50_000_000;

    public const int MAX_GALLERY = 12;

    /** @var array<string, int> */
    private const array MAX_SIDE = ['logo' => 512, 'portrait' => 800, 'team' => 800, 'gallery' => 1600, 'cover' => 2000];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Location $location, string $kind, string $path, ?string $providerId = null, ?string $teamMemberId = null, ?string $caption = null): PracticeMedia
    {
        if (! array_key_exists($kind, self::MAX_SIDE)) {
            throw new InvalidArgumentException('Nepoznata vrsta slike.');
        }

        $info = @getimagesize($path);
        $size = @filesize($path);

        if (! is_array($info) || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true) || $size === false || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Dozvoljene su JPEG i PNG slike do 10 MB.');
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Slika ima previse piksela.');
        }

        if ($kind === 'gallery' && PracticeMedia::query()->where('location_id', $location->id)->where('kind', 'gallery')->count() >= self::MAX_GALLERY) {
            throw new InvalidArgumentException('Galerija ima najvise '.self::MAX_GALLERY.' slika.');
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source instanceof GdImage) {
            throw new InvalidArgumentException('Fajl nije ispravna slika.');
        }

        [$image, $width, $height] = $this->resize($source, self::MAX_SIDE[$kind]);
        $png = $kind === 'logo' && $info['mime'] === 'image/png';

        ob_start();
        $png ? imagepng($image, null, 6) : imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $key = sprintf('organizations/%s/public/%s.%s', $location->organization_id, Str::uuid(), $png ? 'png' : 'jpg');
        Storage::disk('s3')->put($key, $bytes);

        if (in_array($kind, ['logo', 'cover', 'portrait', 'team'], true)) {
            $previous = PracticeMedia::query()
                ->where('organization_id', $location->organization_id)
                ->where('kind', $kind)
                ->when($kind === 'portrait', fn ($q) => $q->where('provider_id', $providerId))
                ->when($kind === 'team', fn ($q) => $q->where('team_member_id', $teamMemberId))
                ->when(in_array($kind, ['logo', 'cover'], true), fn ($q) => $q->where('location_id', $location->id))
                ->get();

            foreach ($previous as $old) {
                $this->delete($old, audit: false);
            }
        }

        $media = PracticeMedia::create([
            'organization_id' => $location->organization_id,
            'location_id' => $location->id,
            'kind' => $kind,
            'provider_id' => $providerId,
            'team_member_id' => $teamMemberId,
            'object_key' => $key,
            'mime_type' => $png ? 'image/png' : 'image/jpeg',
            'width' => $width,
            'height' => $height,
            'caption' => $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 160) : null,
            'sort' => self::nextSort(PracticeMedia::query()->where('location_id', $location->id)->where('kind', $kind)->max('sort')),
        ]);

        $this->record('practice_media.uploaded', $media);

        return $media;
    }

    public function delete(PracticeMedia $media, bool $audit = true): void
    {
        Storage::disk('s3')->delete($media->object_key);
        $media->delete();

        if ($audit) {
            $this->record('practice_media.deleted', $media);
        }
    }

    public static function nextSort(mixed $max): int
    {
        return (is_numeric($max) ? (int) $max : 0) + 1;
    }

    /**
     * @return array{0: GdImage, 1: int, 2: int}
     */
    private function resize(GdImage $source, int $maxSide): array
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($nw, $nh);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($source);

        return [$target, $nw, $nh];
    }

    private function record(string $action, PracticeMedia $media): void
    {
        $actor = Auth::id();

        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'practice_media',
            resourceId: $media->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['kind' => $media->kind],
            actorUserId: is_string($actor) ? $actor : null,
            actingOrganizationId: $media->organization_id,
        ));
    }
}
