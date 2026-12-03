<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\StudentTutorAgent;
use App\Ai\Tools\FindImage;
use App\Ai\Tools\SearchWeb;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

/**
 * The tutor can look things up and download a picture when it needs one.
 *
 * Both tools are keyless and degrade to a plain answer when the network is
 * unavailable, so a lesson still works offline.
 */
class TutorToolsTest extends TestCase
{
    public function test_the_tutor_agent_offers_the_web_and_image_tools(): void
    {
        $agent = new StudentTutorAgent('Sam', 'Physics', 'Context');

        $tools = $agent->tools();

        $this->assertInstanceOf(SearchWeb::class, $tools[0]);
        $this->assertInstanceOf(FindImage::class, $tools[1]);
    }

    public function test_the_tutor_prompt_explains_the_tools_and_the_code_rules(): void
    {
        $agent = new StudentTutorAgent('Sam', 'Physics', 'Context');
        $prompt = (string) $agent->instructions();

        $this->assertStringContainsString('SearchWeb', $prompt);
        $this->assertStringContainsString('FindImage', $prompt);
        $this->assertStringContainsString('try/catch', $prompt);
        $this->assertStringContainsString('one ```html block', $prompt);
    }

    public function test_the_web_search_tool_returns_the_best_results_in_order(): void
    {
        Http::fake([
            'en.wikipedia.org/*' => Http::response([
                'query' => [
                    'pages' => [
                        '2' => [
                            'index' => 2,
                            'title' => 'Second result',
                            'extract' => 'The second result.',
                            'fullurl' => 'https://en.wikipedia.org/wiki/Second_result',
                        ],
                        '1' => [
                            'index' => 1,
                            'title' => 'Chatbot',
                            'extract' => 'A chatbot is a program that talks with people.',
                            'fullurl' => 'https://en.wikipedia.org/wiki/Chatbot',
                        ],
                    ],
                ],
            ]),
        ]);

        $result = (string) (new SearchWeb)->handle(new Request(['query' => 'chatbot']));

        $this->assertStringContainsString('Chatbot', $result);
        $this->assertStringContainsString('https://en.wikipedia.org/wiki/Chatbot', $result);
        $this->assertStringContainsString('A chatbot is a program', $result);
        $this->assertLessThan(
            strpos($result, 'Second result'),
            strpos($result, 'Chatbot'),
        );
    }

    public function test_the_web_search_tool_degrades_when_the_lookup_fails(): void
    {
        Http::fake([
            'en.wikipedia.org/*' => Http::response('', 500),
        ]);

        $result = (string) (new SearchWeb)->handle(new Request(['query' => 'chatbot']));

        $this->assertStringContainsString('No web results were found', $result);
    }

    public function test_the_image_tool_downloads_the_picture_into_the_public_cache(): void
    {
        $public = sys_get_temp_dir().'/cognita-tutor-'.uniqid();
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);

        Http::fake([
            'api.openverse.org/*' => Http::response([
                'results' => [[
                    'title' => 'Students studying',
                    'thumbnail' => 'https://images.example.test/study.jpg',
                    'creator' => 'Jane Doe',
                    'license' => 'by',
                    'license_version' => '4.0',
                ]],
            ]),
            'images.example.test/*' => Http::response('fake-image-bytes', 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $result = (string) (new FindImage)->handle(new Request(['query' => 'students studying']));

        $this->assertStringContainsString('![Students studying](/images/tutor/', $result);
        $this->assertStringContainsString('Jane Doe · CC BY 4.0', $result);

        $files = File::files($public.'/images/tutor');

        $this->assertCount(1, $files);
        $this->assertSame('fake-image-bytes', file_get_contents($files[0]->getPathname()));

        File::deleteDirectory($public);
    }

    public function test_the_image_tool_skips_a_download_that_is_not_an_image(): void
    {
        $public = sys_get_temp_dir().'/cognita-tutor-'.uniqid();
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);

        Http::fake([
            'api.openverse.org/*' => Http::response([
                'results' => [[
                    'title' => 'Broken image',
                    'thumbnail' => 'https://images.example.test/broken.jpg',
                    'creator' => 'Jane Doe',
                    'license' => 'by',
                    'license_version' => '4.0',
                ]],
            ]),
            'images.example.test/*' => Http::response('<html>not an image</html>', 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);

        $result = (string) (new FindImage)->handle(new Request(['query' => 'students studying']));

        $this->assertStringContainsString('No suitable image was found', $result);
        $this->assertDirectoryDoesNotExist($public.'/images/tutor');

        File::deleteDirectory($public);
    }
}
