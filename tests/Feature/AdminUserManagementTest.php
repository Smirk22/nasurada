<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username, string $email): User
    {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => $role,
        ]);
    }

    public function test_regular_admin_sees_managed_by_super_admin_for_admin_accounts(): void
    {
        $admin = $this->makeUser('Admin', 'admin-manager', 'admin-manager@example.com');
        $targetAdmin = $this->makeUser('Admin', 'admin-target', 'admin-target@example.com');

        $this->actingAs($admin)
            ->get('/adashboard')
            ->assertOk()
            ->assertViewHas('actorIsSuperAdmin', false)
            ->assertSee('Managed by Super Admin')
            ->assertDontSee(route('admin.users.destroy', $targetAdmin->id), false);
    }

    public function test_super_admin_can_edit_delete_and_reset_admin_accounts_from_admin_dashboard(): void
    {
        $superAdmin = $this->makeUser('SuperAdmin', 'super-manager', 'super-manager@example.com');
        $targetAdmin = $this->makeUser('Admin', 'admin-target', 'admin-target@example.com');
        $anotherAdmin = $this->makeUser('Admin', 'admin-target-two', 'admin-target-two@example.com');

        $this->actingAs($superAdmin)
            ->get('/adashboard')
            ->assertOk()
            ->assertViewHas('actorIsSuperAdmin', true)
            ->assertDontSee('Managed by Super Admin')
            ->assertSee('Edit Role')
            ->assertSee(route('admin.users.destroy', $targetAdmin->id), false);

        $this->actingAs($superAdmin)
            ->put(route('admin.users.update', $targetAdmin), [
                'name' => 'Updated Admin',
                'username' => 'admin-target',
                'email' => 'admin-target@example.com',
                'role' => 'Admin',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $targetAdmin->refresh();
        $this->assertSame('Updated Admin', $targetAdmin->name);
        $this->assertSame('Admin', $targetAdmin->role);

        $this->actingAs($superAdmin)
            ->post(route('admin.users.temporary-password', $targetAdmin))
            ->assertRedirect();

        $this->assertNotNull($targetAdmin->fresh()->temporary_password);

        $this->actingAs($superAdmin)
            ->delete(route('admin.users.destroy', $anotherAdmin))
            ->assertRedirect();

        $this->assertDatabaseMissing('accounts', ['id' => $anotherAdmin->id]);
    }

    public function test_super_admin_can_create_an_admin_account_from_admin_dashboard(): void
    {
        $superAdmin = $this->makeUser('SuperAdmin', 'super-manager', 'super-manager@example.com');

        $this->actingAs($superAdmin)
            ->post(route('admin.users.store'), [
                'name' => 'New Admin',
                'username' => 'new-admin',
                'email' => 'new-admin@example.com',
                'password' => 'Str0ngPass!2026X',
                'role' => 'Admin',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('accounts', [
            'username' => 'new-admin',
            'role' => 'Admin',
        ]);
    }

    public function test_regular_admin_cannot_edit_or_delete_admin_accounts(): void
    {
        $admin = $this->makeUser('Admin', 'admin-manager', 'admin-manager@example.com');
        $targetAdmin = $this->makeUser('Admin', 'admin-target', 'admin-target@example.com');

        // Trying to keep the Admin role is rejected by validation.
        $this->actingAs($admin)
            ->put(route('admin.users.update', $targetAdmin), [
                'name' => 'Hacked',
                'username' => 'admin-target',
                'email' => 'admin-target@example.com',
                'role' => 'Admin',
            ])
            ->assertSessionHasErrors('role');

        // Even changing the role is blocked by the controller guard.
        $this->actingAs($admin)
            ->put(route('admin.users.update', $targetAdmin), [
                'name' => 'Hacked',
                'username' => 'admin-target',
                'email' => 'admin-target@example.com',
                'role' => 'Registrar',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $targetAdmin))
            ->assertForbidden();

        $targetAdmin->refresh();
        $this->assertSame('Admin', $targetAdmin->role);
        $this->assertSame('Admin-target', $targetAdmin->name);
    }
}
