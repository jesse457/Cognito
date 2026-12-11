<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CourseMaterial;
use App\Models\Lesson;
use App\Support\LessonText;
use App\Support\MediaDisk;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Retrieves lesson material that matches a student's question.
 *
 * Lesson bodies are searched directly. Attached files are read as plain text when possible. Supported formats include text, Markdown, HTML, DOCX, PPTX and basic PDF text. File text is split into passages and ranked against the question and the recent conversation. Files that cannot be read are reported as metadata only, so the tutor can state that the file exists without using its contents.
 */
class LessonResources
{
    /**
     * Returns passages from the lesson and its attached files that match the question, together with material metadata. Attached file text is read from the media disk and cached. This method may read files and the cache.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{
     *     passages: list<array{source: string, text: string, kind: string}>,
     *     materials: list<array{id: int, title: string, kind: string, indexed: bool}>
     * }
     */
    public function retrieve(Lesson $lesson, string $question, array $history = []): array
    {
        $passages = $this->lessonPassages($lesson);
        $materials = [];
        $lesson->loadMissing('materials');

        foreach ($lesson->materials as $material) {
            $text = $this->materialText($material);
            $indexed = trim($text) !== '';

            $materials[] = [
                'id' => (int) $material->getKey(),
                'title' => $material->title,
                'kind' => $material->kind(),
                'indexed' => $indexed,
            ];

            if (! $indexed) {
                continue;
            }

            foreach ($this->chunks($text) as $chunk) {
                $passages[] = [
                    'source' => $material->title,
                    'text' => $chunk,
                    'kind' => 'resource',
                ];
            }
        }

        return [
            'passages' => $this->rank($passages, $this->query($question, $history), $history, $question),
            'materials' => $materials,
        ];
    }

    /**
     * Returns passages made from the lesson body text.
     *
     * @return list<array{source: string, text: string, kind: string}>
     */
    private function lessonPassages(Lesson $lesson): array
    {
        $content = LessonText::plain($lesson->content);

        if ($content === '') {
            return [];
        }

        return array_map(
            static fn (string $chunk): array => [
                'source' => $lesson->title,
                'text' => $chunk,
                'kind' => 'lesson',
            ],
            $this->chunks($content),
        );
    }

    /**
     * Ranks passages against the query and recent conversation and returns the highest ranked passages up to the configured limit. Passages already shown in the previous tutor answer are ranked lower when the student asks for another example.
     *
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @param  list<array{role: string, text: string}>  $history
     * @return list<array{source: string, text: string, kind: string}>
     */
    private function rank(array $passages, string $query, array $history, string $question): array
    {
        if ($passages === []) {
            return [];
        }

        $terms = LessonText::keywords($query, 20);
        $lastTutor = $this->lastTutorText($history);
        $avoidRepeat = preg_match('/\b(another|different|more|example|again)\b/i', $question) === 1;
        $scored = [];

        foreach ($passages as $index => $passage) {
            $text = mb_strtolower($passage['text']);
            $score = 0;

            foreach ($terms as $term) {
                if (str_contains($text, $term)) {
                    $score += 2;
                }
            }

            if ($terms === []) {
                $score += $passage['kind'] === 'lesson' ? 1 : 0.5;
            }

            if ($passage['kind'] === 'lesson') {
                $score += 0.25;
            }

            if ($avoidRepeat && $lastTutor !== '' && $this->overlaps($lastTutor, $passage['text'])) {
                $score -= 3;
            }

            $scored[] = ['score' => $score, 'index' => $index, 'passage' => $passage];
        }

        usort($scored, static function (array $left, array $right): int {
            return [$right['score'], $left['index']] <=> [$left['score'], $right['index']];
        });

        $limit = max(1, (int) config('services.study.tutor.context_passages', 3));

        return array_values(array_map(
            static fn (array $row): array => $row['passage'],
            array_slice($scored, 0, $limit),
        ));
    }

    /**
     * Builds the search query from the current question and up to two earlier student messages.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
    private function query(string $question, array $history): string
    {
        $parts = [$question];

        foreach (array_reverse($history) as $message) {
            if (($message['role'] ?? null) !== 'student') {
                continue;
            }

            $parts[] = $message['text'];

            if (count($parts) >= 3) {
                break;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Returns the most recent tutor message text in lower case, or an empty string if there is none.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
    private function lastTutorText(array $history): string
    {
        foreach (array_reverse($history) as $message) {
            if (($message['role'] ?? null) === 'tutor') {
                return mb_strtolower($message['text']);
            }
        }

        return '';
    }

    /** Returns whether the start of a passage appears in the previous tutor answer. */
    private function overlaps(string $answer, string $passage): bool
    {
        $needle = mb_strtolower(mb_substr($passage, 0, 80));

        return $needle !== '' && str_contains($answer, $needle);
    }

    /**
     * Splits text into passages of complete sentences, with a maximum length of about 700 characters per passage.
     *
     * @return list<string>
     */
    private function chunks(string $text): array
    {
        $plain = LessonText::plain($text);

        if ($plain === '') {
            return [];
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', $plain) ?: [$plain];
        $chunks = [];
        $buffer = '';

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);

            if ($sentence === '') {
                continue;
            }

            if ($buffer !== '' && mb_strlen($buffer) + mb_strlen($sentence) > 700) {
                $chunks[] = $buffer;
                $buffer = '';
            }

            $buffer = $buffer === '' ? $sentence : $buffer.' '.$sentence;
        }

        if ($buffer !== '') {
            $chunks[] = $buffer;
        }

