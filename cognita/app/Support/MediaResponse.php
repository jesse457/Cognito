<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves stored media inline when a browser can display it safely.
 *
 * Only PDF documents and common raster image formats are rendered inline.
 * Every other file type is sent as an attachment with a generic content
 * type, so an uploaded document cannot run as a page in the app origin.
 */
class MediaResponse
{
    /** @var array<string, string> */
    private const PREVIEW_TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    /** @var list<string> */
    private const PREVIEW_MIMES = [
        'application/pdf',
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'image/avif',
    ];

    /**
     * Returns how the browser should preview a file, or null when it must be downloaded.
     *
     * @param  string|null  $mime  Stored MIME type of the file.
     * @param  string|null  $name  Original file name used to infer an older file's type.
     * @return 'image'|'pdf'|null
     */
    public static function previewKind(?string $mime, ?string $name): ?string
    {
        $preview = self::previewMime($mime, $name);

        if ($preview === null) {
            return null;
        }

        return $preview === 'application/pdf' ? 'pdf' : 'image';
    }

    /**
     * Returns the streamed response that serves one stored file.
     *
     * Previewable files are shown inline unless the request asks for a
     * download. Other file types are always downloaded.
     *
     * @param  Filesystem  $disk  Disk that holds the file.
     * @param  string  $path  Path to the file on the disk.
     * @param  string|null  $name  Original file name shown to the user.
     * @param  string|null  $mime  Stored MIME type of the file.
     * @param  bool  $download  Force an attachment response when true.
     * @return StreamedResponse Streamed response for the file.
     */
    public static function response(
        Filesystem $disk,
        string $path,
        ?string $name,
        ?string $mime,
        bool $download = false,
    ): StreamedResponse {
        abort_unless($disk->exists($path), 404);

        $filename = basename($name !== null && $name !== '' ? $name : $path);
        $preview = self::previewMime($mime, $filename);
        $inline = ! $download && $preview !== null;

        return $disk->response($path, $filename !== '' ? $filename : 'file', [
            'Content-Type' => $inline ? $preview : ($preview ?? 'application/octet-stream'),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    /** Returns the safe inline MIME type for a file, or null when it must be downloaded. */
    private static function previewMime(?string $mime, ?string $name): ?string
    {
        $normalized = strtolower(trim(explode(';', (string) $mime)[0]));

        if (in_array($normalized, self::PREVIEW_MIMES, true)) {
            return $normalized;
        }

        $extension = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));

        return self::PREVIEW_TYPES[$extension] ?? null;
    }
}
