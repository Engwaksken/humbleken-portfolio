<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\Enquiry;
use App\Models\SupportTicket;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUserResourceTest extends TestCase
{
    use RefreshDatabase;

    private function signInAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_only_admins_can_open_the_users_page(): void
    {
        $this->get('/admin/users')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
        $this->signInAdmin();
        $this->get('/admin/users')->assertOk()->assertSee('Add user');
    }

    public function test_admin_can_add_a_customer(): void
    {
        $this->signInAdmin();

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'New Customer',
                'email' => 'New.Customer@Example.com',
                'password' => 'a-long-password',
            ])
            ->assertHasNoActionErrors();

        $user = User::query()->where('email', 'new.customer@example.com')->firstOrFail();
        $this->assertFalse($user->isAdministrator());
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('a-long-password', $user->password));
    }

    public function test_admin_can_add_another_administrator(): void
    {
        $this->signInAdmin();

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Second Admin',
                'email' => 'second@example.com',
                'password' => 'a-long-password',
                'role' => 'administrator',
            ])
            ->assertHasNoActionErrors();

        $user = User::query()->where('email', 'second@example.com')->firstOrFail();
        $this->assertTrue($user->isAdministrator());
        $this->assertTrue($user->hasEmailAuthentication());
    }

    public function test_duplicate_email_and_short_password_are_rejected(): void
    {
        $this->signInAdmin();
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Someone',
                'email' => 'Taken@Example.com',
                'password' => 'short',
            ])
            ->assertHasActionErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 2);
    }

    public function test_limited_roles_are_saved_and_unknown_roles_are_rejected(): void
    {
        $this->signInAdmin();
        $data = ['name' => 'Eddie', 'email' => 'eddie@example.com', 'password' => 'a-long-password'];

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [...$data, 'role' => 'owner'])
            ->assertHasActionErrors(['role']);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [...$data, 'role' => 'editor'])
            ->assertHasNoActionErrors();
        $this->assertSame(UserRole::Editor, User::query()->where('email', 'eddie@example.com')->firstOrFail()->role);
    }

    public function test_admin_can_grant_and_remove_administrator_access(): void
    {
        $this->signInAdmin();
        $user = User::factory()->create();
        $user->createToken('phone');
        $password = $user->password;

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($user), data: ['name' => 'Renamed', 'role' => 'administrator'])
            ->assertHasNoActionErrors();
        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertTrue($user->isAdministrator());
        $this->assertSame($password, $user->password);
        $this->assertSame(0, $user->tokens()->count());

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($user), data: ['role' => 'customer'])
            ->assertHasNoActionErrors();
        $this->assertFalse($user->fresh()->isAdministrator());
    }

    public function test_edit_form_opens_with_the_current_role(): void
    {
        $admin = $this->signInAdmin();

        foreach ([$admin, ...array_map(fn (UserRole $role): User => User::factory()->create(['role' => $role]), UserRole::cases())] as $user) {
            Livewire::test(ManageUsers::class)
                ->mountAction(TestAction::make('edit')->table($user))
                ->assertSchemaStateSet(['role' => $user->role])
                ->callMountedAction()
                ->assertHasNoActionErrors();
            $this->assertSame($user->role, $user->fresh()->role);
        }
    }

    public function test_admin_can_make_an_editor_an_administrator(): void
    {
        $this->signInAdmin();
        $editor = User::factory()->create(['role' => 'editor']);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($editor), data: ['role' => 'administrator'])
            ->assertHasNoActionErrors();

        $this->assertTrue($editor->fresh()->isAdministrator());
    }

    public function test_admin_cannot_remove_their_own_access(): void
    {
        $admin = $this->signInAdmin();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($admin), data: ['name' => 'Still Admin', 'role' => 'customer']);

        $this->assertSame('Still Admin', $admin->fresh()->name);
        $this->assertTrue($admin->fresh()->isAdministrator());
    }

    public function test_admin_can_delete_a_customer_and_their_data(): void
    {
        $this->signInAdmin();
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create(['user_id' => $user->id]);
        $enquiry = Enquiry::factory()->create();
        $enquiry->forceFill(['user_id' => $user->id])->save();
        $otherTicket = SupportTicket::factory()->create();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('delete')->table($user))
            ->assertHasNoActionErrors();

        $this->assertModelMissing($user);
        $this->assertModelMissing($ticket);
        $this->assertModelMissing($enquiry);
        $this->assertModelExists($otherTicket);
    }

    public function test_administrators_cannot_be_deleted(): void
    {
        $admin = $this->signInAdmin();
        $other = User::factory()->create(['role' => 'administrator']);

        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($admin))
            ->assertActionHidden(TestAction::make('delete')->table($other));
    }
}
