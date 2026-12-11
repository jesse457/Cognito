<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Stores PDF documents uploaded to a classroom.
 *
 * Uploads are deduplicated by checksum and stored on the media disk. The same service is used when the instructor shows a file on the board and when the instructor attaches a file to a session for students to download.
 */
final class ClassMaterials
{
    /** Returns the existing document if the same file was already uploaded to this classroom. Otherwise, stores the file and returns the new document. */
    public function storeIfNew(UploadedFile $file, Classroom $classroom, ?User $uploader): ?ClassDocument
    {
        return $this->findByChecksum($file, $classroom) ?? $this->store($file, $classroom, $uploader);
    }

    /** Stores an uploaded PDF on the media disk and creates a document record in the database. Returns null if storing the file fails. */
    public function store(UploadedFile $file, Classroom $classroom, ?User $uploader): ?ClassDocument
    {
        $path = $file->storeAs(
            'boards/'.$classroom->getKey(),
            'document-'.Str::uuid().'.pdf',
            [
                'disk' => MediaDisk::name(),
                'ContentType' => 'application/pdf',
                'CacheControl' => 'private, max-age=2592000, immutable',
            ],
        );

        if ($path === false) {
            return null;
        }

        return $classroom->documents()->create([
            'uploaded_by' => $uploader?->getKey(),
            'name' => $this->documentName($file),
            'path' => $path,
            'disk' => MediaDisk::name(),
            'pages' => 1,
            'size' => max(0, (int) $file->getSize()),
            'checksum' => $this->fileChecksum($file),
        ]);
    }

    /** Deletes a classroom document file from the media disk and deletes the document record from the database. */
    public function delete(ClassDocument $document): void
    {
        MediaDisk::of($document->disk)->delete($document->path);

        $document->delete();
    }

    /** Returns an identical document already stored for this classroom if its file still exists on disk. Otherwise, returns null. */
    public function findByChecksum(UploadedFile $file, Classroom $classroom): ?ClassDocument
    {
        $checksum = $this->fileChecksum($file);

        if ($checksum === null) {
            return null;
        }

        $document = $classroom->documents()->where('checksum', $checksum)->first();

        if ($document === null || ! MediaDisk::of($document->disk)->exists($document->path)) {
            return null;
        }

        return $document;
    }

    /** Returns the SHA-256 checksum of an uploaded file, or null if the checksum cannot be read. */
    private function fileChecksum(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return null;
        }

        $checksum = hash_file('sha256', $path);

        return is_string($checksum) ? $checksum : null;
    }

    /** Returns the display name for an uploaded document, limited to 240 characters. */
    private function documentName(UploadedFile $file): string
    {
        $name = basename($file->getClientOriginalName());

        return mb_substr($name === '' ? 'Document.pdf' : $name, 0, 240);
    }
}
