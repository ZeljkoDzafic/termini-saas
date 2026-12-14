<?php

namespace App\Support\MailRotation;

/** Maps a transport failure to a breaker policy. Looks only at the code and generic wording. */
final class ErrorClassifier
{
    /** @return 'auth'|'quota'|'rejected'|'transient' */
    public static function kind(\Throwable $e): string
    {
        $code = (int) (self::code($e) ?? 0);
        $text = strtolower($e->getMessage());

        if (in_array($code, [530, 534, 535], true) || str_contains($text, 'authenticat') || str_contains($text, 'unauthorized')) {
            return 'auth';
        }
        if (in_array($code, [429, 450, 452, 454], true)
            || preg_match('/(quota|rate.?limit|too many|limit exceeded|daily limit|sending limit)/', $text)) {
            return 'quota';
        }
        if ($code >= 550 && $code <= 554) {
            return 'rejected';
        }

        return 'transient';
    }

    public static function code(\Throwable $e): ?string
    {
        if ($e->getCode() > 0) {
            return (string) $e->getCode();
        }

        return preg_match('/\(code[: ]+(\d{3})\)|code "?(\d{3})"?/i', $e->getMessage(), $m)
            ? ($m[1] !== '' ? $m[1] : $m[2]) : null;
    }
}
