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
use Throwable;

/**
 * Searches the web for a topic for the tutor.
 *
 * This tool is used for a term that the lesson material does not cover, or for a current definition or example. It uses the Wikipedia search API, which requires no API key. Results are cached. This tool makes HTTP requests.
 */
class SearchWeb implements Tool
{
    private const ENDPOINT = 'https://en.wikipedia.org/w/api.php';

    /** Returns the description of this tool for the AI model. */
    public function description(): Stringable|string
    {
        return 'Search the web for a short reference on a topic. Use it when the lesson material does not cover a term, or when a current definition or example would help the student.';
    }

    /** Handles a web search request from the AI model. Returns search results for the query, using the cache when available. If search is unavailable or finds no results, returns an instruction to answer from the lesson material. */
    public function handle(Request $request): Stringable|string
    {
        $query = trim((string) $request->string('query'));

        if ($query === '') {
            return 'No search query was provided.';
        }

        try {
            $results = Cache::remember(
                'tutor:web:'.sha1(Str::lower($query)),
                now()->addHours(6),
                fn (): array => $this->search($query),
            );
        } catch (Throwable) {
            return 'Web search is unavailable right now. Answer from the lesson material and say what is not covered.';
        }

        if ($results === []) {
            return 'No web results were found. Answer from the lesson material and say what is not covered.';
        }

        return "Web results for \"{$query}\":\n\n".implode("\n\n", $results);
    }

    /**
     * Searches Wikipedia for a query over HTTP and returns formatted result text.
     *
     * @return list<string>
     */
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

    /**
     * Returns the input schema for this tool.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('The topic or question to search for.')->required(),
        ];
    }
}
