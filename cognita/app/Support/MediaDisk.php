<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves the disk used for uploaded media files.
 *
 * Uploaded files are stored on one configured media disk. Each database row records the disk on which its file was stored, so the file can still be found if the configured disk changes.
 */
class MediaDisk
{
    /** Returns the name of the disk to which new media files are written. */
    public static function name(): string
    {
        return (string) config('filesystems.media_disk', 's3');
    }

    /**
     * Returns the disk on which a particular file was stored. If no disk is given, the configured media disk is used.
     */
    public static function of(?string $disk): Filesystem
    {
        return Storage::disk($disk !== null && $disk !== '' ? $disk : self::name());
    }
}
