<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class CateringLoginIdentity
{
    public static function input(Request $request): mixed
    {
        // Klien formulir lama masih mengirim kolom email.
        return $request->input('identifier', $request->input('email'));
    }

    public static function credentials(mixed $value): array
    {
        if (! is_string($value) || strlen($value) > 254) {
            return [];
        }

        $value = trim($value);
        if (str_contains($value, '@')) {
            return ['email' => Str::lower($value)];
        }

        $phone = self::phone($value);

        return $phone === null ? [] : ['phone' => $phone];
    }

    public static function phone(string $value): ?string
    {
        if (strlen($value) > 32 || ! preg_match('/\A\+?[0-9][0-9 -]*\z/', trim($value))) {
            return null;
        }

        $digits = str_replace([' ', '-'], '', trim($value));
        $digits = preg_replace('/\A\+?62/', '0', $digits);

        return preg_match('/\A08[0-9]{7,13}\z/', $digits) ? $digits : null;
    }
}
