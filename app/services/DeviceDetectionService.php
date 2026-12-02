<?php

namespace App\Services;

class DeviceDetectionService
{
    public function detect(?string $userAgent): array
    {
        $userAgent = $userAgent ?? '';

        $platform = $this->detectPlatform($userAgent);

        $browser = $this->detectBrowser($userAgent);

        $device = $this->detectDevice($userAgent);

        return [

            'platform' => $platform,

            'browser' => $browser,

            'device' => $device,

            'label' => $platform . ' · ' . $browser,

        ];
    }


    private function detectPlatform(string $agent): string
    {
        return match (true) {

            str_contains($agent, 'iPhone') => 'iPhone',

            str_contains($agent, 'iPad') => 'iPad',

            str_contains($agent, 'Android') => 'Android',

            str_contains($agent, 'Windows') => 'Windows',

            str_contains($agent, 'CrOS') => 'ChromeOS',

            str_contains($agent, 'Macintosh') => 'macOS',

            str_contains($agent, 'Linux') => 'Linux',

            default => 'Unknown platform',

        };
    }


    private function detectBrowser(string $agent): string
    {
        return match (true) {

            str_contains($agent, 'Edg/') ||
            str_contains($agent, 'EdgA/') ||
            str_contains($agent, 'EdgiOS/')
                => 'Microsoft Edge',

            str_contains($agent, 'OPR/') ||
            str_contains($agent, 'Opera')
                => 'Opera',

            str_contains($agent, 'SamsungBrowser/')
                => 'Samsung Internet',

            str_contains($agent, 'Firefox/') ||
            str_contains($agent, 'FxiOS/')
                => 'Firefox',

            str_contains($agent, 'Chrome/') ||
            str_contains($agent, 'CriOS/')
                => 'Chrome',

            str_contains($agent, 'Safari/')
                => 'Safari',

            default => 'Unknown browser',

        };
    }


    private function detectDevice(string $agent): string
    {
        return match (true) {

            str_contains($agent, 'iPad')
                => 'tablet',

            str_contains($agent, 'Android') &&
            !str_contains($agent, 'Mobile')
                => 'tablet',

            str_contains($agent, 'iPhone') ||
            str_contains($agent, 'Mobile') ||
            str_contains($agent, 'Android')
                => 'mobile',

            str_contains($agent, 'Windows') ||
            str_contains($agent, 'Macintosh') ||
            str_contains($agent, 'Linux') ||
            str_contains($agent, 'CrOS')
                => 'desktop',

            default => 'unknown',

        };
    }


    public function maskIp(?string $ip): string
    {
        if (!$ip) {

            return 'IP unavailable';

        }

        if (filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4
        )) {

            $parts = explode('.', $ip);

            return $parts[0]
                . '.'
                . $parts[1]
                . '.xxx.xxx';

        }

        if (filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV6
        )) {

            $packed = inet_pton($ip);

            return bin2hex(substr($packed, 0, 2))
                . ':'
                . bin2hex(substr($packed, 2, 2))
                . ':****';

        }

        return 'IP unavailable';
    }
}