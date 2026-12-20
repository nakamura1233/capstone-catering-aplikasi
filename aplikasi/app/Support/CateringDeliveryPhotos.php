<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CateringDeliveryPhotos
{
    private const MIME_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public const RULES = ['required_with:received_packages', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=8192,max_height=8192'];

    /** @param Closure(?string): void $record */
    public static function record(?UploadedFile $photo, Closure $record): void
    {
        $path = $photo?->store('catering-delivery-photos', ['disk' => 'local', 'visibility' => 'private']);
        if ($path === false) {
            throw ValidationException::withMessages(['delivery_photo' => 'Foto tidak dapat disimpan. Coba lagi.']);
        }
        try {
            $record($path);
        } catch (Throwable $error) {
            // Jika pencatatan ditolak, jangan tinggalkan salinan foto tanpa transaksi.
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    public static function exists(?string $path): bool
    {
        return $path !== null && str_starts_with($path, 'catering-delivery-photos/')
            && isset(self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))])
            && Storage::disk('local')->exists($path);
    }

    public static function response(?string $path): StreamedResponse
    {
        abort_unless(self::exists($path), 404);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $disk = Storage::disk('local');

        return $disk->response($path, 'bukti-pengantaran.'.$ext, [
            'Content-Type' => self::MIME_TYPES[$ext],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
