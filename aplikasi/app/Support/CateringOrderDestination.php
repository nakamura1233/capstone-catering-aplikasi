<?php

namespace App\Support;

use Closure;

final class CateringOrderDestination
{
    public static function rules(bool $required = true): array
    {
        return [
            'delivery_address' => [$required ? 'required' : 'required_with:delivery_map_url,delivery_phone', 'nullable', 'string', 'max:250'],
            'delivery_map_url' => ['bail', $required ? 'required' : 'required_with:delivery_address,delivery_phone', 'nullable', 'string', 'max:2048', function (string $attribute, string $value, Closure $fail): void {
                if (! self::isMapsLink($value)) {
                    $fail('Tempel tautan pin dari menu Bagikan di Google Maps.');
                }
            }],
            'delivery_phone' => ['bail', $required ? 'required' : 'required_with:delivery_address,delivery_map_url', 'nullable', 'string', 'max:32', function (string $attribute, string $value, Closure $fail): void {
                if (CateringLoginIdentity::phone($value) === null) {
                    $fail('Masukkan nomor HP penerima yang diawali 08 atau +62.');
                }
            }],
        ];
    }

    public static function messages(): array
    {
        return [
            'delivery_address.required' => 'Isi alamat atau patokan pengantaran.',
            'delivery_address.max' => 'Alamat atau patokan maksimal 250 karakter.',
            'delivery_map_url.required' => 'Isi tautan pin Google Maps tujuan.',
            'delivery_phone.required' => 'Isi nomor HP penerima yang bisa ditelepon.',
        ];
    }

    public static function attributes(array $validated): array
    {
        if (! isset($validated['delivery_phone'])) {
            return [];
        }

        return [
            'delivery_address' => $validated['delivery_address'],
            'delivery_map_url' => $validated['delivery_map_url'],
            'delivery_phone' => CateringLoginIdentity::phone($validated['delivery_phone']),
        ];
    }

    private static function isMapsLink(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $path = $parts['path'] ?? '';

        return match (strtolower($parts['host'] ?? '')) {
            'maps.app.goo.gl' => (bool) preg_match('~\A/[A-Za-z0-9]+/?\z~', $path),
            'www.google.com', 'google.com', 'www.google.co.id', 'google.co.id' => $path === '/maps' || str_starts_with($path, '/maps/'),
            'maps.google.com', 'maps.google.co.id' => $path === '' || $path === '/' || $path === '/maps' || str_starts_with($path, '/maps/'),
            default => false,
        };
    }
}
