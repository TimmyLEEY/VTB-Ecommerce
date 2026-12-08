<?php

declare(strict_types=1);


use App\Services\OrderService;
use App\Models\Order;
use App\Enums\InventoryMovementType;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Independent Inventory Testing Worker
|--------------------------------------------------------------------------
|
| This worker must only operate against the isolated vtb_testing database.
| It must never execute inventory operations against the main database.
|
*/

function workerOutput(array $data, int $exitCode = 0): never
{
    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    exit($exitCode);
}


/*
|--------------------------------------------------------------------------
| Wait For Synchronization Signal
|--------------------------------------------------------------------------
*/

function waitForWorkerSignal(
    string $signalFile,
    int $timeoutSeconds = 30
): void {

    $deadline = microtime(true) + $timeoutSeconds;

    while (true) {

        clearstatcache(true, $signalFile);

        if (is_file($signalFile)) {
            return;
        }

        if (microtime(true) >= $deadline) {
            throw new RuntimeException(
                'Worker synchronization timed out: '
                . basename($signalFile)
            );
        }

        usleep(10000);
    }
}

/*
|--------------------------------------------------------------------------
| Execute Operation With Optional Controlled Transaction
|--------------------------------------------------------------------------
*/

function executeControlledOperation(
    callable $operation,
    array $payload,
    string $barrierDirectory,
    string $workerId
): mixed {

    $holdTransaction =
        ($payload['hold_transaction'] ?? false) === true;

    /*
    |--------------------------------------------------------------------------
    | Preserve Existing Simultaneous Mode
    |--------------------------------------------------------------------------
    */

    if (!$holdTransaction) {
        return $operation();
    }

    /*
    |--------------------------------------------------------------------------
    | Controlled Transaction Mode
    |--------------------------------------------------------------------------
    */

    $connection = DB::connection();

    if ($connection->transactionLevel() !== 0) {
        throw new RuntimeException(
            'Controlled operation requires a clean transaction.'
        );
    }

    $completedFile = $barrierDirectory
        . DIRECTORY_SEPARATOR
        . $workerId
        . '.operation-completed';

    $commitFile = $barrierDirectory
        . DIRECTORY_SEPARATOR
        . $workerId
        . '.commit.signal';

    $connection->beginTransaction();

    try {

        /*
        |--------------------------------------------------------------------------
        | Execute Actual Production Service
        |--------------------------------------------------------------------------
        */

        $result = $operation();

        if ($connection->transactionLevel() !== 1) {
            throw new RuntimeException(
                'Unexpected controlled transaction level.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Signal Successful Operation Before Commit
        |--------------------------------------------------------------------------
        */

        $written = file_put_contents(
            $completedFile,
            json_encode([
                'worker_id' => $workerId,
                'process_id' => getmypid(),
                'transaction_level' =>
                    $connection->transactionLevel(),
                'completed_at' => microtime(true),
            ], JSON_THROW_ON_ERROR),
            LOCK_EX
        );

        if ($written === false) {
            throw new RuntimeException(
                'Unable to signal completed operation.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Retain Database Locks Until Coordinator Approval
        |--------------------------------------------------------------------------
        */

        waitForWorkerSignal(
            $commitFile,
            30
        );

        /*
        |--------------------------------------------------------------------------
        | Commit Controlled Transaction
        |--------------------------------------------------------------------------
        */

        $connection->commit();

        return $result;

    } catch (Throwable $exception) {

        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }

        throw $exception;
    }
}

try {

    /*
    |--------------------------------------------------------------------------
    | Pre-bootstrap Safety Checks
    |--------------------------------------------------------------------------
    */

    if (PHP_SAPI !== 'cli') {
        throw new RuntimeException(
            'Inventory worker must run from the command line.'
        );
    }

    if (getenv('APP_ENV') !== 'testing') {
        throw new RuntimeException(
            'Unsafe environment. APP_ENV must be testing.'
        );
    }

    if (getenv('DB_CONNECTION') !== 'mysql') {
        throw new RuntimeException(
            'Unsafe database driver. MySQL is required.'
        );
    }

    if (getenv('DB_DATABASE') !== 'vtb_testing') {
        throw new RuntimeException(
            'Unsafe database. Only vtb_testing is permitted.'
        );
    }

    if (!empty(getenv('DB_URL'))) {
        throw new RuntimeException(
            'Database URL overrides are not permitted.'
        );
    }

    $root = dirname(__DIR__, 3);

    if (is_file($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException(
            'Cached configuration detected. Run php artisan optimize:clear.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Bootstrap Laravel
    |--------------------------------------------------------------------------
    */

    require $root . '/vendor/autoload.php';

    $app = require $root . '/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    /*
    |--------------------------------------------------------------------------
    | Verify Laravel Configuration
    |--------------------------------------------------------------------------
    */

    if (!$app->environment('testing')) {
        throw new RuntimeException(
            'Laravel is not running in the testing environment.'
        );
    }

    $connectionName = config('database.default');

    if ($connectionName !== 'mysql') {
        throw new RuntimeException(
            'Unexpected default database connection.'
        );
    }

    if (
        config("database.connections.{$connectionName}.database")
        !== 'vtb_testing'
    ) {
        throw new RuntimeException(
            'Laravel database configuration is unsafe.'
        );
    }

    if (!empty(
        config("database.connections.{$connectionName}.url")
    )) {
        throw new RuntimeException(
            'Unexpected database URL configuration.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Actual MySQL Database
    |--------------------------------------------------------------------------
    */

    $connection = DB::connection();

    $database = $connection->selectOne(
        'SELECT DATABASE() AS database_name',
        [],
        false
    );

    if (
        $connection->getDriverName() !== 'mysql'
        || ($database->database_name ?? null) !== 'vtb_testing'
    ) {
        throw new RuntimeException(
            'Actual database connection failed safety verification.'
        );
    }

    Http::preventStrayRequests();

    /*
|--------------------------------------------------------------------------
| Checkout Testing Configuration
|--------------------------------------------------------------------------
*/

config([
    'checkout.reservation_minutes' => 30,
    'checkout.currency' => 'NGN',
]);

    /*
    |--------------------------------------------------------------------------
    | Read Worker Instructions
    |--------------------------------------------------------------------------
    */

    $encodedPayload = $argv[1] ?? null;

    if (!$encodedPayload) {
        throw new InvalidArgumentException(
            'Worker payload is missing.'
        );
    }

    $decodedPayload = base64_decode(
        $encodedPayload,
        true
    );

    if ($decodedPayload === false) {
        throw new InvalidArgumentException(
            'Invalid worker payload encoding.'
        );
    }

    $payload = json_decode(
        $decodedPayload,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($payload)) {
        throw new InvalidArgumentException(
            'Worker payload must be an array.'
        );
    }

    $action = $payload['action'] ?? null;

    /*
    |--------------------------------------------------------------------------
    | Connection Verification Action
    |--------------------------------------------------------------------------
    */

    if ($action === 'ping') {

        $mysqlConnection = $connection->selectOne(
            'SELECT CONNECTION_ID() AS connection_id',
            [],
            false
        );

        workerOutput([
            'success' => true,
            'action' => 'ping',
            'environment' => $app->environment(),
            'database' => $database->database_name,
            'process_id' => getmypid(),
            'connection_id' => (int)
                $mysqlConnection->connection_id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Supported Operations
    |--------------------------------------------------------------------------
    */
if (!in_array(
    $action,
    [
        'adjust_stock',
        'create_order',
    ],
    true
)) {
    throw new InvalidArgumentException(
        'Unsupported worker action.'
    );
}

    /*
    |--------------------------------------------------------------------------
    | Worker Synchronization
    |--------------------------------------------------------------------------
    */

    $barrierDirectory = $payload['barrier_directory'] ?? null;

    $workerId = $payload['worker_id'] ?? null;

    if (
        !is_string($barrierDirectory)
        || !is_dir($barrierDirectory)
    ) {
        throw new InvalidArgumentException(
            'Invalid synchronization directory.'
        );
    }

    if (
        !is_string($workerId)
        || !preg_match('/^[a-zA-Z0-9_-]+$/', $workerId)
    ) {
        throw new InvalidArgumentException(
            'Invalid worker identifier.'
        );
    }

    $readyFile = $barrierDirectory
        . DIRECTORY_SEPARATOR
        . $workerId
        . '.ready';

   $individualStart =
    ($payload['individual_start'] ?? false) === true;

$startFile = $barrierDirectory
    . DIRECTORY_SEPARATOR
    . (
        $individualStart
            ? $workerId . '.start.signal'
            : 'start.signal'
    );

    $attemptFile = $barrierDirectory
        . DIRECTORY_SEPARATOR
        . $workerId
        . '.attempting';

    /*
    |--------------------------------------------------------------------------
    | Retrieve Independent MySQL Connection ID
    |--------------------------------------------------------------------------
    */

    $mysqlConnection = $connection->selectOne(
        'SELECT CONNECTION_ID() AS connection_id',
        [],
        false
    );

    $connectionId = (int) $mysqlConnection->connection_id;

    /*
    |--------------------------------------------------------------------------
    | Signal Worker Readiness
    |--------------------------------------------------------------------------
    */

    $readyWritten = file_put_contents(
        $readyFile,
        json_encode([
            'process_id' => getmypid(),
            'connection_id' => $connectionId,
        ], JSON_THROW_ON_ERROR),
        LOCK_EX
    );

    if ($readyWritten === false) {
        throw new RuntimeException(
            'Unable to create worker readiness file.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Wait For Coordinator Start Signal
    |--------------------------------------------------------------------------
    */

   waitForWorkerSignal(
    $startFile,
    60
);

    /*
    |--------------------------------------------------------------------------
    | Execute Inventory Adjustment
    |--------------------------------------------------------------------------
    */

    if ($action === 'adjust_stock') {

        $variant = ProductVariant::query()
            ->findOrFail($payload['variant_id']);

        $admin = User::query()
            ->findOrFail($payload['admin_id']);

        /*
        |--------------------------------------------------------------------------
        | Verify Administrator Permission
        |--------------------------------------------------------------------------
        */

        if (!$admin->hasAdminPermission('inventory.manage')) {
            throw new RuntimeException(
                'Worker administrator lacks inventory permission.'
            );
        }

        $type = InventoryMovementType::from(
            $payload['type']
        );

        /*
        |--------------------------------------------------------------------------
        | Signal Inventory Adjustment Attempt
        |--------------------------------------------------------------------------
        |
        | The coordinator waits for this signal before releasing its
        | product variant database lock.
        |
        */

        $startedAt = microtime(true);

        $attemptWritten = file_put_contents(
            $attemptFile,
            json_encode([
                'worker_id' => $workerId,
                'process_id' => getmypid(),
                'connection_id' => $connectionId,
                'variant_id' => $variant->id,
                'started_at' => $startedAt,
            ], JSON_THROW_ON_ERROR),
            LOCK_EX
        );

        if ($attemptWritten === false) {
            throw new RuntimeException(
                'Unable to signal inventory adjustment attempt.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Perform Real Inventory Service Operation
        |--------------------------------------------------------------------------
        */

       $movement = executeControlledOperation(

    operation: fn () => app(InventoryService::class)
        ->adjustStock(
            variant: $variant,

            quantityChange: (int)
                $payload['quantity_change'],

            type: $type,

            admin: $admin,

            reason: $payload['reason'],

            operationId: $payload['operation_id']
        ),

    payload: $payload,

    barrierDirectory: $barrierDirectory,

    workerId: $workerId
);

        /*
        |--------------------------------------------------------------------------
        | Return Successful Worker Result
        |--------------------------------------------------------------------------
        */

        workerOutput([
            'success' => true,
            'action' => $action,
            'worker_id' => $workerId,
            'process_id' => getmypid(),
            'connection_id' => $connectionId,
            'movement_id' => $movement->id,
            'stock_before' => (int)
                $movement->stock_before,
            'stock_after' => (int)
                $movement->stock_after,
            'reserved_before' => (int)
                $movement->reserved_before,
            'reserved_after' => (int)
                $movement->reserved_after,
            'started_at' => $startedAt,
            'finished_at' => microtime(true),
        ]);
    }

    /*
|--------------------------------------------------------------------------
| Execute Customer Checkout
|--------------------------------------------------------------------------
*/

if ($action === 'create_order') {

    /*
    |--------------------------------------------------------------------------
    | Load Independent Customer Account
    |--------------------------------------------------------------------------
    */

    $customer = User::query()
        ->findOrFail($payload['customer_id']);

    if (
        !$customer->isActive()
        || !$customer->isCustomer()
        || !$customer->hasVerifiedEmail()
    ) {
        throw new RuntimeException(
            'Worker customer is not eligible for checkout.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Checkout Payload
    |--------------------------------------------------------------------------
    */

    $addressId = (int) ($payload['address_id'] ?? 0);

    $checkoutToken = $payload['checkout_token'] ?? null;

    $checkoutFingerprint =
        $payload['checkout_fingerprint'] ?? null;

    if (
        $addressId < 1
        || !is_string($checkoutToken)
        || !is_string($checkoutFingerprint)
    ) {
        throw new InvalidArgumentException(
            'Invalid customer checkout payload.'
        );
    }

    $shippingRateId = isset($payload['shipping_rate_id'])
        ? (int) $payload['shipping_rate_id']
        : null;

    $customerNote = $payload['customer_note'] ?? null;

    /*
    |--------------------------------------------------------------------------
    | Signal Checkout Attempt
    |--------------------------------------------------------------------------
    */

    $startedAt = microtime(true);

    $attemptWritten = file_put_contents(
        $attemptFile,
        json_encode([
            'worker_id' => $workerId,
            'process_id' => getmypid(),
            'connection_id' => $connectionId,
            'customer_id' => $customer->id,
            'action' => 'create_order',
            'started_at' => $startedAt,
        ], JSON_THROW_ON_ERROR),
        LOCK_EX
    );

    if ($attemptWritten === false) {
        throw new RuntimeException(
            'Unable to signal customer checkout attempt.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Execute Real Order Service
    |--------------------------------------------------------------------------
    */

   $order = executeControlledOperation(

    operation: fn () => app(OrderService::class)
        ->createOrder(
            user: $customer,

            addressId: $addressId,

            checkoutToken: $checkoutToken,

            checkoutFingerprint: $checkoutFingerprint,

            shippingRateId: $shippingRateId,

            customerNote: $customerNote
        ),

    payload: $payload,

    barrierDirectory: $barrierDirectory,

    workerId: $workerId
);

    /*
    |--------------------------------------------------------------------------
    | Refresh Committed Order
    |--------------------------------------------------------------------------
    */

    $order->refresh()->load([
        'items',
        'inventoryReservations',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Return Successful Checkout Result
    |--------------------------------------------------------------------------
    */

    workerOutput([
        'success' => true,

        'action' => $action,

        'worker_id' => $workerId,

        'process_id' => getmypid(),

        'connection_id' => $connectionId,

        'customer_id' => $customer->id,

        'order_id' => $order->id,

        'order_number' => $order->order_number,

        'checkout_token' => $order->checkout_token,

        'order_status' => $order->status->value,

        'payment_status' => $order->payment_status->value,

        'item_count' => (int) $order->item_count,

        'total_minor' => (int) $order->total_minor,

        'order_items_count' => $order->items->count(),

        'reservation_count' =>
            $order->inventoryReservations->count(),

        'reserved_quantity' => (int)
            $order->inventoryReservations->sum('quantity'),

        'started_at' => $startedAt,

        'finished_at' => microtime(true),
    ]);
}

} catch (ValidationException $exception) {

    /*
    |--------------------------------------------------------------------------
    | Expected Business Validation Failure
    |--------------------------------------------------------------------------
    */

    workerOutput([
        'success' => false,
        'error_type' => 'validation',
        'message' => $exception->getMessage(),
        'errors' => $exception->errors(),
        'worker_id' => $workerId ?? null,
        'process_id' => getmypid(),
        'connection_id' => $connectionId ?? null,
        'started_at' => $startedAt ?? null,
        'finished_at' => microtime(true),
    ], 2);

} catch (Throwable $exception) {

    /*
    |--------------------------------------------------------------------------
    | Unexpected Worker Failure
    |--------------------------------------------------------------------------
    */

    workerOutput([
        'success' => false,
        'error_type' => 'exception',
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
        'worker_id' => $workerId ?? null,
        'process_id' => getmypid(),
        'connection_id' => $connectionId ?? null,
        'started_at' => $startedAt ?? null,
        'finished_at' => microtime(true),
    ], 1);
}