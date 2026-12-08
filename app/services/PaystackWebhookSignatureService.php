<?php

namespace App\Services;

use Illuminate\Http\Request;

class PaystackWebhookSignatureService
{
    public function __construct(
        private readonly PaystackService $paystackService
    ) {}

    public function verify(Request $request): bool
    {
        $payload = $request->getContent();

        if (
            $payload === ''
            || strlen($payload) > (int) config(
                'paystack_webhooks.maximum_payload_size',
                262144
            )
        ) {
            return false;
        }

        $signature = $request->header(
            'Paystack-Signature'
        );

        /*
         * Prefer dedicated webhook signing secrets.
         */

        if ($signature !== null) {

            return $this->verifyModernSignature(
                $payload,
                $signature
            );
        }

        /*
         * Support existing Paystack integrations.
         */

        if (
            !config(
                'paystack_webhooks.allow_legacy_signature'
            )
        ) {
            return false;
        }

        return $this->paystackService
            ->verifyWebhookSignature(
                $payload,
                $request->header(
                    'X-Paystack-Signature'
                )
            );
    }

    private function verifyModernSignature(
        string $payload,
        string $header
    ): bool {

        $secret = config(
            'paystack_webhooks.signing_secret'
        );

        if (
            !is_string($secret)
            || !str_starts_with($secret, 'whsec_')
            || strlen($header) > 8192
        ) {
            return false;
        }

        $timestamps = [];

        $signatures = [];

        foreach (explode(',', $header) as $part) {

            $part = trim($part);

            if (str_starts_with($part, 't=')) {

                $timestamps[] = substr($part, 2);

                continue;
            }

            if (str_starts_with($part, 'v1=')) {

                $value = substr($part, 3);

                $pieces = explode(
                    ':',
                    $value,
                    2
                );

                if (
                    count($pieces) !== 2
                    || !str_starts_with(
                        $pieces[0],
                        'whk_'
                    )
                    || !preg_match(
                        '/\A[a-f0-9]{128}\z/',
                        $pieces[1]
                    )
                ) {
                    continue;
                }

                $signatures[] = $pieces[1];
            }
        }

        if (
            count($timestamps) !== 1
            || empty($signatures)
        ) {
            return false;
        }

        $timestamp = $timestamps[0];

        if (
            !preg_match(
                '/\A[0-9]{1,12}\z/',
                $timestamp
            )
        ) {
            return false;
        }

        $tolerance = (int) config(
            'paystack_webhooks.timestamp_tolerance',
            300
        );

        if (
            abs(
                now()->getTimestamp()
                - (int) $timestamp
            ) > $tolerance
        ) {
            return false;
        }

        $expected = hash_hmac(

            'sha512',

            $timestamp . '.' . $payload,

            $secret

        );

        foreach ($signatures as $signature) {

            if (hash_equals($expected, $signature)) {

                return true;
            }
        }

        return false;
    }
}