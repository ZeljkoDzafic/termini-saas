<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use RuntimeException;

final class PresetException extends RuntimeException
{
    public const string UNKNOWN = 'unknown_preset';

    public const string DISABLED = 'preset_disabled';

    public const string INVALID = 'invalid_preset';

    public const string TENANT = 'no_tenant';

    public const string DUPLICATE = 'duplicate_key';

    /**
     * @param  list<string>  $errors
     */
    private function __construct(public readonly string $reason, public readonly array $errors = [])
    {
        parent::__construct($reason.($errors !== [] ? ': '.implode('; ', array_slice($errors, 0, 5)) : ''));
    }

    /**
     * @param  list<string>  $errors
     */
    public static function because(string $reason, array $errors = []): self
    {
        return new self($reason, $errors);
    }
}
