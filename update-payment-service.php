<?php

$path = __DIR__ . '/app/Services/PaymentService.php';

if (!is_file($path)) {
    exit("PaymentService.php not found.\n");
}

$original = file_get_contents($path);

if ($original === false) {
    exit("Unable to read PaymentService.php.\n");
}

if (str_contains($original, 'function verifyPaymentUnderLock(')) {
    exit("Payment verification lock already installed.\n");
}

$pattern = '/public\s+function\s+verifyPayment\s*\(\s*Payment\s+\$payment\s*\)\s*:\s*Payment\s*\{/';

$replacement = <<<'PHP'
public function verifyPayment(
        Payment $payment
    ): Payment {

        if (DB::transactionLevel() !== 0) {
            throw new LogicException(
                'External payment verification cannot run inside a database transaction.'
            );
        }

        $freshPayment = Payment::query()
            ->whereKey($payment->id)
            ->firstOrFail();

        if (
            $freshPayment->provider !== 'paystack'
            || $freshPayment->environment !==
                $this->paystackService->getEnvironment()
            || $freshPayment->merchant_account !==
                $this->paystackService->getMerchantAccount()
        ) {
            $this->fail(
                'Payment merchant configuration does not match.'
            );
        }

        if ($freshPayment->isApplied()) {
            return $freshPayment;
        }

        $lockKey = 'vtb:payment:verification:' . hash(
            'sha256',
            $freshPayment->provider . '|'
            . $freshPayment->environment . '|'
            . $freshPayment->merchant_account . '|'
            . $freshPayment->reference
        );

        $lock = \Illuminate\Support\Facades\Cache::lock(
            $lockKey,
            180
        );

        if (!$lock->get()) {
            return $freshPayment->refresh();
        }

        try {

            return $this->verifyPaymentUnderLock(
                $freshPayment
            );

        } finally {

            $lock->release();
        }
    }

    private function verifyPaymentUnderLock(
        Payment $payment
    ): Payment {
PHP;

$matches = preg_match_all($pattern, $original);

if ($matches !== 1) {
    exit(
        "Expected exactly one verification method. Found: "
        . $matches . "\nNo changes made.\n"
    );
}

$code = preg_replace_callback(
    $pattern,
    static fn () => $replacement,
    $original,
    1,
    $count
);

if ($code === null || $count !== 1) {
    exit("Verification update failed. No changes made.\n");
}

/*
|--------------------------------------------------------------------------
| Replace hardcoded verification limit
|--------------------------------------------------------------------------
*/

$limitPattern = '/\(int\)\s*\$payment->verification_attempts\s*<\s*20\b/';

$limitReplacement = <<<'PHP'
(int) $payment->verification_attempts < max(
                1,
                min(
                    100,
                    (int) config(
                        'payments.reconciliation.maximum_automatic_attempts',
                        20
                    )
                )
            )
PHP;

if (preg_match_all($limitPattern, $code) !== 1) {
    exit("Expected retry limit not found. No changes made.\n");
}

$code = preg_replace_callback(
    $limitPattern,
    static fn () => $limitReplacement,
    $code,
    1,
    $limitCount
);

if ($code === null || $limitCount !== 1) {
    exit("Retry limit update failed. No changes made.\n");
}

/*
|--------------------------------------------------------------------------
| Validate modified PHP before replacing original
|--------------------------------------------------------------------------
*/

$temp = $path . '.update-temp.php';

if (file_put_contents($temp, $code, LOCK_EX) !== strlen($code)) {
    @unlink($temp);
    exit("Unable to write temporary file.\n");
}

$output = [];
$exitCode = 1;

exec(
    escapeshellarg(PHP_BINARY)
    . ' -l '
    . escapeshellarg($temp)
    . ' 2>&1',
    $output,
    $exitCode
);

if ($exitCode !== 0) {
    @unlink($temp);
    echo implode("\n", $output) . "\n";
    exit("Syntax validation failed. No changes made.\n");
}

/*
|--------------------------------------------------------------------------
| Back up original service
|--------------------------------------------------------------------------
*/

$backup = $path . '.backup-' . date('Ymd-His');

if (!copy($path, $backup)) {
    @unlink($temp);
    exit("Backup failed. No changes made.\n");
}

/*
|--------------------------------------------------------------------------
| Install updated service
|--------------------------------------------------------------------------
*/

if (file_put_contents($path, $code, LOCK_EX) !== strlen($code)) {

    if (!copy($backup, $path)) {
        exit("Restore failed. Recover original from: $backup\n");
    }

    @unlink($temp);

    exit("Update failed. Original restored.\n");
}

@unlink($temp);

echo "PaymentService updated successfully.\n";
echo "Original file backed up successfully.\n";
echo "PHP syntax validation passed.\n";
echo "Shared verification lock installed.\n";
echo "Configured retry limit installed.\n";