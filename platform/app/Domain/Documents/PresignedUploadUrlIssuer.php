<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * T207 / spec.md US-05 acceptance: "upload ide direktno u object storage kroz kratkotrajni
 * signed URL" — aplikacija NIKAD ne prima file bajtove za upload, klijent salje direktno na
 * storage (plan.md "Dokumenti": "Privatni S3 bucket ... kratkotrajni signed URL").
 *
 * Potpis je HMAC nad (object_key|expires) koriscenjem APP_KEY — namjerno NEZAVISAN od
 * flysystem-ovog temporaryUploadUrl() (koji zahtijeva stvaran S3/MinIO endpoint i nije
 * simulativ preko Storage::fake()), pa je testabilan bez diranja pravog MinIO-a. Konkretan
 * storage gateway/middleware (van ovog agenta) provjerava potpis i istek prije nego prihvati PUT.
 */
final class PresignedUploadUrlIssuer
{
    private const int TTL_SECONDS = 300;

    public function __construct(private readonly string $disk = 's3') {}

    /**
     * @return array{object_key: string, url: string, expires_at: CarbonImmutable}
     */
    public function issue(
        string $organizationId,
        string $filename,
        string $mimeType,
        int $expectedSizeBytes,
    ): array {
        DocumentPolicy::assertAllowedType($mimeType);
        DocumentPolicy::assertAllowedSize($expectedSizeBytes);

        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $objectKey = sprintf(
            'organizations/%s/documents/%s%s',
            $organizationId,
            (string) Str::uuid(),
            $extension !== '' ? '.'.$extension : '',
        );

        $expiresAt = CarbonImmutable::now()->addSeconds(self::TTL_SECONDS);

        return [
            'object_key' => $objectKey,
            'url' => $this->sign($objectKey, $expiresAt),
            'expires_at' => $expiresAt,
        ];
    }

    private function sign(string $objectKey, CarbonImmutable $expiresAt): string
    {
        $expires = $expiresAt->getTimestamp();
        // config() vraca mixed po Laravel-ovom stubu; app.key i filesystems.disks.*.url su uvijek
        // string konfiguracione vrijednosti (drugi argument je string default).
        // @phpstan-ignore-next-line cast.string
        $signature = hash_hmac('sha256', $objectKey.'|'.$expires, (string) config('app.key'));
        // @phpstan-ignore-next-line cast.string
        $base = rtrim((string) config('filesystems.disks.'.$this->disk.'.url', 'https://storage.local'), '/');

        return sprintf('%s/%s?expires=%d&signature=%s', $base, $objectKey, $expires, $signature);
    }
}
