<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use RuntimeException;

/**
 * Minimalni ClamAV klijent (clamd INSTREAM preko TCP-a). Vraca true za cist fajl, false za
 * zarazen; baca RuntimeException kad skener nije dostupan ili odgovor nije prepoznat — tada
 * dokument OSTAJE `pending` (fail-closed: ne isporucuje se) i posao se ponavlja.
 */
class ClamAvScanner
{
    private const int CHUNK = 64 * 1024;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly int $timeoutSeconds = 30,
    ) {}

    public static function fromConfig(): self
    {
        $host = config('services.clamav.host');
        $port = config('services.clamav.port');
        $timeout = config('services.clamav.timeout');

        return new self(
            is_string($host) ? $host : 'clamav',
            is_numeric($port) ? (int) $port : 3310,
            is_numeric($timeout) ? (int) $timeout : 30,
        );
    }

    public function isClean(string $bytes): bool
    {
        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $error, $this->timeoutSeconds);

        if ($socket === false) {
            throw new RuntimeException('ClamAV nije dostupan.');
        }

        try {
            stream_set_timeout($socket, $this->timeoutSeconds);
            fwrite($socket, "zINSTREAM\0");

            foreach (str_split($bytes, self::CHUNK) as $chunk) {
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }

            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        if (str_ends_with($reply, 'OK')) {
            return true;
        }

        if (str_ends_with($reply, 'FOUND')) {
            return false;
        }

        throw new RuntimeException('Neocekivan odgovor ClamAV-a.');
    }
}
