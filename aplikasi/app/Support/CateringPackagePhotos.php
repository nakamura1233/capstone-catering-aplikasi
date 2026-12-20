<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CateringPackagePhotos
{
    public const RULES = ['bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=8192,max_height=8192'];

    private const DIRECTORY = 'catering-package-photos';

    private const MIME_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /** @template T @param Closure(?string): T $callback @return T */
    public static function record(?UploadedFile $photo, Closure $callback): mixed
    {
        $path = $photo?->store(self::DIRECTORY, ['disk' => 'local', 'visibility' => 'private']);
        if ($path === false) {
            throw ValidationException::withMessages(['package_photo' => 'Foto paket tidak dapat disimpan. Coba lagi.']);
        }

        try {
            return $callback($path);
        } catch (Throwable $error) {
            self::delete($path);

            throw $error;
        }
    }

    public static function delete(?string $path): void
    {
        if (self::validPath($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public static function response(?string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless(self::validPath($path) && $disk->exists($path), 404);
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $disk->response($path, 'foto-paket.'.$extension, [
            'Content-Type' => self::MIME_TYPES[$extension],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private static function validPath(?string $path): bool
    {
        return $path !== null && (bool) preg_match('~\A'.self::DIRECTORY.'/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)\z~', $path);
    }
}
