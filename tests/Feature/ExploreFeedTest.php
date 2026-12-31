<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Project;
use App\Support\PageContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExploreFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_published_articles_and_projects_newest_first(): void
    {
        Article::factory()->published()->create(['title' => 'Older article', 'published_at' => now()->subDays(3)]);
        Project::factory()->published()->create(['title' => 'Middle project', 'published_at' => now()->subDays(2)]);
        Article::factory()->published()->create(['title' => 'Newest article', 'published_at' => now()->subDay()]);
        Article::factory()->create(['title' => 'Draft article']);
        Project::factory()->scheduled()->create(['title' => 'Scheduled project']);

        $this->get(route('explore'))->assertOk()
            ->assertSeeInOrder(['Newest article', 'Middle project', 'Older article'])
            ->assertDontSee('Draft article')
            ->assertDontSee('Scheduled project');

        $this->getJson('/api/v1/feed')->assertOk()
            ->assertJsonPath('data.*.type', ['article', 'project', 'article'])
            ->assertJsonPath('data.1.item.title', 'Middle project')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonMissingPath('data.0.item.body_markdown');
    }

    public function test_it_filters_by_type_search_and_saved_items(): void
    {
        $article = Article::factory()->published()->create(['title' => 'Router advice', 'excerpt' => 'x', 'body' => 'x']);
        $project = Project::factory()->published()->create(['title' => 'Router rollout', 'summary' => 'x', 'body' => 'x']);
        Project::factory()->published()->create(['title' => 'Payroll', 'summary' => 'x', 'body' => 'x']);
        $draft = Article::factory()->create();

        $titles = fn (string $query): array => $this->getJson('/api/v1/feed?'.$query)->assertOk()->json('data.*.item.title');

        $this->assertSame(['Router advice'], $titles('type=article'));
        $this->assertEqualsCanonicalizing(['Router advice', 'Router rollout'], $titles('q=router'));
        // Only the two public ones come back, and a project never matches an article's number.
        $this->assertEqualsCanonicalizing(['Router advice', 'Router rollout'], $titles("items=article-{$article->id},project-{$project->id},article-{$draft->id},bad"));
        $this->assertSame([], $titles('items=none'));
        $this->getJson('/api/v1/feed?type=enquiry')->assertUnprocessable();

        $this->get(route('explore', ['items' => 'none']))->assertOk()->assertSee('Nothing saved yet')->assertSee('noindex', false);
    }

    public function test_pages_do_not_repeat_or_skip_items(): void
    {
        Article::factory()->count(8)->published()->create(['published_at' => now()->subDay()]);
        Project::factory()->count(7)->published()->create(['published_at' => now()->subDay()]);

        $first = $this->getJson('/api/v1/feed')->json('data.*.key');
        $second = $this->getJson('/api/v1/feed?page=2')->json('data.*.key');

        $this->assertCount(10, $first);
        $this->assertCount(15, array_unique([...$first, ...$second]));
        $this->get(route('explore', ['type' => 'article', 'q' => '']))->assertOk()->assertDontSee('data-load-more', false);
        $this->get(route('explore'))->assertSee('data-load-more', false);
    }

    public function test_navigation_offers_explore_only_when_there_is_something_to_see(): void
    {
        $this->get('/')->assertOk()->assertDontSee('href="'.route('explore').'"', false);
        $this->get(route('explore'))->assertOk()->assertSee('Articles and projects are being added.');

        $project = Project::factory()->published()->create();

        $this->get('/')->assertSee('href="'.route('explore').'"', false)->assertSee('See my work')->assertDontSee('Read advice');
        $this->get(route('projects.show', $project->slug))->assertSee('data-save-item="project-'.$project->id.'"', false);
        $this->get('/sitemap.xml')->assertSee(route('explore'));
    }

    public function test_the_quick_start_can_be_edited_and_hidden(): void
    {
        $this->get('/')->assertSee('What do you need help with?')->assertSee('Fix a problem')->assertDontSee('data-chatbot-open', false);

        PageContent::save('home', array_merge(PageContent::raw('home'), ['guide_heading' => 'Where shall we begin?']));
        $this->get('/')->assertSee('Where shall we begin?');
        $this->getJson('/api/v1/pages/home')->assertJsonPath('data.guide.heading', 'Where shall we begin?');

        PageContent::save('home', array_merge(PageContent::raw('home'), ['guide_enabled' => false]));
        $this->get('/')->assertDontSee('Where shall we begin?');
    }
}
