<?php

namespace App\Services;

use App\Exceptions\PaystackApiException;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;

class PaystackService
{
    public function __construct(
        private readonly PaymentReferenceService $referenceService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Configuration
    |--------------------------------------------------------------------------
    */

    public function getEnvironment(): string
    {
        $environment = config(
            'services.paystack.environment'
        );

        if (!in_array($environment, [
            'test',
            'live',
        ], true)) {
            throw new LogicException(
                'Invalid Paystack environment.'
            );
        }

        return $environment;
    }

    public function getMerchantAccount(): string
    {
        $merchant = trim(
            (string) config(
                'services.paystack.merchant_account'
            )
        );

        if ($merchant === '' || strlen($merchant) > 100) {
            throw new LogicException(
                'Invalid Paystack merchant configuration.'
            );
        }

        return $merchant;
    }

    public function getCurrency(): string
    {
        $currency = config(
            'services.paystack.currency'
        );

        if ($currency !== 'NGN') {
            throw new LogicException(
                'Unsupported payment currency.'
            );
        }

        return $currency;
    }

    public function isTestMode(): bool
    {
        return $this->getEnvironment() === 'test';
    }

    public function isCardEnabled(): bool
    {
        return config(
            'services.paystack.channels.card'
        ) === true;
    }

    public function isBankTransferEnabled(): bool
    {
        return config(
            'services.paystack.channels.bank_transfer'
        ) === true;
    }

    private function getSecretKey(): string
    {
        $key = trim(
            (string) config(
                'services.paystack.secret_key'
            )
        );

        $expectedPrefix = $this->isTestMode()
            ? 'sk_test_'
            : 'sk_live_';

        if (
            !str_starts_with($key, $expectedPrefix)
            || strlen($key) <= strlen($expectedPrefix)
        ) {
            throw new LogicException(
                'Paystack secret key is missing or invalid for the configured environment.'
            );
        }

        return $key;
    }

    private function getBaseUrl(): string
    {
        $url = rtrim(
            (string) config(
                'services.paystack.base_url'
            ),
            '/'
        );

        if ($url !== 'https://api.paystack.co') {
            throw new LogicException(
                'Invalid Paystack API URL.'
            );
        }

        return $url;
    }

    /*
    |--------------------------------------------------------------------------
    | HTTP client
    |--------------------------------------------------------------------------
    */

    private function client(): PendingRequest
    {
        $timeout = (int) config(
            'services.paystack.http.timeout',
            30
        );

        $connectTimeout = (int) config(
            'services.paystack.http.connect_timeout',
            10
        );

        if (
            $timeout < 1
            || $timeout > 120
            || $connectTimeout < 1
            || $connectTimeout > $timeout
        ) {
            throw new LogicException(
                'Invalid Paystack HTTP timeout configuration.'
            );
        }

        return Http::baseUrl($this->getBaseUrl())
            ->withToken($this->getSecretKey())
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->withOptions([
                'verify' => true,
                'allow_redirects' => false,
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | API request handler
    |--------------------------------------------------------------------------
    */

    private function request(
        string $method,
        string $endpoint,
        array $parameters = []
    ): array {
        $method = strtoupper($method);

        if (!in_array($method, ['GET', 'POST'], true)) {
            throw new InvalidArgumentException(
                'Unsupported Paystack HTTP method.'
            );
        }

        $isWriteOperation = $method === 'POST';

        try {
            $client = $this->client();

            $response = match ($method) {
                'GET' => $client->get(
                    $endpoint,
                    $parameters
                ),

                'POST' => $client->post(
                    $endpoint,
                    $parameters
                ),
            };
        } catch (ConnectionException $exception) {
            throw new PaystackApiException(
                message: 'Unable to connect to Paystack.',
                outcomeUncertain: $isWriteOperation,
                retryable: !$isWriteOperation,
            );
        }

        $httpStatus = $response->status();

        if (!$response->successful()) {
            $temporaryError =
                $httpStatus === 408
                || $httpStatus === 429
                || $httpStatus >= 500;

            $message = match (true) {
                in_array($httpStatus, [401, 403], true) =>
                    'Paystack authentication or permission failed.',

                $httpStatus === 404 =>
                    'Paystack resource was not found.',

                $httpStatus === 429 =>
                    'Paystack API rate limit reached.',

                $httpStatus >= 500 =>
                    'Paystack is temporarily unavailable.',

                default =>
                    'Paystack did not accept the request.',
            };

            throw new PaystackApiException(
                message: $message,
                httpStatus: $httpStatus,

                // Conservatively reconcile failed writes
                // before permitting another attempt.
                outcomeUncertain: $isWriteOperation,

                retryable:
                    !$isWriteOperation && $temporaryError,
            );
        }

        $body = $response->json();

        if (!is_array($body)) {
            throw new PaystackApiException(
                message: 'Invalid response received from Paystack.',
                httpStatus: $httpStatus,
                outcomeUncertain: $isWriteOperation,
                retryable: !$isWriteOperation,
            );
        }

        if (($body['status'] ?? null) !== true) {
            throw new PaystackApiException(
                message: 'Paystack reported an unsuccessful API request.',
                httpStatus: $httpStatus,
                outcomeUncertain: $isWriteOperation,
                retryable: false,
            );
        }

        if (!is_array($body['data'] ?? null)) {
            throw new PaystackApiException(
                message: 'Paystack response data is missing.',
                httpStatus: $httpStatus,
                outcomeUncertain: $isWriteOperation,
                retryable: !$isWriteOperation,
            );
        }

        return $body['data'];
    }

    /*
    |--------------------------------------------------------------------------
    | Test API connectivity
    |--------------------------------------------------------------------------
    */

    public function testConnection(): array
    {
        $this->request(
            'GET',
            '/transaction',
            [
                'perPage' => 1,
                'page' => 1,
            ]
        );

        return [
            'connected' => true,
            'provider' => 'paystack',
            'environment' => $this->getEnvironment(),
            'merchant_account' => $this->getMerchantAccount(),
            'currency' => $this->getCurrency(),
            'test_mode' => $this->isTestMode(),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize hosted checkout
    |--------------------------------------------------------------------------
    */

    public function initializeTransaction(
        string $email,
        int $amountMinor,
        string $reference,
        string $callbackUrl,
        string $channel = 'card'
    ): array {
        $this->assertPaymentInput(
            $email,
            $amountMinor,
            $reference
        );

        $this->assertCallbackUrl($callbackUrl);

        $this->assertChannelEnabled($channel);

        $data = $this->request(
            'POST',
            '/transaction/initialize',
            [
                'email' => $email,
                'amount' => (string) $amountMinor,
                'currency' => $this->getCurrency(),
                'reference' => $reference,
                'callback_url' => $callbackUrl,
                'channels' => [$channel],
            ]
        );

        $this->assertMatchingReference(
            $reference,
            $data,
            true
        );

        $authorizationUrl =
            $data['authorization_url'] ?? null;

        $accessCode =
            $data['access_code'] ?? null;

        if (
            !is_string($authorizationUrl)
            || !$this->isValidCheckoutUrl($authorizationUrl)
            || !is_string($accessCode)
            || trim($accessCode) === ''
            || strlen($accessCode) > 2048
        ) {
            throw new PaystackApiException(
                message: 'Invalid hosted checkout details received.',
                outcomeUncertain: true,
            );
        }

        return [
            'reference' => $reference,
            'authorization_url' => $authorizationUrl,
            'access_code' => $accessCode,
            'requested_channel' => $channel,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize hosted card checkout
    |--------------------------------------------------------------------------
    */

    public function initializeCardPayment(
        string $email,
        int $amountMinor,
        string $reference,
        string $callbackUrl
    ): array {
        return $this->initializeTransaction(
            email: $email,
            amountMinor: $amountMinor,
            reference: $reference,
            callbackUrl: $callbackUrl,
            channel: 'card',
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize hosted bank transfer checkout
    |--------------------------------------------------------------------------
    */

    public function initializeHostedBankTransfer(
        string $email,
        int $amountMinor,
        string $reference,
        string $callbackUrl
    ): array {
        return $this->initializeTransaction(
            email: $email,
            amountMinor: $amountMinor,
            reference: $reference,
            callbackUrl: $callbackUrl,
            channel: 'bank_transfer',
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create temporary bank transfer account
    |--------------------------------------------------------------------------
    */

    public function initializeBankTransfer(
        string $email,
        int $amountMinor,
        string $reference,
        DateTimeInterface $expiresAt
    ): array {
        $this->assertPaymentInput(
            $email,
            $amountMinor,
            $reference
        );

        $this->assertChannelEnabled(
            'bank_transfer'
        );

        // Allow a small network-delay margin above
        // Paystack's minimum account lifetime.
        $remainingSeconds =
            $expiresAt->getTimestamp()
            - now()->getTimestamp();

        if (
            $remainingSeconds < 960
            || $remainingSeconds > 28800
        ) {
            throw new InvalidArgumentException(
                'Invalid bank transfer account expiry.'
            );
        }

        $data = $this->request(
            'POST',
            '/charge',
            [
                'email' => $email,
                'amount' => (string) $amountMinor,
                'currency' => $this->getCurrency(),
                'reference' => $reference,

                'bank_transfer' => [
                    'account_expires_at' =>
                        $expiresAt->format(
                            DateTimeInterface::ATOM
                        ),
                ],
            ]
        );

        $this->assertMatchingReference(
            $reference,
            $data,
            true
        );

        $status = $data['status'] ?? null;

        if (
            !is_string($status)
            || trim($status) === ''
        ) {
            throw new PaystackApiException(
                message: 'Invalid bank transfer status received.',
                outcomeUncertain: true,
            );
        }

        $accountNumber =
            $data['account_number'] ?? null;

        $accountName =
            $data['account_name'] ?? null;

        $bankName =
            $data['bank']['name'] ?? null;

        $accountExpiresAt =
            $data['account_expires_at'] ?? null;

        if ($status === 'pending_bank_transfer') {
            if (
                !is_string($accountNumber)
                || preg_match(
                    '/\A[0-9]{10}\z/',
                    $accountNumber
                ) !== 1

                || !is_string($accountName)
                || trim($accountName) === ''
                || mb_strlen($accountName) > 150

                || !is_string($bankName)
                || trim($bankName) === ''
                || mb_strlen($bankName) > 150

                || !is_string($accountExpiresAt)
                || trim($accountExpiresAt) === ''
            ) {
                throw new PaystackApiException(
                    message: 'Incomplete temporary transfer account details.',
                    outcomeUncertain: true,
                );
            }

            try {
                $actualExpiry =
                    new \DateTimeImmutable(
                        $accountExpiresAt
                    );
            } catch (\Exception $exception) {
                throw new PaystackApiException(
                    message: 'Invalid transfer account expiry returned.',
                    outcomeUncertain: true,
                );
            }

            if (
                $actualExpiry->getTimestamp()
                    <= now()->getTimestamp()

                || $actualExpiry->getTimestamp()
                    > $expiresAt->getTimestamp()
            ) {
                throw new PaystackApiException(
                    message: 'Transfer account expiry exceeds the permitted payment window.',
                    outcomeUncertain: true,
                );
            }

            $accountExpiresAt = $actualExpiry->format(
                DateTimeInterface::ATOM
            );
        }

        return [
            'reference' => $reference,
            'provider_status' => $status,

            'transfer_account_number' =>
                $status === 'pending_bank_transfer'
                    ? $accountNumber
                    : null,

            'transfer_account_name' =>
                $status === 'pending_bank_transfer'
                    ? $accountName
                    : null,

            'transfer_bank_name' =>
                $status === 'pending_bank_transfer'
                    ? $bankName
                    : null,

            'transfer_expires_at' =>
                $status === 'pending_bank_transfer'
                    ? $accountExpiresAt
                    : null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Verify transaction
    |--------------------------------------------------------------------------
    */

    public function verifyTransaction(
        string $reference
    ): array {
        $this->referenceService
            ->assertValidReference($reference);

        $data = $this->request(
            'GET',
            '/transaction/verify/'
                . rawurlencode($reference)
        );

        $this->assertMatchingReference(
            $reference,
            $data
        );

        $transactionId =
            $this->normalizeTransactionId(
                $data['id'] ?? null
            );

        $amount = $data['amount'] ?? null;

        $currency = $data['currency'] ?? null;

        $status = $data['status'] ?? null;

        $domain = $data['domain'] ?? null;

        $fees = $data['fees'] ?? null;

        $requestedAmount =
            $data['requested_amount'] ?? null;

        if (
            !is_int($amount)
            || $amount < 0
            || !is_string($currency)

            || preg_match(
                '/\A[A-Z]{3}\z/',
                $currency
            ) !== 1

            || !is_string($status)
            || trim($status) === ''
            || strlen($status) > 50

            || !in_array(
                $domain,
                ['test', 'live'],
                true
            )

            || (
                $fees !== null
                && (!is_int($fees) || $fees < 0)
            )

            || (
                $requestedAmount !== null
                && (
                    !is_int($requestedAmount)
                    || $requestedAmount < 0
                )
            )
        ) {
            throw new PaystackApiException(
                message: 'Invalid transaction verification response.'
            );
        }

        return [
            'provider_transaction_id' =>
                $transactionId,

            'reference' => $reference,

            'provider_status' => $status,

            'environment' => $domain,

            'merchant_account' =>
                $this->getMerchantAccount(),

            'amount_minor' => $amount,

            'requested_amount_minor' =>
                $requestedAmount,

            'currency' => $currency,

            'channel' =>
                is_string($data['channel'] ?? null)
                    ? $data['channel']
                    : null,

            'fee_minor' =>
                $fees,

            'paid_at' =>
                is_string($data['paid_at'] ?? null)
                    ? $data['paid_at']
                    : null,

            'is_successful' =>
                $status === 'success',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Authenticate webhook
    |--------------------------------------------------------------------------
    */

    public function verifyWebhookSignature(
        string $rawPayload,
        ?string $signature
    ): bool {
        $maximumBytes = (int) config(
            'payments.webhooks.maximum_payload_bytes',
            262144
        );

        if (
            $maximumBytes <= 0
            || $rawPayload === ''
            || strlen($rawPayload) > $maximumBytes
            || $signature === null
        ) {
            return false;
        }

        $signature = strtolower(trim($signature));

        if (
            preg_match(
                '/\A[a-f0-9]{128}\z/',
                $signature
            ) !== 1
        ) {
            return false;
        }

        $expectedSignature = hash_hmac(
            'sha512',
            $rawPayload,
            $this->getSecretKey()
        );

        return hash_equals(
            $expectedSignature,
            $signature
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Sanitize gateway identifiers
    |--------------------------------------------------------------------------
    */

    private function normalizeTransactionId(
        mixed $value
    ): string {
        if (!is_int($value) && !is_string($value)) {
            throw new PaystackApiException(
                'Invalid Paystack transaction ID.'
            );
        }

        $value = (string) $value;

        $maximum = '18446744073709551615';

        if (
            preg_match('/\A[1-9][0-9]*\z/', $value) !== 1
            || strlen($value) > strlen($maximum)
            || (
                strlen($value) === strlen($maximum)
                && strcmp($value, $maximum) > 0
            )
        ) {
            throw new PaystackApiException(
                'Invalid Paystack transaction ID.'
            );
        }

        return $value;
    }

    /*
    |--------------------------------------------------------------------------
    | Input validation
    |--------------------------------------------------------------------------
    */

    private function assertPaymentInput(
        string $email,
        int $amountMinor,
        string $reference
    ): void {
        if (
            !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            )
            || strlen($email) > 255
        ) {
            throw new InvalidArgumentException(
                'Invalid payment email address.'
            );
        }

        if ($amountMinor <= 0) {
            throw new InvalidArgumentException(
                'Payment amount must be greater than zero.'
            );
        }

        $this->referenceService
            ->assertValidReference($reference);

        $this->getCurrency();

        $this->getMerchantAccount();
    }

    private function assertChannelEnabled(
        string $channel
    ): void {
        $enabled = match ($channel) {
            'card' => $this->isCardEnabled(),

            'bank_transfer' =>
                $this->isBankTransferEnabled(),

            default => false,
        };

        if (!$enabled) {
            throw new InvalidArgumentException(
                'The selected payment channel is unavailable.'
            );
        }
    }

    private function assertCallbackUrl(
        string $url
    ): void {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException(
                'Invalid payment callback URL.'
            );
        }

        $parts = parse_url($url);

        $appUrl = parse_url(
            (string) config('app.url')
        );

        $scheme = $parts['scheme'] ?? '';

        $host = strtolower(
            $parts['host'] ?? ''
        );

        $appHost = strtolower(
            $appUrl['host'] ?? ''
        );

        $port = $parts['port']
            ?? ($scheme === 'https' ? 443 : 80);

        $appPort = $appUrl['port']
            ?? (
                ($appUrl['scheme'] ?? '') === 'https'
                    ? 443
                    : 80
            );

        if (
            $host === ''
            || $host !== $appHost
            || $port !== $appPort
            || $scheme !== ($appUrl['scheme'] ?? '')
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            throw new InvalidArgumentException(
                'Untrusted payment callback URL.'
            );
        }

        if ($scheme === 'https') {
            return;
        }

        if (
            $scheme === 'http'
            && $this->isTestMode()
            && app()->environment('local')
            && in_array($host, [
                'localhost',
                '127.0.0.1',
            ], true)
        ) {
            return;
        }

        throw new InvalidArgumentException(
            'Payment callback must use HTTPS.'
        );
    }

    private function isValidCheckoutUrl(
        string $url
    ): bool {
        if (
            strlen($url) > 2048
            || !filter_var($url, FILTER_VALIDATE_URL)
        ) {
            return false;
        }

        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'https'
            && strtolower($parts['host'] ?? '')
                === 'checkout.paystack.com'

            && ($parts['port'] ?? 443) === 443

            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment']);
    }

    private function assertMatchingReference(
        string $expectedReference,
        array $data,
        bool $outcomeUncertain = false
    ): void {
        $receivedReference =
            $data['reference'] ?? null;

        if (
            !is_string($receivedReference)
            || !hash_equals(
                $expectedReference,
                $receivedReference
            )
        ) {
            throw new PaystackApiException(
                message: 'Paystack transaction reference mismatch.',
                outcomeUncertain: $outcomeUncertain,
            );
        }
    }
}