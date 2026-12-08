<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class InventoryAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductSeeder::class);

        $this->variant = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '>=', 5)
            ->where('reserved_stock', 0)
            ->orderBy('id')
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Test Helpers
    |--------------------------------------------------------------------------
    */

    private function createAdmin(
        string $adminRole = 'staff',
        array $permissions = [],
        bool $active = true,
        bool $verified = true
    ): User {

        return User::factory()->create([
            'role' => 'admin',
            'admin_role' => $adminRole,
            'admin_permissions' => $permissions,
            'is_active' => $active,
            'email_verified_at' => $verified ? now() : null,
            'security_version' => 1,
        ]);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')
            ->withSession([
                'security_version' => $user->security_version,
                'security_user_id' => $user->id,
            ]);
    }

    private function inventoryRoutes(): array
    {
        return [
            route('admin.inventory.index'),
            route('admin.inventory.movements'),
            route('admin.inventory.export'),
            route('admin.inventory.show', $this->variant),
        ];
    }

    private function adjustmentRoute(): string
    {
        return route(
            'admin.inventory.adjust',
            $this->variant
        );
    }

    private function adjustmentPayload(): array
    {
        return [
            'type' => 'restock',
            'quantity' => 5,
            'reason' => 'Automated authorization test',
            'operation_id' => (string) Str::uuid(),
        ];
    }

    private function assertInventoryUnchanged(
        int $stock,
        int $reserved,
        int $movements
    ): void {

        $variant = $this->variant->fresh();

        $this->assertSame(
            $stock,
            (int) $variant->stock
        );

        $this->assertSame(
            $reserved,
            (int) $variant->reserved_stock
        );

        $this->assertDatabaseCount(
            'inventory_movements',
            $movements
        );
    }

    private function assertInventoryAccessDenied(): void
    {
        $stock = (int) $this->variant->fresh()->stock;

        $reserved = (int) $this->variant
            ->fresh()
            ->reserved_stock;

        $movements = InventoryMovement::count();

        foreach ($this->inventoryRoutes() as $url) {

            $this->get($url)
                ->assertForbidden();
        }

        $this->post(
            $this->adjustmentRoute(),
            $this->adjustmentPayload()
        )->assertForbidden();

        $this->assertInventoryUnchanged(
            $stock,
            $reserved,
            $movements
        );
    }

    private function assertInventoryAccessAllowed(): void
    {
        foreach ($this->inventoryRoutes() as $url) {

            $this->get($url)
                ->assertOk();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Guest Protection
    |--------------------------------------------------------------------------
    */

    public function test_guest_cannot_access_inventory(): void
    {
        $stock = (int) $this->variant->stock;

        $reserved = (int) $this->variant->reserved_stock;

        $movements = InventoryMovement::count();

        foreach ($this->inventoryRoutes() as $url) {

            $this->get($url)
                ->assertRedirect(route('admin.login'));
        }

        $this->post(
            $this->adjustmentRoute(),
            $this->adjustmentPayload()
        )->assertRedirect(route('admin.login'));

        $this->assertInventoryUnchanged(
            $stock,
            $reserved,
            $movements
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Customer Protection
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_access_inventory(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        $this->signIn($customer);

        $this->assertInventoryAccessDenied();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Owner Authorization
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_access_inventory(): void
    {
        $owner = $this->createAdmin('owner');

        $this->signIn($owner);

        $this->assertInventoryAccessAllowed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Administrator Authorization
    |--------------------------------------------------------------------------
    */

    public function test_administrator_with_permission_can_access_inventory(): void
    {
        $admin = $this->createAdmin(
            'admin',
            ['inventory.manage']
        );

        $this->signIn($admin);

        $this->assertInventoryAccessAllowed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Staff Authorization
    |--------------------------------------------------------------------------
    */

    public function test_staff_with_permission_can_access_inventory(): void
    {
        $staff = $this->createAdmin(
            'staff',
            ['inventory.manage']
        );

        $this->signIn($staff);

        $this->assertInventoryAccessAllowed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Unauthorized Administrator
    |--------------------------------------------------------------------------
    */

    public function test_administrator_without_permission_is_denied(): void
    {
        $admin = $this->createAdmin(
            'admin',
            ['dashboard.view']
        );

        $this->signIn($admin);

        $this->assertInventoryAccessDenied();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Unauthorized Staff
    |--------------------------------------------------------------------------
    */

    public function test_staff_without_permission_is_denied(): void
    {
        $staff = $this->createAdmin(
            'staff',
            ['dashboard.view']
        );

        $this->signIn($staff);

        $this->assertInventoryAccessDenied();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Disabled Administrator
    |--------------------------------------------------------------------------
    */

    public function test_disabled_administrator_is_logged_out(): void
    {
        $admin = $this->createAdmin(
            'admin',
            ['inventory.manage'],
            false
        );

        $this->signIn($admin);

        $this->get(route('admin.inventory.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Disabled Administrator JSON Request
    |--------------------------------------------------------------------------
    */

    public function test_disabled_administrator_cannot_adjust_stock(): void
    {
        $admin = $this->createAdmin(
            'admin',
            ['inventory.manage'],
            false
        );

        $stock = (int) $this->variant->stock;

        $reserved = (int) $this->variant->reserved_stock;

        $movements = InventoryMovement::count();

        $this->signIn($admin);

        $this->postJson(
            $this->adjustmentRoute(),
            $this->adjustmentPayload()
        )->assertForbidden();

        $this->assertGuest('web');

        $this->assertInventoryUnchanged(
            $stock,
            $reserved,
            $movements
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Unverified Administrator
    |--------------------------------------------------------------------------
    */

    public function test_unverified_administrator_is_denied(): void
    {
        $admin = $this->createAdmin(
            'admin',
            ['inventory.manage'],
            true,
            false
        );

        $this->signIn($admin);

        $this->assertInventoryAccessDenied();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Missing Session Security Version
    |--------------------------------------------------------------------------
    */

    public function test_missing_security_version_terminates_session(): void
    {
        $admin = $this->createAdmin('owner');

        $this->actingAs($admin, 'web')
            ->withSession([
                'security_user_id' => $admin->id,
            ]);

        $this->get(route('admin.inventory.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Outdated Session Security Version
    |--------------------------------------------------------------------------
    */

    public function test_outdated_security_version_terminates_session(): void
    {
        $admin = $this->createAdmin('owner');

        $this->actingAs($admin, 'web')
            ->withSession([
                'security_version' => 0,
                'security_user_id' => $admin->id,
            ]);

        $this->get(route('admin.inventory.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Incorrect Session User
    |--------------------------------------------------------------------------
    */

    public function test_incorrect_session_user_id_terminates_session(): void
    {
        $admin = $this->createAdmin('owner');

        $this->actingAs($admin, 'web')
            ->withSession([
                'security_version' => $admin->security_version,
                'security_user_id' => $admin->id + 1000,
            ]);

        $this->get(route('admin.inventory.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Invalid JSON Session
    |--------------------------------------------------------------------------
    */

    public function test_invalid_json_session_returns_unauthorized(): void
    {
        $admin = $this->createAdmin('owner');

        $this->actingAs($admin, 'web')
            ->withSession([
                'security_version' => 0,
                'security_user_id' => $admin->id,
            ]);

        $this->getJson(route('admin.inventory.index'))
            ->assertUnauthorized();

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Permission Revocation
    |--------------------------------------------------------------------------
    */

    public function test_revoked_inventory_permission_blocks_existing_session(): void
    {
        $staff = $this->createAdmin(
            'staff',
            ['inventory.manage']
        );

        $this->signIn($staff);

        $this->get(route('admin.inventory.index'))
            ->assertOk();

        /*
        | Remove permission from the database while
        | retaining the existing session.
        */

        $staff->forceFill([
            'admin_permissions' => ['dashboard.view'],
        ])->saveOrFail();

        /*
        | Clear the cached authentication user so the
        | next request reloads it from the database.
        */

        Auth::guard('web')->forgetUser();

        $this->withSession([
            Auth::guard('web')->getName() => $staff->id,
        ]);

        $this->assertInventoryAccessDenied();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 16: Authorized Stock Adjustment
    |--------------------------------------------------------------------------
    */

    public function test_authorized_staff_can_adjust_stock(): void
    {
        $staff = $this->createAdmin(
            'staff',
            ['inventory.manage']
        );

        $this->signIn($staff);

        $originalStock = (int) $this->variant->stock;

        $originalReserved = (int) $this->variant
            ->reserved_stock;

        $payload = $this->adjustmentPayload();

        $this->post(
            $this->adjustmentRoute(),
            $payload
        )->assertRedirect(
            route('admin.inventory.show', $this->variant)
        )->assertSessionHas('success');

        $variant = $this->variant->fresh();

        $this->assertSame(
            $originalStock + 5,
            (int) $variant->stock
        );

        $this->assertSame(
            $originalReserved,
            (int) $variant->reserved_stock
        );

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'product_variant_id' => $variant->id,
                'type' => 'restock',
                'stock_change' => 5,
                'stock_before' => $originalStock,
                'stock_after' => $originalStock + 5,
                'performed_by' => $staff->id,
                'reason' => $payload['reason'],
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 17: Administrator Response Headers
    |--------------------------------------------------------------------------
    */

    public function test_inventory_pages_have_security_headers(): void
    {
        $owner = $this->createAdmin('owner');

        $this->signIn($owner);

        $response = $this->get(
            route('admin.inventory.index')
        );

        $response->assertOk();

        $response->assertHeader(
            'X-Robots-Tag',
            'noindex, nofollow'
        );

        $cacheControl = $response
            ->headers
            ->get('Cache-Control');

        $this->assertStringContainsString(
            'no-store',
            $cacheControl ?? ''
        );

        $this->assertStringContainsString(
            'private',
            $cacheControl ?? ''
        );
    }
}