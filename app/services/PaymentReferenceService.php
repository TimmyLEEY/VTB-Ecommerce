<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PaymentReferenceService
{
    /*
    |--------------------------------------------------------------------------
    | Reference configuration
    |--------------------------------------------------------------------------
    */

    private const MAX_GENERATION_ATTEMPTS = 10;

    private const MAX_REFERENCE_LENGTH = 150;

    /*
    |--------------------------------------------------------------------------
    | Generate payment reference
    |--------------------------------------------------------------------------
    */

    public function generatePaymentReference(
        int $attemptNumber
    ): string {
        $this->validateAttemptNumber($attemptNumber);

        $prefix = $this->getPrefix(
            'payments.reference_prefix',
            'VTB-PAY'
        );

        $environment = $this->getEnvironmentCode();

        for (
            $attempt = 0;
            $attempt < self::MAX_GENERATION_ATTEMPTS;
            $attempt++
        ) {
            $reference = implode('-', [
                $prefix,
                $environment,
                $this->getDateComponent(),
                'A' . $attemptNumber,
                $this->generateRandomComponent(),
            ]);

            $this->assertValidReference($reference);

            $exists = Payment::query()
                ->where('reference', $reference)
                ->exists();

            if (!$exists) {
                return $reference;
            }
        }

        throw new RuntimeException(
            'Unable to generate a unique payment reference.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Generate refund reference
    |--------------------------------------------------------------------------
    */

    public function generateRefundReference(): string
    {
        $prefix = $this->getPrefix(
            'payments.refund_reference_prefix',
            'VTB-REF'
        );

        $environment = $this->getEnvironmentCode();

        for (
            $attempt = 0;
            $attempt < self::MAX_GENERATION_ATTEMPTS;
            $attempt++
        ) {
            $reference = implode('-', [
                $prefix,
                $environment,
                $this->getDateComponent(),
                $this->generateRandomComponent(),
            ]);

            $this->assertValidReference($reference);

            $exists = Refund::query()
                ->where('reference', $reference)
                ->exists();

            if (!$exists) {
                return $reference;
            }
        }

        throw new RuntimeException(
            'Unable to generate a unique refund reference.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Generate public identifiers
    |--------------------------------------------------------------------------
    */

    public function generatePublicId(): string
    {
        return (string) Str::uuid();
    }

    public function generateIdempotencyKey(): string
    {
        return (string) Str::uuid();
    }

    public function generateCorrelationId(): string
    {
        return (string) Str::uuid();
    }

    public function generateProcessingToken(): string
    {
        return (string) Str::uuid();
    }

    /*
    |--------------------------------------------------------------------------
    | Payment event idempotency
    |--------------------------------------------------------------------------
    |
    | The same payment, event type and operation identifier
    | will always produce the same idempotency key.
    |
    */

    public function generatePaymentEventKey(
        int $paymentId,
        string $eventType,
        string $operationIdentifier
    ): string {
        if ($paymentId <= 0) {
            throw new InvalidArgumentException(
                'Invalid payment ID.'
            );
        }

        $eventType = trim($eventType);

        $operationIdentifier = trim(
            $operationIdentifier
        );

        if (
            $eventType === ''
            || strlen($eventType) > 80
        ) {
            throw new InvalidArgumentException(
                'Invalid payment event type.'
            );
        }

        if (
            $operationIdentifier === ''
            || strlen($operationIdentifier) > 500
        ) {
            throw new InvalidArgumentException(
                'Invalid operation identifier.'
            );
        }

        $hash = $this->hashComponents([
            'version' => 1,
            'payment_id' => $paymentId,
            'event_type' => $eventType,
            'operation_identifier' => $operationIdentifier,
        ]);

        return 'payment-event:' . $hash;
    }

    /*
    |--------------------------------------------------------------------------
    | Webhook delivery idempotency
    |--------------------------------------------------------------------------
    |
    | This identifies identical raw webhook deliveries.
    | Financial application idempotency is enforced separately.
    |
    */

    public function generateWebhookIdempotencyKey(
        string $provider,
        string $environment,
        string $merchantAccount,
        string $eventType,
        string $payloadHash
    ): string {
        $provider = strtolower(trim($provider));

        $environment = strtolower(trim($environment));

        $merchantAccount = trim($merchantAccount);

        $eventType = trim($eventType);

        $payloadHash = strtolower(trim($payloadHash));

        if ($provider !== 'paystack') {
            throw new InvalidArgumentException(
                'Unsupported payment provider.'
            );
        }

        if (!in_array($environment, [
            'test',
            'live',
        ], true)) {
            throw new InvalidArgumentException(
                'Invalid payment environment.'
            );
        }

        if (
            $merchantAccount === ''
            || strlen($merchantAccount) > 100
        ) {
            throw new InvalidArgumentException(
                'Invalid merchant account identifier.'
            );
        }

        if (
            $eventType === ''
            || strlen($eventType) > 100
        ) {
            throw new InvalidArgumentException(
                'Invalid webhook event type.'
            );
        }

        if (
            preg_match(
                '/\A[a-f0-9]{64}\z/',
                $payloadHash
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Invalid webhook payload hash.'
            );
        }

        return $this->hashComponents([
            'version' => 1,
            'provider' => $provider,
            'environment' => $environment,
            'merchant_account' => $merchantAccount,
            'event_type' => $eventType,
            'payload_hash' => $payloadHash,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Raw webhook payload hashing
    |--------------------------------------------------------------------------
    */

    public function generatePayloadHash(
        string $rawPayload
    ): string {
        if ($rawPayload === '') {
            throw new InvalidArgumentException(
                'Webhook payload cannot be empty.'
            );
        }

        $maximumBytes = (int) config(
            'payments.webhooks.maximum_payload_bytes',
            262144
        );

        if (
            $maximumBytes <= 0
            || strlen($rawPayload) > $maximumBytes
        ) {
            throw new InvalidArgumentException(
                'Webhook payload exceeds the permitted size.'
            );
        }

        return hash('sha256', $rawPayload);
    }

    /*
    |--------------------------------------------------------------------------
    | Reference validation
    |--------------------------------------------------------------------------
    */

    public function isValidReference(
        string $reference
    ): bool {
        if (
            $reference === ''
            || strlen($reference) > self::MAX_REFERENCE_LENGTH
        ) {
            return false;
        }

        return preg_match(
            '/\A[A-Za-z0-9.\-=]+\z/',
            $reference
        ) === 1;
    }

    public function assertValidReference(
        string $reference
    ): void {
        if (!$this->isValidReference($reference)) {
            throw new InvalidArgumentException(
                'Invalid transaction reference.'
            );
        }
    }

    public function isValidUuid(
        string $value
    ): bool {
        return Str::isUuid($value);
    }

    /*
    |--------------------------------------------------------------------------
    | Environment helpers
    |--------------------------------------------------------------------------
    */

    public function getEnvironmentCode(): string
    {
        $environment = config(
            'services.paystack.environment',
            'test'
        );

        return match ($environment) {
            'test' => 'T',
            'live' => 'L',

            default => throw new RuntimeException(
                'Invalid Paystack environment configuration.'
            ),
        };
    }

    public function isTestEnvironment(): bool
    {
        return $this->getEnvironmentCode() === 'T';
    }

    public function isLiveEnvironment(): bool
    {
        return $this->getEnvironmentCode() === 'L';
    }

    /*
    |--------------------------------------------------------------------------
    | Internal helpers
    |--------------------------------------------------------------------------
    */

    private function getPrefix(
        string $configKey,
        string $default
    ): string {
        $prefix = strtoupper(
            trim(
                (string) config(
                    $configKey,
                    $default
                )
            )
        );

        if (
            $prefix === ''
            || strlen($prefix) > 30
            || preg_match(
                '/\A[A-Z0-9-]+\z/',
                $prefix
            ) !== 1
        ) {
            throw new RuntimeException(
                'Invalid payment reference prefix.'
            );
        }

        return $prefix;
    }

    private function getDateComponent(): string
    {
        return now('Africa/Lagos')->format('Ymd');
    }

    private function generateRandomComponent(): string
    {
        return strtoupper(
            bin2hex(random_bytes(16))
        );
    }

    private function validateAttemptNumber(
        int $attemptNumber
    ): void {
        $maximumAttempts = (int) config(
            'payments.attempts.maximum_per_order',
            5
        );

        if (
            $maximumAttempts <= 0
            || $attemptNumber <= 0
            || $attemptNumber > $maximumAttempts
        ) {
            throw new InvalidArgumentException(
                'Invalid payment attempt number.'
            );
        }
    }

    private function hashComponents(
        array $components
    ): string {
        $encoded = json_encode(
            $components,
            JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_THROW_ON_ERROR
        );

        return hash('sha256', $encoded);
    }
}