<?php

namespace App\Services;

use App\Models\CountryUpdateOrganization;
use App\Models\MarketOrganization;
use App\Models\TendersOnTimeShortlist;
use App\Support\SocialSecurityAdminNameCleaner;
use Illuminate\Support\Str;

class TendersOnTimePurchaserService
{
    public function link(TendersOnTimeShortlist $entry): ?MarketOrganization
    {
        $update = $entry->countryUpdate;
        if (! $update) {
            return null;
        }

        $summaryMetadata = json_decode(trim(Str::after((string) $update->summary, '[TendersOnTime JSON]')), true);
        $summaryMetadata = is_array($summaryMetadata) ? $summaryMetadata : [];
        $name = SocialSecurityAdminNameCleaner::repairMojibake(trim((string) ($entry->purchaser_name_override ?: (
            $summaryMetadata['purchaser_name'] ?? $entry->raw_api_record['purchaser_name'] ?? ''
        ))));
        if ($name === '' || Str::length($name) > 255 || in_array(Str::lower($name), ['n/a', 'na', 'none', 'unknown', 'not provided', '-', 'marketing', 'procurement', 'purchasing'], true)) {
            return null;
        }

        $country = $update->country;
        $iso = (string) ($country?->iso_code ?? '');
        if ($iso === '') {
            return null;
        }

        $normalized = Str::lower(trim(preg_replace('/\s+/', ' ', Str::ascii($name))));
        $organization = MarketOrganization::query()
            ->where('country_iso', $iso)
            ->where(fn ($query) => $query->where('name_normalized', $normalized)->orWhere('name', $name))
            ->whereNotIn('status', ['duplicate', 'sanctioned'])
            ->first();

        if (! $organization) {
            $organization = MarketOrganization::query()->firstOrCreate(
                ['source_fingerprint' => hash('sha256', 'tendersontime-purchaser|' . $iso . '|' . $normalized)],
                [
                    'name' => $name,
                    'name_normalized' => $normalized,
                    'organization_type' => 'other',
                    'industry' => 'other',
                    'organization_subcategory' => 'other',
                    'country' => $country->name,
                    'country_raw' => $country->name,
                    'country_iso' => $iso,
                    'country_resolution_status' => 'resolved',
                    'region' => $country->region,
                    'status' => 'active',
                    'lead_status' => 'researching',
                    'lead_source' => 'TendersOnTime purchaser',
                ]
            );
        }
        if (in_array($organization->status, ['duplicate', 'sanctioned'], true)) {
            return null;
        }

        CountryUpdateOrganization::query()->updateOrCreate(
            ['country_update_id' => $update->id, 'market_organization_id' => $organization->id],
            ['context' => 'purchaser']
        );

        return $organization;
    }
}
