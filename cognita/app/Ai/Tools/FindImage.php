<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Finds a free image for the tutor and stores it locally.
 *
 * The image is downloaded once, cached under public/images/tutor and served by
 * the app, so the student gets it quickly instead of waiting on a third party.
 * The returned Markdown block includes the attribution the licence requires.
 */
class FindImage implements Tool
{
    private const ENDPOINT = 'https://api.openverse.org/v1/images/';

    public function description(): Stringable|string
    {
        return 'Find a free image on the web for a topic such as a course, a robot or AI, code, science or maths. Downloads it once and returns a fast local Markdown image to embed, with its credit line.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = trim((string) $request->string('query'));

        if ($query === '') {
            return 'No image search query was provided.';
        }

        $key = 'tutor:image:'.sha1(Str::lower($query));

        if (Cache::has($key)) {
            $image = Cache::get($key);
        } else {
            try {
                $image = $this->find($query);
            } catch (Throwable) {
                $image = null;
            }

            Cache::put($key, $image ?? false, $image ? now()->addDay() : now()->addMinutes(10));
        }

        if (! is_array($image) || ! isset($image['path'], $image['alt'], $image['credit'])) {
            return 'No suitable image was found. Answer without an image.';
        }

        return implode("\n", [
            'Use this Markdown image exactly as written, on its own line:',
            '',
            "![{$image['alt']}]({$image['path']})",
            '',
            "*Photo: {$image['credit']}*",
        ]);
    }

    /** @return array{path: string, alt: string, credit: string}|null */
    private function find(string $query): ?array
    {
        $startedAt = microtime(true);
        $results = $this->search($query, 'flickr');

        if ($results === []) {
            $results = $this->search($query);
        }

        foreach (array_slice($results, 0, 6) as $result) {
            if (microtime(true) - $startedAt > 12) {
                break;
            }

            $thumbnail = $result['thumbnail'] ?? null;

            if (! is_string($thumbnail) || $thumbnail === '') {
                continue;
            }

            $title = trim((string) ($result['title'] ?? $query));
            $path = $this->download($thumbnail, $title);

            if ($path !== null) {
                return [
                    'path' => $path,
                    'alt' => Str::limit($title === '' ? $query : $title, 80),
                    'credit' => $this->credit($result),
                ];
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function search(string $query, ?string $source = null): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'CognitaTutor/1.0 (educational study assistant)',
            ])->timeout(4)->acceptJson()->get(self::ENDPOINT, array_filter([
                'q' => $query,
                'source' => $source,
                'page_size' => 8,
                'license_type' => 'commercial',
                'extension' => 'jpg',
                'mature' => 'false',
            ]));
        } catch (Throwable) {
            return [];
        }

        if ($response->failed()) {
            return [];
        }

        $results = $response->json('results', []);

        if (! is_array($results)) {
            return [];
        }

        return array_values(array_filter($results, 'is_array'));
    }

    private function download(string $url, string $title): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'CognitaTutor/1.0 (educational study assistant)',
            ])->timeout(5)->get($url);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed() || $response->body() === '') {
            return null;
        }

        $type = (string) $response->header('Content-Type');

        if (! str_starts_with($type, 'image/')) {
            return null;
        }

        $body = $response->body();

        if (strlen($body) > 3_000_000) {
            return null;
        }

        $extension = match (true) {
            str_contains($type, 'png') => 'png',
            str_contains($type, 'webp') => 'webp',
            str_contains($type, 'gif') => 'gif',
            default => 'jpg',
        };

        $directory = public_path('images/tutor');
        File::ensureDirectoryExists($directory);

        $slug = Str::slug(Str::limit($title, 48, ''));
        $filename = ($slug === '' ? 'image' : $slug).'-'.substr(sha1($url), 0, 10).'.'.$extension;

        if (file_put_contents($directory.'/'.$filename, $body) === false) {
            return null;
        }

        return '/images/tutor/'.$filename;
    }

    /** @param array<string, mixed> $image */
    private function credit(array $image): string
    {
        $creator = trim((string) ($image['creator'] ?? '')) ?: 'Unknown creator';
        $licence = strtolower((string) ($image['license'] ?? ''));
        $version = trim((string) ($image['license_version'] ?? ''));

        $label = match ($licence) {
            'cc0', 'pdm' => 'Public domain',
            'by', 'by-sa', 'by-nc', 'by-nd', 'by-nc-sa', 'by-nc-nd' => trim('CC '.strtoupper($licence).' '.$version),
            default => 'Free to use',
        };

        return "{$creator} · {$label}";
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('What the image should show, for example "students studying" or "friendly robot".')->required(),
        ];
    }
}
