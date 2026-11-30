<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Respons berkas privat yang dibuka di tab (FileController, lampiran chat tamu, lampiran RFQ lewat token).
 * Selalu `X-Content-Type-Options: nosniff` (browser tidak menebak tipe lain dari isi berkas unggahan) dan
 * `Content-Disposition` dibangun lewat HeaderUtils: nama asli dari klien dibersihkan dari karakter kontrol dan
 * pemisah path, nama ASCII cadangan untuk `filename=`, nama UTF-8 lewat `filename*=`.
 */
class PrivateFileResponse
{
    public static function inline(Media $media): BinaryFileResponse
    {
        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($media->path), 404);

        $response = response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', self::disposition('inline', (string) $media->original_name));

        return $response;
    }

    public static function disposition(string $type, string $name): string
    {
        if (! mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        }
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name));
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file';
        }
        $fallback = (string) preg_replace('/[^\x20-\x7E]|[%"\\\\\/]/u', '_', $name);

        return HeaderUtils::makeDisposition($type, $name, $fallback);
    }
}
