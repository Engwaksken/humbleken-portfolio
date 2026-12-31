<?php

namespace Tests\Feature;

use App\Filament\Pages\SitePages;
use App\Models\Project;
use App\Models\User;
use App\Support\PageContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ApproachPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
    }

    public function test_default_steps_show_side_by_side_with_what_the_client_gets(): void
    {
        $this->get(route('approach'))
            ->assertOk()
            ->assertSee('data-timeline="row"', false)
            ->assertSee('lg:grid-cols-4', false)
            ->assertSeeInOrder(['Discover', 'A clear summary of the problem', 'Assess', 'Plan', 'Deliver', 'How I work', 'Not sure where to start?'])
            ->assertDontSee('See it in practice');
    }

    public function test_many_steps_or_photos_use_the_alternating_timeline(): void
    {
        PageContent::save('approach', ['steps' => array_map(fn (int $i): array => ['text' => "Part {$i}"], range(1, 5))]);
        $this->get(route('approach'))->assertSee('data-timeline="alternating"', false)->assertSeeInOrder(['Part 1', 'Part 5']);

        Storage::disk('public')->put('page-media/step.png', 'png');
        PageContent::save('approach', ['steps' => [['title' => 'Listen', 'text' => 'I listen first.', 'image' => 'page-media/step.png']]]);
        $this->get(route('approach'))
            ->assertSee('data-timeline="alternating"', false)
            ->assertSee(route('page-media.show', ['file' => 'step.png']), false);
    }

    public function test_saved_former_defaults_give_way_to_the_new_steps_but_own_steps_are_kept(): void
    {
        $former = [
            ['title' => null, 'text' => 'Understand the current environment, the issue, and the outcome you need.', 'image' => null],
            ['title' => null, 'text' => 'Assess options and explain technical implications and trade-offs in clear language.', 'image' => null],
            ['title' => null, 'text' => 'Develop a proportionate path forward focused on effective engineering and reliable systems.', 'image' => null],
        ];
        PageContent::save('approach', ['steps' => $former]);
        $this->assertSame('Discover', PageContent::get('approach')['steps'][0]['title']);

        $former[0]['title'] = 'My first step';
        PageContent::save('approach', ['steps' => $former]);
        $this->assertCount(3, PageContent::get('approach')['steps']);
        $this->assertSame('My first step', PageContent::get('approach')['steps'][0]['title']);

        PageContent::save('approach', ['steps' => []]);
        $this->get(route('approach'))->assertOk()->assertDontSee('data-timeline', false);
    }

    public function test_latest_published_project_is_the_example_and_sections_can_be_hidden(): void
    {
        Project::factory()->create(['title' => 'Draft project']);
        Project::factory()->published()->create(['title' => 'Office network rebuild']);

        $this->get(route('approach'))->assertSeeInOrder(['See it in practice', 'Office network rebuild'])->assertDontSee('Draft project');

        PageContent::save('approach', ['project_enabled' => false, 'principles_enabled' => false]);
        $this->get(route('approach'))->assertDontSee('See it in practice')->assertDontSee('How I work');
    }

    public function test_admin_can_edit_the_new_fields(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        $page = Livewire::test(SitePages::class);
        $key = array_key_first($page->get('data.approach.steps'));
        $page->set("data.approach.steps.{$key}.outcome", 'A written summary')
            ->set("data.approach.steps.{$key}.icon", null)
            ->set('data.approach.principles_heading', 'What to expect')
            ->call('save')
            ->assertHasNoErrors();

        $content = PageContent::get('approach');
        $this->assertSame('A written summary', $content['steps'][0]['outcome']);
        $this->assertNull($content['steps'][0]['icon']);
        $this->assertCount(4, $content['steps']);
        $this->assertSame('What to expect', $content['principles']['heading']);
    }
}
