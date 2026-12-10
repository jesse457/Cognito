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
 * Finds the lesson material that best matches a student's question.
 *
 * Lesson bodies are searched directly. Attached files are read as plain text
 * when possible (text, Markdown, HTML, DOCX, PPTX and basic PDF), split into
 * small passages, and ranked against the question and the recent conversation.
 * Anything that cannot be read is reported as metadata-only so the tutor can
 * still mention that the file exists without inventing its contents.
 */
class LessonResources
{
    /**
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

    /** @return list<array{source: string, text: string, kind: string}> */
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

    /** @param  list<array{role: string, text: string}>  $history */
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

    /** @param  list<array{role: string, text: string}>  $history */
    private function lastTutorText(array $history): string
    {
        foreach (array_reverse($history) as $message) {
            if (($message['role'] ?? null) === 'tutor') {
                return mb_strtolower($message['text']);
            }
        }

        return '';
    }

    private function overlaps(string $answer, string $passage): bool
    {
        $needle = mb_strtolower(mb_substr($passage, 0, 80));

        return $needle !== '' && str_contains($answer, $needle);
    }

    /** @return list<string> */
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
     * Extracted text for one attached file, cached by identity.
     *
     * Parsing PDFs/DOCX/PPTX on every tutor question is the expensive part
     * of retrieval, and the same file is re-read for every student asking
     * about the same lesson — so the extracted text is cached under a key
     * that changes whenever the file is replaced (path + size + mtime).
     */
    private function materialText(CourseMaterial $material): string
    {
        $key = 'lesson-resource:'.sha1($material->path.'|'.$material->size.'|'.($material->updated_at?->timestamp ?? 0));

        return Cache::remember($key, now()->addHour(), fn (): string => $this->extractMaterialText($material));
    }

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

    private function isText(string $extension, string $mime): bool
    {
        return str_starts_with($mime, 'text/')
            || in_array($extension, ['txt', 'md', 'markdown', 'csv', 'html', 'htm', 'json', 'xml', 'svg'], true);
    }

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

    private function pdfString(string $string): string
    {
        $string = mb_substr($string, 1, -1);
        $string = preg_replace('/\\\\([nrtbf()\\\\])/', ' ', $string) ?? $string;
        $string = preg_replace('/\\\\[0-7]{1,3}/', ' ', $string) ?? $string;

        return $string;
    }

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

    private function removeTemporary(string $diskName, string $local): void
    {
        $driver = (string) config('filesystems.disks.'.$diskName.'.driver', '');

        if ($driver !== 'local' && is_file($local)) {
            @unlink($local);
        }
    }
}
