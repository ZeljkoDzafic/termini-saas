<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Models\Document;
use Carbon\CarbonImmutable;

/**
 * T207 — kratkotrajni signed URL za download, isti potpisni mehanizam kao
 * PresignedUploadUrlIssuer (vidi komentar tamo za obrazlozenje neovisnosti od flysystem
 * temporaryUrl()-a).
 *
 * AGENTS.md pravilo 7 / ARCHITECTURE.md: "signed URL se nikad ne loguje." Ova klasa ne logira
 * nista sama; POZIVALAC ne smije proslijediti povratnu vrijednost ovog metoda u logger (vidi
 * negativni test tests/Feature/Documents/DocumentUploadTest.php).
 */
final class SignedDownloadUrlIssuer
{
    private const int TTL_SECONDS = 300;

    public function __construct(private readonly string $disk = 's3') {}

    /**
     * @return array{url: string, expires_at: CarbonImmutable}
     */
    public function issue(Document $document): array
    {
        $expiresAt = CarbonImmutable::now()->addSeconds(self::TTL_SECONDS);
        $expires = $expiresAt->getTimestamp();
        // config() vraca mixed po Laravel-ovom stubu; app.key i filesystems.disks.*.url su uvijek
        // string konfiguracione vrijednosti (drugi argument je string default).
        // @phpstan-ignore-next-line cast.string
        $signature = hash_hmac('sha256', $document->object_key.'|'.$expires, (string) config('app.key'));
        // @phpstan-ignore-next-line cast.string
        $base = rtrim((string) config('filesystems.disks.'.$this->disk.'.url', 'https://storage.local'), '/');

        $url = sprintf('%s/%s?expires=%d&signature=%s', $base, $document->object_key, $expires, $signature);

        return ['url' => $url, 'expires_at' => $expiresAt];
    }
}
