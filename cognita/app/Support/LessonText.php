<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Provides text helpers for lesson content.
 *
 * Lesson bodies are plain text. The learning graph, the offline tutor and the fallback assessment use these helpers to summarize a lesson, find its main terms and estimate its reading time.
 */
final class LessonText
{
    /** @var list<string> */
    private const STOPWORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'but', 'by', 'can', 'could',
        'did', 'do', 'does', 'for', 'from', 'had', 'has', 'have', 'how', 'i',
        'if', 'in', 'into', 'is', 'it', 'its', 'may', 'me', 'more', 'most',
        'my', 'no', 'not', 'of', 'on', 'or', 'our', 'should', 'so', 'some',
        'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these',
        'they', 'this', 'to', 'was', 'we', 'were', 'what', 'when', 'where',
        'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your',
    ];

    /** Returns plain text from a lesson body with HTML tags removed and repeated whitespace collapsed. */
    public static function plain(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        $plain = strip_tags($text);
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;

        return trim($plain);
    }

    /** Returns the first sentences of the content, limited to the given summary length. Returns the title if the content is empty. */
    public static function summary(?string $content, string $title, int $limit = 320): string
    {
        $plain = self::plain($content);

        if ($plain === '') {
            return $title;
        }

        $sentences = self::sentences($plain);
        $summary = '';

        foreach ($sentences as $sentence) {
            $candidate = $summary === '' ? $sentence : $summary.' '.$sentence;

            if (mb_strlen($candidate) > $limit && $summary !== '') {
                break;
            }

            $summary = $candidate;
        }

        return Str::limit($summary !== '' ? $summary : $plain, $limit);
    }

    /**
     * Returns the most frequent meaningful words in the text, in descending order of frequency.
     *
     * @return list<string>
     */
    public static function keywords(string $text, int $limit = 8): array
    {
        $normalised = mb_strtolower(self::plain($text));
        $normalised = preg_replace('/[^\p{L}\p{N}+#]+/u', ' ', $normalised) ?? '';
        $tokens = preg_split('/\s+/u', trim($normalised)) ?: [];
        $counts = [];

        foreach ($tokens as $token) {
            if ($token === '' || mb_strlen($token) < 3 || in_array($token, self::STOPWORDS, true)) {
                continue;
            }

            $counts[$token] = ($counts[$token] ?? 0) + 1;
        }

        arsort($counts);

        return array_slice(array_keys($counts), 0, max(1, $limit));
    }

    /**
     * Returns the sentences in the text that are at least 12 characters long.
     *
     * @return list<string>
     */
    public static function sentences(string $text): array
    {
        $plain = self::plain($text);
        $parts = preg_split('/(?<=[.!?])\s+/u', $plain) ?: [];
        $sentences = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '' && mb_strlen($part) >= 12) {
                $sentences[] = $part;
            }
        }

        return $sentences;
    }

    /** Returns an estimated reading time for the content in seconds, for use by auto-completion. The estimate is limited by the configured minimum and maximum values. */
    public static function readingSeconds(?string $content): int
    {
        $words = str_word_count(self::plain($content));
        $perMinute = max(80, (int) config('services.study.auto_complete.reading_words_per_minute', 200));
        $seconds = (int) ceil($words / $perMinute * 60);

        return max(
            max(1, (int) config('services.study.auto_complete.min_seconds', 20)),
            min(max(30, (int) config('services.study.auto_complete.max_reading_seconds', 900)), $seconds),
        );
    }

    /** Returns how many of the question's main terms appear in the candidate text. */
    public static function relevance(string $question, string $candidate): int
    {
        $questionWords = self::keywords($question, 20);
        $candidateText = mb_strtolower($candidate);
        $score = 0;

        foreach ($questionWords as $word) {
            if (str_contains($candidateText, $word)) {
                $score++;
            }
        }

        return $score;
    }
}
