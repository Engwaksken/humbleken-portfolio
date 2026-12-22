<?php

namespace Tests\Feature;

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
        $admin = User::factory()->create(['is_admin' => true]);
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
        $this->assertFalse($user->is_admin);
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
                'is_admin' => true,
            ])
            ->assertHasNoActionErrors();

        $user = User::query()->where('email', 'second@example.com')->firstOrFail();
        $this->assertTrue($user->is_admin);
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

    public function test_admin_can_grant_and_remove_administrator_access(): void
    {
        $this->signInAdmin();
        $user = User::factory()->create();
        $user->createToken('phone');
        $password = $user->password;

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($user), data: ['name' => 'Renamed', 'is_admin' => true])
            ->assertHasNoActionErrors();
        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertTrue($user->is_admin);
        $this->assertSame($password, $user->password);
        $this->assertSame(0, $user->tokens()->count());

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($user), data: ['is_admin' => false])
            ->assertHasNoActionErrors();
        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_admin_cannot_remove_their_own_access(): void
    {
        $admin = $this->signInAdmin();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($admin), data: ['name' => 'Still Admin', 'is_admin' => false]);

        $this->assertSame('Still Admin', $admin->fresh()->name);
        $this->assertTrue($admin->fresh()->is_admin);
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
        $other = User::factory()->create(['is_admin' => true]);

        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($admin))
            ->assertActionHidden(TestAction::make('delete')->table($other));
    }
}
