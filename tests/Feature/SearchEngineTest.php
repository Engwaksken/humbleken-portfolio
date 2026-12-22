<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SearchEngineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, array<string, mixed>>
     */
    private function schemas(TestResponse $response): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $matches);

        return array_map(fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
    }

    public function test_sitemap_lists_main_pages_and_active_services_only(): void
    {
        Service::factory()->create(['slug' => 'cloud-migration']);
        Service::factory()->create(['slug' => 'retired-service', 'is_active' => false]);

        $response = $this->get('/sitemap.xml')->assertOk()->assertDontSee('retired-service');
        $locations = [];
        foreach (simplexml_load_string($response->getContent())->url as $url) {
            $locations[] = (string) $url->loc;
        }

        foreach (['home', 'services.index', 'approach', 'booking', 'contact', 'privacy'] as $name) {
            $this->assertContains(route($name), $locations);
        }
        $this->assertContains(route('services.show', ['slug' => 'cloud-migration']), $locations);
        $this->assertSame($locations, array_unique($locations));
        foreach ($locations as $location) {
            $this->get($location)->assertOk()->assertDontSee('content="noindex', false);
        }
    }

    public function test_robots_file_allows_crawling_and_names_the_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Sitemap: https://www.humbleken.com/sitemap.xml', $robots);
        $this->assertDoesNotMatchRegularExpression('/^Disallow:[ \t]*\S/m', $robots);
    }

    public function test_canonical_address_keeps_later_pages_and_drops_filters(): void
    {
        Article::factory()->published()->count(11)->create();
        $base = route('articles.index');

        $this->get('/articles?page=2')->assertSee('<link rel="canonical" href="'.$base.'?page=2">', false);
        $this->get('/articles?page=1&utm_source=x')->assertSee('<link rel="canonical" href="'.$base.'">', false);
        $this->get('/')->assertSee('<link rel="canonical" href="'.route('home').'">', false);
    }

    public function test_sign_in_and_search_result_pages_are_kept_out_of_search_engines(): void
    {
        $noindex = '<meta name="robots" content="noindex, follow">';

        foreach (['/login', '/register', '/forgot-password', '/articles?q=backup'] as $path) {
            $this->get($path)->assertOk()->assertSee($noindex, false);
        }
        $this->actingAs(User::factory()->create())->get('/account')->assertOk()->assertSee($noindex, false);
        foreach (['/', '/services', '/articles', '/contact', '/account/delete'] as $path) {
            $this->get($path)->assertOk()->assertDontSee($noindex, false);
        }
    }

    public function test_long_descriptions_become_one_short_line(): void
    {
        $service = Service::factory()->create(['summary' => "First line.\n\n".str_repeat('More words here. ', 30)]);

        preg_match('/<meta name="description" content="([^"]*)">/', $this->get("/services/{$service->slug}")->getContent(), $match);

        $this->assertStringStartsWith('First line. More words here.', $match[1]);
        $this->assertStringNotContainsString("\n", $match[1]);
        $this->assertLessThanOrEqual(158, mb_strlen($match[1]));
    }

    public function test_pages_describe_the_owner_services_and_their_place_in_the_site(): void
    {
        Settings::set('owner_name', 'Ada </script> Example');
        Settings::set('social_links', json_encode(['LinkedIn' => 'https://linkedin.com/in/ada', 'Bad' => 'javascript:alert(1)']));

        [$home] = $this->schemas($this->get('/')->assertOk());
        $this->assertSame(['WebSite', 'Person'], array_column($home['@graph'], '@type'));
        $this->assertSame('Ada </script> Example', $home['@graph'][1]['name']);
        $this->assertSame(['https://linkedin.com/in/ada'], $home['@graph'][1]['sameAs']);

        $service = Service::factory()->create();
        [$schema, $breadcrumbs] = $this->schemas($this->get("/services/{$service->slug}")->assertOk());
        $this->assertSame(['Service', $service->name], [$schema['@type'], $schema['name']]);
        $this->assertSame(['Home', 'Services', $service->name], array_column($breadcrumbs['itemListElement'], 'name'));
        $this->assertSame([1, 2, 3], array_column($breadcrumbs['itemListElement'], 'position'));

        $article = Article::factory()->published()->create();
        $this->assertSame(['BlogPosting', 'BreadcrumbList'], array_column($this->schemas($this->get("/articles/{$article->slug}")), '@type'));
        $project = Project::factory()->published()->create();
        $this->assertSame(['BreadcrumbList'], array_column($this->schemas($this->get("/projects/{$project->slug}")), '@type'));
    }

    public function test_production_redirects_other_addresses_of_the_same_site(): void
    {
        config(['app.url' => 'https://www.example.com']);
        $this->app['env'] = 'production';

        foreach (['http://example.com', 'https://example.com', 'http://www.example.com'] as $origin) {
            $this->get("{$origin}/articles?page=2")
                ->assertStatus(301)
                ->assertHeader('Location', 'https://www.example.com/articles?page=2');
        }
        $this->get('https://www.example.com/services')->assertOk();
        // The API, unrelated hosts and an APP_URL without https are left alone.
        $this->get('http://example.com/api/v1/health')->assertOk();
        $this->get('http://other-host.test/services')->assertOk();
        config(['app.url' => 'http://www.example.com']);
        $this->get('https://example.com/services')->assertOk();
    }

    public function test_addresses_are_not_redirected_outside_production(): void
    {
        config(['app.url' => 'https://www.example.com']);

        $this->get('http://example.com/services')->assertOk();
    }
}