        return $chunks;
    }

    /**
     * Returns the extracted text for one attached file, using the cache. Parsing PDF, DOCX and PPTX files on every tutor question would repeat the same work for each student. The cache key includes the file path, size and update time, so the cached text is replaced when the file changes. This method reads the media disk on cache misses.
     */
    private function materialText(CourseMaterial $material): string
    {
        $key = 'lesson-resource:'.sha1($material->path.'|'.$material->size.'|'.($material->updated_at?->timestamp ?? 0));

        return Cache::remember($key, now()->addHour(), fn (): string => $this->extractMaterialText($material));
    }

    /** Extracts plain text from an attached file on the media disk. Returns an empty string if the file is too large, is missing, or cannot be read in a supported format. */
    private function extractMaterialText(CourseMaterial $material): string
    {
        $maximum = max(100_000, (int) config('services.study.tutor.resource_bytes', 2_000_000));

        if ((int) $material->size > $maximum) {
            return '';
        }

        try {
            $disk = MediaDisk::of($material->disk);
            $extension = strtolower(pathinfo($material->path, PATHINFO_EXTENSION));

            if ($extension === '') {
                $extension = strtolower(pathinfo($material->title, PATHINFO_EXTENSION));
            }

            if (! $disk->exists($material->path)) {
                return '';
            }

            if ($this->isText($extension, (string) $material->mime_type)) {
                return Str::limit((string) $disk->get($material->path), $maximum);
            }

            if ($extension === 'docx') {
                return $this->officeText($disk, $material->path, $material->mediaDisk(), 'word/document.xml');
            }

            if ($extension === 'pptx') {
                return $this->slidesText($disk, $material->path, $material->mediaDisk());
            }

            if ($extension === 'pdf') {
                return $this->pdfText((string) $disk->get($material->path));
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    /** Returns whether a file extension and MIME type identify a text format that can be read directly. */
    private function isText(string $extension, string $mime): bool
    {
        return str_starts_with($mime, 'text/')
            || in_array($extension, ['txt', 'md', 'markdown', 'csv', 'html', 'htm', 'json', 'xml', 'svg'], true);
    }

    /** Extracts text from one XML entry in a DOCX file in the ZIP archive. Removes temporary files that were created to read the archive. */
    private function officeText(Filesystem $disk, string $path, string $diskName, string $entry): string
    {
        $local = $this->localPath($disk, $path, $diskName);

        if ($local === null) {
            return '';
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($local) !== true) {
                return '';
            }

            $xml = $zip->getFromName($entry) ?: '';
            $zip->close();

            return LessonText::plain(str_replace(['</w:p>', '</w:tr>', '</w:tc>', '</w:t>', '<w:tab/>'], ' ', $xml));
        } finally {
            $this->removeTemporary($diskName, $local);
        }
    }

    /** Extracts text from slides in a PPTX file in the ZIP archive. Removes temporary files that were created to read the archive. */
    private function slidesText(Filesystem $disk, string $path, string $diskName): string
    {
        $local = $this->localPath($disk, $path, $diskName);

        if ($local === null) {
            return '';
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($local) !== true) {
                return '';
            }

            $text = '';

            for ($index = 1; $index <= 500; $index++) {
                $xml = $zip->getFromName('ppt/slides/slide'.$index.'.xml');

                if ($xml === false) {
                    break;
                }

                $text .= ' '.LessonText::plain(str_replace(['</a:p>', '</a:t>'], ' ', $xml));
            }

            $zip->close();

            return trim($text);
        } finally {
            $this->removeTemporary($diskName, $local);
        }
    }

    /** Extracts text from PDF content streams in the given bytes. Returns plain text. */
    private function pdfText(string $bytes): string
    {
        if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $bytes, $matches)) {
            return '';
        }

        $text = '';

        foreach ($matches[1] as $stream) {
            $decoded = @gzuncompress($stream);

            if ($decoded === false) {
                $decoded = @gzinflate($stream);
            }

            if ($decoded === false || ! is_string($decoded)) {
                continue;
            }

            if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)\s*Tj|\[(?:[^\[\]]|\[[^\]]*\])*\]\s*TJ/s', $decoded, $operators)) {
                foreach ($operators[0] as $operator) {
                    if (! preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $operator, $strings)) {
                        continue;
                    }

                    foreach ($strings[0] as $string) {
                        $text .= ' '.$this->pdfString($string);
                    }
                }
            }
        }

        return LessonText::plain($text);
    }

    /** Decodes one PDF literal string by removing its outer parentheses and replacing escape sequences with spaces. */
    private function pdfString(string $string): string
    {
        $string = mb_substr($string, 1, -1);
        $string = preg_replace('/\\\\([nrtbf()\\\\])/', ' ', $string) ?? $string;
        $string = preg_replace('/\\\\[0-7]{1,3}/', ' ', $string) ?? $string;

        return $string;
    }

    /** Returns a local file path for reading an archive file. For local disks, returns the disk path. For other disks, copies the file to a temporary file and returns that path. */
    private function localPath(Filesystem $disk, string $path, string $diskName): ?string
    {
        $driver = (string) config('filesystems.disks.'.$diskName.'.driver', '');

        if ($driver === 'local' && method_exists($disk, 'path')) {
            return $disk->path($path);
        }

        $temporary = tempnam(sys_get_temp_dir(), 'cognita-resource-');

        if ($temporary === false) {
            return null;
        }

        file_put_contents($temporary, (string) $disk->get($path));

        return $temporary;
    }

    /** Deletes a temporary file created by localPath() for a non-local disk. */
    private function removeTemporary(string $diskName, string $local): void
    {
        $driver = (string) config('filesystems.disks.'.$diskName.'.driver', '');

        if ($driver !== 'local' && is_file($local)) {
            @unlink($local);
        }
    }
}
