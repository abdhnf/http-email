<?php

namespace Tests\Feature;

use App\Livewire\Roles;
use App\Livewire\Users;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** Nobody can give, or take over, more access than they have. */
class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'long-enough-pass';

    private function role(string $name, array $permissions): Role
    {
        return Role::create(['name' => $name, 'permissions' => $permissions]);
    }

    private function user(Role $role): User
    {
        return User::factory()->create(['role_id' => $role->id]);
    }

    /** Signs in somebody who manages accounts without being an owner. */
    private function actAsManager(): User
    {
        $manager = $this->user($this->role('Manager', ['view_emails', 'manage_users', 'manage_roles']));
        $this->actingAs($manager);

        return $manager;
    }

    // ---- users ----

    public function test_a_manager_adds_and_changes_accounts_within_their_own_permissions(): void
    {
        $this->actAsManager();
        $support = $this->role('Support', ['view_emails']);

        Livewire::test(Users::class)->call('create')
            ->set('form.name', 'Sam')->set('form.email', 'sam@example.com')
            ->set('form.role_id', $support->id)->set('form.password', self::PASSWORD)
            ->call('save')->assertHasNoErrors();

        $sam = User::where('email', 'sam@example.com')->firstOrFail();
        Livewire::test(Users::class)->call('edit', $sam->id)->set('form.name', 'Samira')->call('save')->assertHasNoErrors();
        $this->assertSame('Samira', $sam->fresh()->name);

        Livewire::test(Users::class)->call('toggleActive', $sam->id);
        $this->assertFalse($sam->fresh()->is_active);
        Livewire::test(Users::class)->call('delete', $sam->id);
        $this->assertNull($sam->fresh());
    }

    public function test_a_manager_cannot_assign_the_owner_role_or_a_stronger_role(): void
    {
        $manager = $this->actAsManager();
        $stronger = $this->role('Stronger', ['view_emails', 'manage_providers']);

        foreach ([Role::owner()->id, $stronger->id] as $roleId) {
            Livewire::test(Users::class)->call('create')
                ->set('form.name', 'Eve')->set('form.email', 'eve@example.com')
                ->set('form.role_id', $roleId)->set('form.password', self::PASSWORD)
                ->call('save')->assertHasErrors('form.role_id');

            // Not for themselves either.
            Livewire::test(Users::class)->call('edit', $manager->id)->set('form.role_id', $roleId)->call('save')->assertHasErrors('form.role_id');
        }

        $this->assertNull(User::where('email', 'eve@example.com')->first());
        $this->assertSame('Manager', $manager->fresh()->role->name);
    }

    public function test_a_manager_cannot_touch_an_owner_or_a_stronger_account(): void
    {
        $this->actAsManager();
        $this->owner();

        foreach ([$this->owner(), $this->user($this->role('Stronger', ['manage_settings']))] as $target) {
            foreach (['edit', 'toggleActive', 'delete'] as $action) {
                Livewire::test(Users::class)->call($action, $target->id)->assertForbidden();
            }
            $this->assertTrue($target->fresh()->is_active);
        }
    }

    public function test_the_target_is_checked_again_when_saving(): void
    {
        $this->actAsManager();
        $user = $this->user($this->role('Support', ['view_emails']));

        $form = Livewire::test(Users::class)->call('edit', $user->id)->set('form.password', self::PASSWORD);
        $user->update(['role_id' => Role::owner()->id]);
        $form->call('save')->assertForbidden();

        $this->assertTrue($user->fresh()->isOwner());
    }

    public function test_the_edited_user_cannot_be_swapped_from_the_browser(): void
    {
        $manager = $this->actAsManager();
        $owner = $this->owner();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(Users::class)->call('edit', $manager->id)->set('editingId', $owner->id);
    }

    public function test_choices_that_would_be_refused_are_not_shown(): void
    {
        $this->actAsManager();
        $owner = $this->owner(['name' => 'Olive Owner']);

        Livewire::test(Users::class)
            ->assertSee('Olive Owner')
            ->assertDontSeeHtml("edit({$owner->id})")
            ->assertDontSeeHtml("delete({$owner->id})")
            ->call('create')
            ->assertViewHas('roles', fn ($roles) => $roles->pluck('name')->all() === ['Manager']);
    }

    public function test_an_owner_can_do_all_of_it(): void
    {
        $me = $this->owner();
        $this->actingAs($me);
        $other = $this->owner();
        $stronger = $this->role('Stronger', ['manage_settings']);

        Livewire::test(Users::class)->call('edit', $other->id)->set('form.role_id', $stronger->id)->call('save')->assertHasNoErrors();
        Livewire::test(Users::class)->call('edit', $other->id)->set('form.role_id', Role::owner()->id)->call('save')->assertHasNoErrors();
        $this->assertTrue($other->fresh()->isOwner());

        Livewire::test(Users::class)->call('toggleActive', $other->id);
        $this->assertFalse($other->fresh()->is_active);

        // The last active owner stays one.
        Livewire::test(Users::class)->call('edit', $me->id)->set('form.role_id', $stronger->id)->call('save')->assertHasErrors('form.role_id');
        $this->assertTrue($me->fresh()->isOwner());

        Livewire::test(Users::class)->call('delete', $other->id);
        $this->assertNull($other->fresh());
    }

    // ---- roles ----

    public function test_a_manager_only_grants_permissions_they_have(): void
    {
        $this->actAsManager();

        Livewire::test(Roles::class)->call('create')
            ->set('name', 'Reader')->set('permissions', ['view_emails'])
            ->call('save')->assertHasNoErrors();

        Livewire::test(Roles::class)->call('create')
            ->set('name', 'Sneaky')->set('permissions', ['view_emails', 'manage_settings'])
            ->call('save')->assertHasErrors('permissions.1')->assertSee('You can only grant permissions that you have yourself.');

        $this->assertNull(Role::where('name', 'Sneaky')->first());
    }

    public function test_a_manager_cannot_extend_their_own_role(): void
    {
        $manager = $this->actAsManager();

        Livewire::test(Roles::class)->call('edit', $manager->role_id)
            ->set('permissions', ['view_emails', 'manage_users', 'manage_roles', 'manage_api_keys'])
            ->call('save')->assertHasErrors('permissions.3');

        $this->assertFalse($manager->fresh()->hasPermission('manage_api_keys'));
    }

    public function test_a_manager_cannot_touch_a_stronger_role(): void
    {
        $this->actAsManager();
        $stronger = $this->role('Stronger', ['view_emails', 'manage_settings']);

        foreach ([$stronger, Role::owner()] as $role) {
            foreach (['edit', 'duplicate', 'delete'] as $action) {
                Livewire::test(Roles::class)->call($action, $role->id)->assertForbidden();
            }
            $this->assertNotNull($role->fresh());
        }

        // Raised while the form was open.
        $weaker = $this->role('Weaker', ['view_emails']);
        $form = Livewire::test(Roles::class)->call('edit', $weaker->id)->set('permissions', []);
        $weaker->update(['permissions' => ['manage_settings']]);
        $form->call('save')->assertForbidden();
        $this->assertSame(['manage_settings'], $weaker->fresh()->permissions);
    }

    public function test_the_edited_role_cannot_be_swapped_from_the_browser(): void
    {
        $manager = $this->actAsManager();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(Roles::class)->call('edit', $manager->role_id)->set('editingId', Role::owner()->id);
    }

    public function test_the_role_editor_lists_only_own_permissions(): void
    {
        $this->actAsManager();

        Livewire::test(Roles::class)->call('create')
            ->assertSet('permissions', ['view_emails'])
            ->assertSeeHtml('value="view_emails"')
            ->assertDontSeeHtml('value="manage_settings"')
            ->call('toggleGroup', 'Administration')
            ->assertSet('permissions', ['view_emails', 'manage_users', 'manage_roles']);
    }

    public function test_an_owner_manages_every_role_but_the_owner_role(): void
    {
        $this->actingAs($this->owner());
        $role = $this->role('Stronger', ['manage_settings']);

        Livewire::test(Roles::class)->call('edit', $role->id)->set('permissions', ['manage_settings', 'manage_providers'])->call('save')->assertHasNoErrors();
        $this->assertSame(['manage_providers', 'manage_settings'], $role->fresh()->permissions);

        Livewire::test(Roles::class)->call('duplicate', Role::owner()->id)->assertSet('name', 'Owner copy');
        Livewire::test(Roles::class)->call('edit', Role::owner()->id)->assertForbidden();
        Livewire::test(Roles::class)->call('delete', $role->id);
        $this->assertNull($role->fresh());
    }
}
