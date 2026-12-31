<?php

namespace Tests\Feature;

use App\Filament\Pages\Backups;
use App\Filament\Resources\ServiceResource\Pages\ManageServices;
use App\Models\Service;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminRowActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_row_actions_sit_in_a_three_dot_menu_and_still_work(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        $service = Service::factory()->create();

        $page = Livewire::test(ManageServices::class)->assertTableActionExists('edit');
        $actions = $page->instance()->getTable()->getRecordActions();

        $this->assertCount(1, $actions);
        $this->assertInstanceOf(ActionGroup::class, $actions[0]);
        $this->assertSame(Heroicon::EllipsisVertical, $actions[0]->getIcon());

        $page->callTableAction('delete', $service);
        $this->assertModelMissing($service);
    }

    public function test_backup_settings_open_from_the_header_menu(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(Backups::class)->assertActionVisible('create')->mountAction('backupSettings')->assertActionMounted('backupSettings');
    }
}
