<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Looks a topic up on the web for the tutor.
 *
 * The lesson resources stay the source of truth; this tool is for a term the
 * lesson does not cover and for a current definition or example. Wikipedia's
 * search API is used because it is free, stable and needs no key.
 */
class SearchWeb implements Tool
{
    private const ENDPOINT = 'https://en.wikipedia.org/w/api.php';

    public function description(): Stringable|string
    {
        return 'Search the web for a short reference on a topic. Use it when the lesson material does not cover a term, or when a current definition or example would help the student.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = trim((string) $request->string('query'));

        if ($query === '') {
            return 'No search query was provided.';
        }

        $results = Cache::remember(
            'tutor:web:'.sha1(Str::lower($query)),
            now()->addHours(6),
            fn (): array => $this->search($query),
        );

        if ($results === []) {
            return 'No web results were found. Answer from the lesson material and say what is not covered.';
        }

        return "Web results for \"{$query}\":\n\n".implode("\n\n", $results);
    }

    /** @return list<string> */
    private function search(string $query): array
    {
        $response = Http::withHeaders([
            'User-Agent' => 'CognitaTutor/1.0 (educational study assistant)',
        ])->timeout(8)->acceptJson()->get(self::ENDPOINT, [
            'action' => 'query',
            'generator' => 'search',
            'gsrsearch' => $query,
            'gsrlimit' => 3,
            'prop' => 'extracts|info',
            'inprop' => 'url',
            'exintro' => 1,
            'explaintext' => 1,
            'exlimit' => 3,
            'format' => 'json',
            'utf8' => 1,
        ]);

        if ($response->failed()) {
            return [];
        }

        $pages = $response->json('query.pages');

        if (! is_array($pages)) {
            return [];
        }

        usort($pages, fn (array $left, array $right): int => ($left['index'] ?? 0) <=> ($right['index'] ?? 0));

        $results = [];

        foreach (array_slice($pages, 0, 3) as $page) {
            $title = trim((string) ($page['title'] ?? ''));
            $extract = trim((string) ($page['extract'] ?? ''));

            if ($title === '' || $extract === '') {
                continue;
            }

            $results[] = "{$title}\n{$page['fullurl']}\n".Str::limit($extract, 500);
        }

        return $results;
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('The topic or question to search for.')->required(),
        ];
    }
}
