<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\FulfillmentStatus;
use App\Models\User;

class ShippingManagementTest extends OrderTestCase
{
    private function preparePackedOrder(): void
    {
        $this->confirmPayment();

        $this->authenticateUser($this->admin);

        foreach ([
            FulfillmentStatus::Preparing,
            FulfillmentStatus::Packed,
        ] as $status) {

            $this->updateFulfillment($status)
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->order->refresh();
    }

    private function shippingAdmin(): User
    {
        return $this->createAdministrator([
            'dashboard.view',
            'shipping.manage',
        ]);
    }

    private function updateTracking(array $data = [])
    {
        return $this->from(
            route('admin.shipping.shipments.show', $this->order)
        )->patch(
            route(
                'admin.shipping.shipments.tracking.update',
                $this->order
            ),
            array_merge([
                'courier_name' => 'VTB Test Courier',
                'tracking_number' => 'VTB-TEST-001',
                'tracking_url' => 'https://example.com/tracking/001',
            ], $data)
        );
    }

    private function updateShipmentStatus(
        FulfillmentStatus $status,
        ?string $reason = null
    ) {
        return $this->from(
            route('admin.shipping.shipments.show', $this->order)
        )->patch(
            route(
                'admin.shipping.shipments.status.update',
                $this->order
            ),
            [
                'fulfillment_status' => $status->value,
                'reason' => $reason,
            ]
        );
    }

    private function prepareDispatchedOrder(): void
    {
        $this->preparePackedOrder();

        $this->authenticateUser(
            $this->shippingAdmin()
        );

        $this->updateTracking()
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        foreach ([
            FulfillmentStatus::AwaitingDispatch,
            FulfillmentStatus::Shipped,
        ] as $status) {

            $this->updateShipmentStatus($status)
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->order->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Shipping Dashboard Authorization
    |--------------------------------------------------------------------------
    */

    public function test_shipping_admin_can_access_dashboard(): void
    {
        $this->authenticateUser(
            $this->shippingAdmin()
        );

        $this->get(route('admin.shipping.index'))
            ->assertOk()
            ->assertViewIs('admin.shipping.index');

        $this->get(route('admin.shipping.zones'))
            ->assertOk();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Unauthorized Shipping Operations
    |--------------------------------------------------------------------------
    */

    public function test_unauthorized_shipping_operations_are_blocked(): void
    {
        $this->preparePackedOrder();

        $unauthorizedAdmin = $this->createAdministrator([
            'dashboard.view',
        ]);

        $this->authenticateUser($unauthorizedAdmin);

        $this->get(route('admin.shipping.index'))
            ->assertForbidden();

        $this->get(
            route('admin.shipping.shipments.show', $this->order)
        )->assertForbidden();

        $this->updateTracking()
            ->assertForbidden();

        $this->updateShipmentStatus(
            FulfillmentStatus::AwaitingDispatch
        )->assertForbidden();

        $this->assertNull(
            $this->order->fresh()->courier_name
        );

        $this->assertSame(
            FulfillmentStatus::Packed,
            $this->order->fresh()->fulfillment_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Courier Assignment
    |--------------------------------------------------------------------------
    */

    public function test_shipping_admin_can_assign_courier(): void
    {
        $this->preparePackedOrder();

        $admin = $this->shippingAdmin();

        $this->authenticateUser($admin);

        $this->updateTracking()
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = $this->order->fresh();

        $this->assertSame(
            'VTB Test Courier',
            $order->courier_name
        );

        $this->assertSame(
            'VTB-TEST-001',
            $order->tracking_number
        );

        $this->assertSame(
            'https://example.com/tracking/001',
            $order->tracking_url
        );

        $this->assertDatabaseHas(
            'admin_activity_logs',
            [
                'actor_id' => $admin->id,
                'action' => 'shipping.tracking.updated',
            ]
        );

        $this->get(
            route('admin.shipping.shipments.show', $this->order)
        )
            ->assertOk()
            ->assertSee('VTB Test Courier')
            ->assertSee('VTB-TEST-001');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Courier Required Across Both Interfaces
    |--------------------------------------------------------------------------
    */

    public function test_dispatch_without_courier_is_rejected(): void
    {
        $this->preparePackedOrder();

        $this->updateFulfillment(
            FulfillmentStatus::AwaitingDispatch
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Attempt dispatch through Orders.

        $this->updateFulfillment(
            FulfillmentStatus::Shipped
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertSame(
            FulfillmentStatus::AwaitingDispatch,
            $this->order->fresh()->fulfillment_status
        );

        // Attempt dispatch through Shipping.

        $this->authenticateUser(
            $this->shippingAdmin()
        );

        $this->updateShipmentStatus(
            FulfillmentStatus::Shipped
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertSame(
            FulfillmentStatus::AwaitingDispatch,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertNull(
            $this->order->fresh()->shipped_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Invalid Tracking URL
    |--------------------------------------------------------------------------
    */

    public function test_invalid_tracking_urls_are_rejected(): void
    {
        $this->preparePackedOrder();

        $this->authenticateUser(
            $this->shippingAdmin()
        );

        foreach ([
            'javascript:alert(1)',
            'http://example.com/tracking',
            'https://username:password@example.com/tracking',
        ] as $url) {

            $this->updateTracking([
                'tracking_url' => $url,
            ])
                ->assertRedirect()
                ->assertSessionHasErrors('tracking_url');
        }

        $this->assertNull(
            $this->order->fresh()->tracking_url
        );

        $this->assertNull(
            $this->order->fresh()->courier_name
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Invalid Shipment Transition
    |--------------------------------------------------------------------------
    */

    public function test_shipping_admin_cannot_skip_delivery_stages(): void
    {
        $this->preparePackedOrder();

        $this->authenticateUser(
            $this->shippingAdmin()
        );

        $this->updateTracking()
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->updateShipmentStatus(
            FulfillmentStatus::Delivered
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertSame(
            FulfillmentStatus::Packed,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertNull(
            $this->order->fresh()->delivered_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Failed Delivery and Retry
    |--------------------------------------------------------------------------
    */

    public function test_failed_delivery_requires_reason_and_can_be_retried(): void
    {
        $this->prepareDispatchedOrder();

        $this->updateShipmentStatus(
            FulfillmentStatus::DeliveryFailed
        )
            ->assertRedirect()
            ->assertSessionHasErrors('reason');

        $this->assertSame(
            FulfillmentStatus::Shipped,
            $this->order->fresh()->fulfillment_status
        );

        $this->updateShipmentStatus(
            FulfillmentStatus::DeliveryFailed,
            'Customer unavailable.'
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            FulfillmentStatus::DeliveryFailed,
            $this->order->fresh()->fulfillment_status
        );

        $this->updateShipmentStatus(
            FulfillmentStatus::AwaitingDispatch
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            FulfillmentStatus::AwaitingDispatch,
            $this->order->fresh()->fulfillment_status
        );

        $this->updateShipmentStatus(
            FulfillmentStatus::Shipped
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            FulfillmentStatus::Shipped,
            $this->order->fresh()->fulfillment_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Complete Delivery and Protect Inventory
    |--------------------------------------------------------------------------
    */

    public function test_completed_delivery_protects_inventory_and_tracking(): void
    {
        $this->prepareDispatchedOrder();

        $stockBefore = (int) $this->variant->fresh()->stock;

        $movementsBefore = $this->order
            ->inventoryMovements()
            ->count();

        foreach ([
            FulfillmentStatus::OutForDelivery,
            FulfillmentStatus::Delivered,
        ] as $status) {

            $this->updateShipmentStatus($status)
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $order = $this->order->fresh();

        $this->assertSame(
            OrderStatus::Completed,
            $order->status
        );

        $this->assertSame(
            FulfillmentStatus::Delivered,
            $order->fulfillment_status
        );

        $this->assertNotNull(
            $order->delivered_at
        );

        $this->assertSame(
            $stockBefore,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );

        $this->assertSame(
            $movementsBefore,
            $order->inventoryMovements()->count()
        );

        $this->updateTracking([
            'courier_name' => 'Another Courier',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertSame(
            'VTB Test Courier',
            $this->order->fresh()->courier_name
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Customer Tracking Visibility
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_view_own_tracking_information(): void
    {
        $this->prepareDispatchedOrder();

        $this->authenticateUser($this->customer);

        $this->get(
            route(
                'account.orders.show',
                $this->order->public_id
            )
        )
            ->assertOk()
            ->assertSee('VTB Test Courier')
            ->assertSee('VTB-TEST-001')
            ->assertSee('Track with delivery partner');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Customer Order Privacy
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_view_another_customers_shipment(): void
    {
        $this->prepareDispatchedOrder();

        $anotherCustomer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        $this->authenticateUser($anotherCustomer);

        $this->get(
            route(
                'account.orders.show',
                $this->order->public_id
            )
        )->assertNotFound();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Automatic Shipping Configuration
    |--------------------------------------------------------------------------
    */

    public function test_automatic_shipping_requires_valid_configuration(): void
    {
        $this->authenticateUser(
            $this->shippingAdmin()
        );

        $this->from(
            route('admin.shipping.zones')
        )->patch(
            route('admin.shipping.settings.update'),
            [
                'automatic_shipping_enabled' => '1',
                'manual_shipping_message' =>
                    'Delivery charges are arranged separately.',
            ]
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertDatabaseHas(
            'store_settings',
            [
                'key' => 'automatic_shipping_enabled',
                'value' => 'false',
            ]
        );
    }
}