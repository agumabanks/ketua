<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Authenticated encryption at rest, compatible with unmigrated messages.
 * The server can decrypt this data; this is deliberately not labelled E2EE.
 */
class EncryptedChatText implements CastsAttributes
{
    public const PREFIX = 'ketua:encrypted:v1:';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::decrypt($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::encrypt($value);
    }

    public static function encrypt(?string $value): ?string
    {
        return $value === null ? null : self::PREFIX.Crypt::encryptString($value);
    }

    public static function decrypt(?string $value): ?string
    {
        if ($value === null || !str_starts_with($value, self::PREFIX)) return $value;
        // Authentication failures must fail closed, never display corrupted
        // ciphertext as if it were the original message.
        return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
    }
}
