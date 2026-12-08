<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\RevokedSession;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventorySessionRevocationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductSeeder::class);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'admin_role' => 'staff',
            'admin_permissions' => [
                'dashboard.view',
                'inventory.manage',
            ],
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        $this->variant = ProductVariant::query()
            ->where('sku', 'VTB-TEE-PNK-S')
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Test Helpers
    |--------------------------------------------------------------------------
    */

   private function signIn(?User $user = null): string
{
    $user = $user ?? $this->admin;

    $session = $this->app['session.store'];

    $session->start();

    $session->regenerate(true);

    $sessionId = $session->getId();

    $this->actingAs($user, 'web')
        ->withSession([
            Auth::guard('web')->getName() => $user->id,
            'security_version' => $user->security_version,
            'security_user_id' => $user->id,
        ]);

    $this->withCookie(
        config('session.cookie'),
        $sessionId
    );

    $this->withCredentials();

    return $sessionId;
}
    private function revokeSession(
        string $sessionId,
        ?User $user = null
    ): RevokedSession {

        $user = $user ?? $this->admin;

        return RevokedSession::create([
            'user_id' => $user->id,
            'session_hash' => hash('sha256', $sessionId),
            'revoked_at' => now(),
            'expires_at' => now()->addHours(2),
        ]);
    }

    private function adjustmentUrl(): string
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
            'quantity' => 10,
            'reason' => 'Session revocation security test',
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

    /*
    |--------------------------------------------------------------------------
    | Test 1: Valid Session
    |--------------------------------------------------------------------------
    */

    public function test_valid_session_can_access_inventory(): void
    {
        $this->signIn();

        $this->get(route('admin.inventory.index'))
            ->assertOk();

        $this->assertAuthenticatedAs(
            $this->admin,
            'web'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Revoked Session Dashboard Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_cannot_access_inventory_dashboard(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->get(route('admin.inventory.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Inventory Details Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_cannot_view_inventory_details(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->get(
            route(
                'admin.inventory.show',
                $this->variant
            )
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Inventory Movement History Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_cannot_view_inventory_movements(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->get(
            route('admin.inventory.movements')
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: CSV Export Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_cannot_export_inventory(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->get(
            route('admin.inventory.export')
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Stock Adjustment Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_cannot_adjust_stock(): void
    {
        $stock = (int) $this->variant->stock;

        $reserved = (int) $this->variant->reserved_stock;

        $movements = InventoryMovement::count();

        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->post(
            $this->adjustmentUrl(),
            $this->adjustmentPayload()
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');

        $this->assertInventoryUnchanged(
            $stock,
            $reserved,
            $movements
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Revoked JSON Session
    |--------------------------------------------------------------------------
    */

    public function test_revoked_json_session_returns_unauthorized(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->getJson(
            route('admin.inventory.index')
        )->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' =>
                    'Your session has expired. Please sign in again.',
            ]);

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Revoked JSON Stock Adjustment
    |--------------------------------------------------------------------------
    */

    public function test_revoked_json_session_cannot_modify_stock(): void
    {
        $stock = (int) $this->variant->stock;

        $reserved = (int) $this->variant->reserved_stock;

        $movements = InventoryMovement::count();

        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $this->postJson(
            $this->adjustmentUrl(),
            $this->adjustmentPayload()
        )->assertUnauthorized()
            ->assertJson([
                'success' => false,
            ]);

        $this->assertGuest('web');

        $this->assertInventoryUnchanged(
            $stock,
            $reserved,
            $movements
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Session Security Data Is Removed
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_removes_security_session_data(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $response = $this->get(
            route('admin.inventory.index')
        );

        $response->assertRedirect(
            route('admin.login')
        );

        $response->assertSessionMissing(
            'security_version'
        );

        $response->assertSessionMissing(
            'security_user_id'
        );

        $this->assertGuest('web');

        $this->assertNotSame(
            $sessionId,
            $this->app['session.store']->getId()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Another Session Remains Valid
    |--------------------------------------------------------------------------
    */

    public function test_revoking_another_session_does_not_block_valid_session(): void
    {
        $currentSessionId = $this->signIn();

        $otherSessionId = Str::random(40);

        $this->assertNotSame(
            $currentSessionId,
            $otherSessionId
        );

        $this->revokeSession($otherSessionId);

        $this->get(
            route('admin.inventory.index')
        )->assertOk();

        $this->assertAuthenticatedAs(
            $this->admin,
            'web'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Other Administrators Remain Unaffected
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_does_not_block_other_administrators(): void
    {
        $otherAdmin = User::factory()->create([
            'role' => 'admin',
            'admin_role' => 'staff',
            'admin_permissions' => [
                'inventory.manage',
            ],
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        $this->revokeSession(
            Str::random(40),
            $otherAdmin
        );

        $this->signIn();

        $this->get(
            route('admin.inventory.index')
        )->assertOk();

        $this->assertAuthenticatedAs(
            $this->admin,
            'web'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Revocation After Successful Access
    |--------------------------------------------------------------------------
    */

    public function test_session_revocation_blocks_subsequent_requests(): void
    {
        $this->signIn();

        $this->get(
            route('admin.inventory.index')
        )->assertOk();

        $sessionId = $this->app['session.store']->getId();

        $this->revokeSession($sessionId);

        $this->get(
            route('admin.inventory.index')
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: New Session After Revocation
    |--------------------------------------------------------------------------
    */

    public function test_new_session_can_access_inventory_after_old_session_is_revoked(): void
    {
        $oldSessionId = $this->signIn();

        $this->revokeSession($oldSessionId);

        $this->get(
            route('admin.inventory.index')
        )->assertRedirect(route('admin.login'));

        $this->assertGuest('web');

        $newSessionId = $this->signIn();

        $this->assertNotSame(
            $oldSessionId,
            $newSessionId
        );

        $this->get(
            route('admin.inventory.index')
        )->assertOk();

        $this->assertAuthenticatedAs(
            $this->admin,
            'web'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Session Hash Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_stores_hash_and_hides_it_from_serialization(): void
    {
        $sessionId = $this->signIn();

        $revocation = $this->revokeSession(
            $sessionId
        );

        $this->assertSame(
            hash('sha256', $sessionId),
            $revocation->session_hash
        );

        $this->assertSame(
            64,
            strlen($revocation->session_hash)
        );

        $this->assertNotSame(
            $sessionId,
            $revocation->session_hash
        );

        $this->assertArrayNotHasKey(
            'session_hash',
            $revocation->toArray()
        );

        $this->assertDatabaseHas(
            'revoked_sessions',
            [
                'user_id' => $this->admin->id,
                'session_hash' => hash(
                    'sha256',
                    $sessionId
                ),
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Revoked Response Cache Protection
    |--------------------------------------------------------------------------
    */

    public function test_revoked_session_response_is_not_cacheable(): void
    {
        $sessionId = $this->signIn();

        $this->revokeSession($sessionId);

        $response = $this->getJson(
            route('admin.inventory.index')
        );

        $response->assertUnauthorized();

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

    /*
    |--------------------------------------------------------------------------
    | Test 16: Revocation Record Is Preserved
    |--------------------------------------------------------------------------
    */

    public function test_revocation_record_remains_after_rejected_request(): void
    {
        $sessionId = $this->signIn();

        $revocation = $this->revokeSession(
            $sessionId
        );

        $this->get(
            route('admin.inventory.index')
        )->assertRedirect(route('admin.login'));

        $this->assertDatabaseHas(
            'revoked_sessions',
            [
                'id' => $revocation->id,
                'user_id' => $this->admin->id,
                'session_hash' => hash(
                    'sha256',
                    $sessionId
                ),
            ]
        );
    }
}