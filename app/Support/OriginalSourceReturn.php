<?php

namespace App\Support;

final class OriginalSourceReturn
{
    public static function resolve(string $sourceName, mixed $returnTo, string $reviewUrl, array $tendersOnTimeRoutes): array
    {
        if (! str_contains(strtolower($sourceName), 'tendersontime')) {
            return ['url' => $reviewUrl, 'label' => 'Back to review'];
        }

        $labels = [
            'search' => 'Back to TendersOnTime search',
            'shortlist' => 'Back to TendersOnTime shortlist',
            'calendar' => 'Back to TendersOnTime calendar',
        ];
        $fallback = ['url' => $tendersOnTimeRoutes['search'], 'label' => $labels['search']];

        if (! is_string($returnTo) || ! str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')
            || preg_match('/[\x00-\x1F\x7F\\\\]/', $returnTo)) {
            return $fallback;
        }

        $parts = parse_url($returnTo);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return $fallback;
        }

        foreach ($labels as $key => $label) {
            if (($parts['path'] ?? '') === parse_url($tendersOnTimeRoutes[$key], PHP_URL_PATH)) {
                return ['url' => $returnTo, 'label' => $label];
            }
        }

        return $fallback;
    }
}
