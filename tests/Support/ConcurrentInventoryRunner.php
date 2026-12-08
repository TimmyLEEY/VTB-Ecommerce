<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class ConcurrentInventoryRunner
{
    private string $workerPath;

    private array $environment;

    public function __construct()
    {
        $this->assertSafeEnvironment();

        $this->workerPath = base_path(
            'tests/Support/Workers/inventory-worker.php'
        );

        if (!is_file($this->workerPath)) {
            throw new RuntimeException(
                'Inventory worker file does not exist.'
            );
        }

        $database = config('database.connections.mysql');

        $this->environment = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',

            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $database['host'],
            'DB_PORT' => (string) $database['port'],
            'DB_DATABASE' => 'vtb_testing',
            'DB_USERNAME' => (string) $database['username'],
            'DB_PASSWORD' => (string) $database['password'],
            'DB_URL' => '',

            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',

            'PAYSTACK_PUBLIC_KEY' => 'pk_test_concurrency',
            'PAYSTACK_SECRET_KEY' => 'sk_test_concurrency',

            'TELESCOPE_ENABLED' => 'false',
            'PULSE_ENABLED' => 'false',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Database Safety
    |--------------------------------------------------------------------------
    */

    private function assertSafeEnvironment(): void
    {
        if (!app()->environment('testing')) {
            throw new RuntimeException(
                'Concurrent runner requires the testing environment.'
            );
        }

        if (config('database.default') !== 'mysql') {
            throw new RuntimeException(
                'Concurrent runner requires MySQL.'
            );
        }

        if (
            config('database.connections.mysql.database')
            !== 'vtb_testing'
        ) {
            throw new RuntimeException(
                'Unsafe database configuration.'
            );
        }

        if (!empty(config('database.connections.mysql.url'))) {
            throw new RuntimeException(
                'Database URL overrides are not permitted.'
            );
        }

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
                'Concurrent runner database verification failed.'
            );
        }

        if ($connection->transactionLevel() !== 0) {
            throw new RuntimeException(
                'Concurrent workers require committed fixtures. '
                . 'Do not use RefreshDatabase transactions.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Process Creation
    |--------------------------------------------------------------------------
    */

    private function createProcess(array $payload): Process
    {
        $encodedPayload = base64_encode(
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR
            )
        );

        $process = new Process(
            [
                PHP_BINARY,
                $this->workerPath,
                $encodedPayload,
            ],
            base_path(),
            $this->environment
        );

        $process->setTimeout(90);

        return $process;
    }

    /*
    |--------------------------------------------------------------------------
    | Decode Worker Response
    |--------------------------------------------------------------------------
    */

    private function decodeResult(Process $process): array
    {
        $output = trim($process->getOutput());

        if ($output === '') {
            throw new RuntimeException(
                'Worker returned no output. '
                . $process->getErrorOutput()
            );
        }

        try {

            $result = json_decode(
                $output,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (\JsonException $exception) {

            throw new RuntimeException(
                'Invalid worker response: ' . $output,
                0,
                $exception
            );
        }

        if (
            !is_array($result)
            || !array_key_exists('success', $result)
            || !is_bool($result['success'])
        ) {
            throw new RuntimeException(
                'Worker returned an invalid response structure.'
            );
        }

        $result['exit_code'] = $process->getExitCode();

        $expectedExitCode = match (true) {
            $result['success'] === true => 0,
            ($result['error_type'] ?? null) === 'validation' => 2,
            default => 1,
        };

        if ($result['exit_code'] !== $expectedExitCode) {
            throw new RuntimeException(
                'Worker response and exit code do not match.'
            );
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Worker Connections
    |--------------------------------------------------------------------------
    */

    public function ping(): array
    {
        $this->assertSafeEnvironment();

        $process = $this->createProcess([
            'action' => 'ping',
        ]);

        $process->run();

        $result = $this->decodeResult($process);

        if (!$result['success']) {
            throw new RuntimeException(
                $result['message'] ?? 'Worker ping failed.'
            );
        }

        return $result;
    }




    /*
|--------------------------------------------------------------------------
| Write Worker Synchronization Signal
|--------------------------------------------------------------------------
*/

private function writeSignal(string $signalFile): void
{
    $written = file_put_contents(
        $signalFile,
        (string) microtime(true),
        LOCK_EX
    );

    if ($written === false) {
        throw new RuntimeException(
            'Unable to write synchronization signal: '
            . basename($signalFile)
        );
    }
}

/*
|--------------------------------------------------------------------------
| Wait For Worker Synchronization Signal
|--------------------------------------------------------------------------
*/

private function waitForSignal(
    Process $process,
    string $signalFile,
    int $timeoutSeconds = 20
): void {

    $deadline = microtime(true) + $timeoutSeconds;

    while (true) {

        $process->checkTimeout();

        if (!$process->isRunning()) {
            throw new RuntimeException(
                'Worker terminated before producing signal: '
                . basename($signalFile)
                . '. Output: '
                . $process->getOutput()
                . $process->getErrorOutput()
            );
        }

        clearstatcache(
            true,
            $signalFile
        );

        if (is_file($signalFile)) {
            return;
        }

        if (microtime(true) >= $deadline) {
            throw new RuntimeException(
                'Timed out waiting for synchronization signal: '
                . basename($signalFile)
            );
        }

        usleep(10000);
    }
}

    /*
    |--------------------------------------------------------------------------
    | Execute Concurrent Operations
    |--------------------------------------------------------------------------
    */

    public function run(
        array $operations,
        ?int $lockedVariantId = null
    ): array {

        $this->assertSafeEnvironment();

        if (count($operations) < 2) {
            throw new RuntimeException(
                'At least two workers are required.'
            );
        }

        if (count($operations) > 10) {
            throw new RuntimeException(
                'A maximum of ten workers is permitted.'
            );
        }

        $barrierDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'vtb-inventory-'
            . Str::uuid();

        if (
            !mkdir($barrierDirectory, 0700, true)
            && !is_dir($barrierDirectory)
        ) {
            throw new RuntimeException(
                'Unable to create synchronization directory.'
            );
        }

        $processes = [];

        $readyFiles = [];

        $results = [];

        $lockConnection = DB::connection();

        $lockHeld = false;

        try {

            /*
            |--------------------------------------------------------------------------
            | Start All Workers
            |--------------------------------------------------------------------------
            */

            foreach (
                array_values($operations)
                as $index => $operation
            ) {

                $workerId = 'worker_' . ($index + 1);

                $payload = array_merge(
                    $operation,
                    [
                        'worker_id' => $workerId,
                        'barrier_directory' => $barrierDirectory,
                    ]
                );

                $process = $this->createProcess($payload);

                $processes[$workerId] = $process;

                $readyFiles[$workerId] =
                    $barrierDirectory
                    . DIRECTORY_SEPARATOR
                    . $workerId
                    . '.ready';

                $process->start();
            }

            /*
            |--------------------------------------------------------------------------
            | Wait Until Every Worker Is Ready
            |--------------------------------------------------------------------------
            */

            $deadline = microtime(true) + 20;

            while (true) {

                $allReady = true;

                foreach (
                    $processes as $workerId => $process
                ) {

                    $process->checkTimeout();

                    if (!$process->isRunning()) {
                        throw new RuntimeException(
                            $workerId
                            . ' terminated before synchronization. '
                            . $process->getOutput()
                            . $process->getErrorOutput()
                        );
                    }

                    clearstatcache(
                        true,
                        $readyFiles[$workerId]
                    );

                    if (!is_file($readyFiles[$workerId])) {
                        $allReady = false;
                    }
                }

                if ($allReady) {
                    break;
                }

                if (microtime(true) >= $deadline) {
                    throw new RuntimeException(
                        'Workers failed to become ready in time.'
                    );
                }

                usleep(10000);
            }

            /*
            |--------------------------------------------------------------------------
            | Acquire Product Variant Lock
            |--------------------------------------------------------------------------
            */

            if ($lockedVariantId !== null) {

                $lockConnection->beginTransaction();

                $lockHeld = true;

                $lockedVariant = $lockConnection
                    ->table('product_variants')
                    ->where('id', $lockedVariantId)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedVariant) {
                    throw new RuntimeException(
                        'Unable to lock the requested product variant.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Release All Workers
            |--------------------------------------------------------------------------
            */

            $startFile = $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'start.signal';

            $written = file_put_contents(
                $startFile,
                (string) microtime(true),
                LOCK_EX
            );

            if ($written === false) {
                throw new RuntimeException(
                    'Unable to release worker start signal.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Wait For Workers To Attempt Their Operations
            |--------------------------------------------------------------------------
            */

            if ($lockHeld) {

                $deadline = microtime(true) + 15;

                while (true) {

                    $allAttempting = true;

                    foreach (
                        $processes as $workerId => $process
                    ) {

                        $process->checkTimeout();

                        if (!$process->isRunning()) {
                            throw new RuntimeException(
                                $workerId
                                . ' terminated while the variant was locked. '
                                . $process->getOutput()
                                . $process->getErrorOutput()
                            );
                        }

                        $attemptFile = $barrierDirectory
                            . DIRECTORY_SEPARATOR
                            . $workerId
                            . '.attempting';

                        clearstatcache(
                            true,
                            $attemptFile
                        );

                        if (!is_file($attemptFile)) {
                            $allAttempting = false;
                        }
                    }

                    if ($allAttempting) {
                        break;
                    }

                    if (microtime(true) >= $deadline) {
                        throw new RuntimeException(
                            'Workers did not attempt their operations in time.'
                        );
                    }

                    usleep(10000);
                }

                /*
                |--------------------------------------------------------------------------
                | Allow Workers To Encounter Database Lock
                |--------------------------------------------------------------------------
                */

                usleep(500000);

                foreach (
                    $processes as $workerId => $process
                ) {

                    $process->checkTimeout();

                    if (!$process->isRunning()) {
                        throw new RuntimeException(
                            $workerId
                            . ' finished before the database lock was released. '
                            . $process->getOutput()
                            . $process->getErrorOutput()
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Release Product Variant Lock
                |--------------------------------------------------------------------------
                */

                $lockConnection->commit();

                $lockHeld = false;
            }

            /*
            |--------------------------------------------------------------------------
            | Collect Worker Results
            |--------------------------------------------------------------------------
            */

            foreach (
                $processes as $workerId => $process
            ) {

                $process->wait();

                $result = $this->decodeResult($process);

                $result['worker_id'] = $workerId;

                $results[$workerId] = $result;
            }

            return $results;

        } finally {

    /*
    |--------------------------------------------------------------------------
    | Terminate Remaining Workers
    |--------------------------------------------------------------------------
    */

    try {

        foreach ($processes as $process) {

            if ($process->isRunning()) {
                $process->stop(2);
            }
        }

    } finally {

        /*
        |--------------------------------------------------------------------------
        | Emergency Database Lock Release
        |--------------------------------------------------------------------------
        */

        if (
            $lockHeld
            && $lockConnection->transactionLevel() > 0
        ) {
            $lockConnection->rollBack();
        }

        /*
        |--------------------------------------------------------------------------
        | Remove Synchronization Files
        |--------------------------------------------------------------------------
        */

        $files = glob(
            $barrierDirectory
            . DIRECTORY_SEPARATOR
            . '*'
        ) ?: [];

        foreach ($files as $file) {

            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($barrierDirectory)) {
            rmdir($barrierDirectory);
        }
    }
}
    }



    /*
|--------------------------------------------------------------------------
| Execute Controlled Concurrent Operations
|--------------------------------------------------------------------------
|
| Worker 1 executes its operation inside an outer transaction.
|
| Worker 2 begins its competing operation while Worker 1 retains
| its database locks.
|
| The coordinator then authorizes Worker 1 to commit.
|
*/

public function runControlled(
    array $firstOperation,
    array $secondOperation
): array {

    $this->assertSafeEnvironment();

    /*
    |--------------------------------------------------------------------------
    | Create Isolated Synchronization Directory
    |--------------------------------------------------------------------------
    */

    $barrierDirectory = sys_get_temp_dir()
        . DIRECTORY_SEPARATOR
        . 'vtb-controlled-inventory-'
        . Str::uuid();

    if (
        !mkdir($barrierDirectory, 0700, true)
        && !is_dir($barrierDirectory)
    ) {
        throw new RuntimeException(
            'Unable to create controlled synchronization directory.'
        );
    }

    $processes = [];

    $results = [];

    try {

        /*
        |--------------------------------------------------------------------------
        | Configure Prioritized Worker
        |--------------------------------------------------------------------------
        */

        $firstPayload = array_merge(
            $firstOperation,
            [
                'worker_id' => 'worker_1',

                'barrier_directory' =>
                    $barrierDirectory,

                'individual_start' => true,

                'hold_transaction' => true,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Configure Competing Worker
        |--------------------------------------------------------------------------
        */

        $secondPayload = array_merge(
            $secondOperation,
            [
                'worker_id' => 'worker_2',

                'barrier_directory' =>
                    $barrierDirectory,

                'individual_start' => true,

                'hold_transaction' => false,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Create Independent Worker Processes
        |--------------------------------------------------------------------------
        */

        $processes['worker_1'] =
            $this->createProcess($firstPayload);

        $processes['worker_2'] =
            $this->createProcess($secondPayload);

        $firstWorker = $processes['worker_1'];

        $secondWorker = $processes['worker_2'];

        /*
        |--------------------------------------------------------------------------
        | Start Both Worker Processes
        |--------------------------------------------------------------------------
        */

        $firstWorker->start();

        $secondWorker->start();

        /*
        |--------------------------------------------------------------------------
        | Wait For Both Workers To Become Ready
        |--------------------------------------------------------------------------
        */

        $this->waitForSignal(
            $firstWorker,

            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_1.ready'
        );

        $this->waitForSignal(
            $secondWorker,

            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_2.ready'
        );

        /*
        |--------------------------------------------------------------------------
        | Release Only The Prioritized Worker
        |--------------------------------------------------------------------------
        */

        $this->writeSignal(
            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_1.start.signal'
        );

        /*
        |--------------------------------------------------------------------------
        | Wait For Prioritized Operation Completion
        |--------------------------------------------------------------------------
        |
        | Worker 1 has completed its service operation,
        | but its outer database transaction remains open.
        |
        */

        $completedFile = $barrierDirectory
            . DIRECTORY_SEPARATOR
            . 'worker_1.operation-completed';

        $this->waitForSignal(
            $firstWorker,
            $completedFile,
            20
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Prioritized Transaction State
        |--------------------------------------------------------------------------
        */

       $completedHandle = fopen(
    $completedFile,
    'rb'
);

if ($completedHandle === false) {
    throw new RuntimeException(
        'Unable to open completed operation signal.'
    );
}

try {

    if (!flock($completedHandle, LOCK_SH)) {
        throw new RuntimeException(
            'Unable to lock completed operation signal.'
        );
    }

    $completedContents = stream_get_contents(
        $completedHandle
    );

} finally {

    flock($completedHandle, LOCK_UN);

    fclose($completedHandle);
}

        if ($completedContents === false) {
            throw new RuntimeException(
                'Unable to read completed operation signal.'
            );
        }

        $completedData = json_decode(
            $completedContents,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($completedData)

            || ($completedData['worker_id'] ?? null)
                !== 'worker_1'

            || ($completedData['transaction_level'] ?? null)
                !== 1
        ) {
            throw new RuntimeException(
                'Prioritized worker did not retain its transaction.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Release The Competing Worker
        |--------------------------------------------------------------------------
        */

        $this->writeSignal(
            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_2.start.signal'
        );

        /*
        |--------------------------------------------------------------------------
        | Wait For Competing Operation Attempt
        |--------------------------------------------------------------------------
        */

        $this->waitForSignal(
            $secondWorker,

            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_2.attempting',

            15
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Both Workers Remain Active
        |--------------------------------------------------------------------------
        */

        $firstWorker->checkTimeout();

        $secondWorker->checkTimeout();

        if (!$firstWorker->isRunning()) {
            throw new RuntimeException(
                'Prioritized worker terminated before commit. '
                . $firstWorker->getOutput()
                . $firstWorker->getErrorOutput()
            );
        }

        if (!$secondWorker->isRunning()) {
            throw new RuntimeException(
                'Competing worker terminated before commit. '
                . $secondWorker->getOutput()
                . $secondWorker->getErrorOutput()
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Authorize Prioritized Worker Commit
        |--------------------------------------------------------------------------
        */

        $commitAuthorizedAt = microtime(true);

        $this->writeSignal(
            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . 'worker_1.commit.signal'
        );

        /*
        |--------------------------------------------------------------------------
        | Collect Independent Worker Results
        |--------------------------------------------------------------------------
        */

        foreach (
            $processes as $workerId => $process
        ) {

            $process->wait();

            $result = $this->decodeResult(
                $process
            );

            $result['worker_id'] = $workerId;

            $results[$workerId] = $result;
        }

        /*
        |--------------------------------------------------------------------------
        | Verify Prioritized Worker Succeeded
        |--------------------------------------------------------------------------
        */

        if ($results['worker_1']['success'] !== true) {
            throw new RuntimeException(
                'Prioritized operation failed: '
                . json_encode(
                    $results['worker_1'],
                    JSON_THROW_ON_ERROR
                )
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Attach Controlled Execution Metadata
        |--------------------------------------------------------------------------
        */

        $results['worker_1']['controlled_execution'] = true;

        $results['worker_1']['operation_completed_at'] =
            $completedData['completed_at'];

        $results['worker_1']['commit_authorized_at'] =
            $commitAuthorizedAt;

        $results['worker_2']['controlled_execution'] = true;

        /*
        |--------------------------------------------------------------------------
        | Verify Coordinator Transaction State
        |--------------------------------------------------------------------------
        */

        if (DB::connection()->transactionLevel() !== 0) {
            throw new RuntimeException(
                'Unexpected coordinator transaction state.'
            );
        }

        return $results;

    } finally {

        /*
        |--------------------------------------------------------------------------
        | Terminate Remaining Worker Processes
        |--------------------------------------------------------------------------
        |
        | Stop the competing worker first.
        | Then stop the prioritized worker if necessary.
        |
        */

        foreach (
            array_reverse($processes, true)
            as $process
        ) {

            if ($process->isRunning()) {
                $process->stop(2);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Remove Synchronization Files
        |--------------------------------------------------------------------------
        */

        $files = glob(
            $barrierDirectory
                . DIRECTORY_SEPARATOR
                . '*'
        ) ?: [];

        foreach ($files as $file) {

            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($barrierDirectory)) {
            rmdir($barrierDirectory);
        }
    }
}
}