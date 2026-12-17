<?php

namespace App\Services;

use App\Models\CampaignOrganizationReview;
use App\Models\Country;
use App\Models\MarketOrganization;
use App\Support\WorkspaceContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CampaignOrganizationMatcher
{
    public const CAMPAIGN = 'social-security-heads-2026-12-16';

    public static function normalize(?string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $value))));
    }

    public static function domain(?string $url): string
    {
        $host = parse_url(trim((string) $url), PHP_URL_HOST);

        return Str::lower(preg_replace('/^www\./', '', (string) $host));
    }

    public static function cleanUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(Str::lower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    public function import(UploadedFile $file): array
    {
        return DB::transaction(fn () => $this->importRows($file));
    }

    private function importRows(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => 'The CSV could not be opened.']);
        }

        try {
            $headers = fgetcsv($handle, 0, ',', '"', '');
            $headers = array_map(fn ($header) => trim((string) $header, "\xEF\xBB\xBF \t\r\n"), $headers ?: []);
            $required = ['Country', 'Body', 'Acronym', 'Type', 'Head', 'Title', 'Head email', 'Email', 'Website'];
            if (array_diff($required, $headers)) {
                throw ValidationException::withMessages(['file' => 'This is not the contacts-and-heads CSV. Required columns are missing.']);
            }

            $countries = Country::query()->get(['name', 'iso_code'])->keyBy(fn ($country) => self::normalize($country->name));
            $organizationsByCountry = [];
            $counts = ['matched' => 0, 'needs_review' => 0, 'missing' => 0, 'unchanged' => 0];
            $workspaceId = WorkspaceContext::currentWorkspaceId();
            while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    throw ValidationException::withMessages(['file' => 'A CSV row has the wrong number of columns.']);
                }
                $row = array_combine($headers, $values);
                $name = trim((string) $row['Body']);
                $country = trim((string) $row['Country']);
                if ($name === '' || $country === '') {
                    continue;
                }
                $iso = $countries->get(self::normalize($country))?->iso_code;
                if (! $iso) {
                    $knownIsos = MarketOrganization::query()->where('country', $country)->whereNotNull('country_iso')
                        ->distinct()->pluck('country_iso')->unique();
                    $iso = $knownIsos->count() === 1 ? $knownIsos->first() : null;
                }
                $key = $iso ?: self::normalize($country);
                if (! array_key_exists($key, $organizationsByCountry)) {
                    $organizationsByCountry[$key] = MarketOrganization::query()
                        ->whereNotIn('status', ['duplicate', 'sanctioned'])
                        ->where(fn ($query) => $iso ? $query->where('country_iso', $iso) : $query->where('country', $country))
                        ->get(['id', 'name', 'name_normalized', 'country_iso', 'organization_subcategory', 'website_url', 'website_domain']);
                }
                $fingerprint = hash('sha256', self::normalize($country) . '|' . self::normalize($name));
                $review = CampaignOrganizationReview::query()->firstOrNew([
                    'workspace_id' => $workspaceId,
                    'campaign_key' => self::CAMPAIGN,
                    'row_fingerprint' => $fingerprint,
                ]);
                if ($review->exists && $review->reviewed_at) {
                    $counts['unchanged']++;
                    continue;
                }
                $website = self::cleanUrl($row['Website']);
                $matches = $this->candidates($name, $row['Acronym'], $website, $organizationsByCountry[$key]);
                $rejectedIds = $review->rejected_ids ?: [];
                $activeMatches = $matches->reject(fn ($match) => in_array($match['id'], $rejectedIds, true))->values();
                $exact = $activeMatches->filter(fn ($match) => in_array('Exact name', $match['reasons'], true));
                $safeExact = ! $rejectedIds && $exact->count() === 1 && $activeMatches->count() === 1
                    && ($activeMatches->first()['domain_agrees'] || $activeMatches->first()['domain_missing'])
                    && ! $this->categoryConflict($name, $organizationsByCountry[$key]->firstWhere('id', $activeMatches->first()['id']));
                $status = $safeExact ? 'matched' : ($activeMatches->isEmpty() && ! $rejectedIds ? 'missing' : 'needs_review');
                $review->fill([
                    'country' => $country,
                    'country_iso' => $iso,
                    'organization_name' => $name,
                    'acronym' => trim((string) $row['Acronym']) ?: null,
                    'organization_type' => trim((string) $row['Type']) ?: null,
                    'website_url' => $website,
                    'head_name' => trim((string) $row['Head']) ?: null,
                    'head_title' => trim((string) $row['Title']) ?: null,
                    'head_email' => trim((string) $row['Head email']) ?: null,
                    'general_email' => trim((string) $row['Email']) ?: null,
                    'head_source_url' => self::cleanUrl($row['Head source'] ?? null),
                    'head_checked_at' => $row['Head checked'] ?: null,
                    'source_note' => trim((string) ($row['Note'] ?? '')) ?: null,
                    'candidate_ids' => $matches->pluck('id')->all(),
                    'candidate_evidence' => $matches->mapWithKeys(fn ($match) => [$match['id'] => $match['reasons']])->all(),
                    'rejected_ids' => $rejectedIds,
                    'matched_organization_id' => $safeExact ? $activeMatches->first()['id'] : null,
                    'status' => $status,
                    'match_reason' => $safeExact ? 'Unique exact name in the same country; website agrees or is absent.'
                        : ($activeMatches->isEmpty() && ! $rejectedIds ? 'No similar same-country CRM record found.' : 'Similar same-country records require a decision.'),
                ])->save();
                $counts[$status]++;
            }

            return $counts;
        } finally {
            fclose($handle);
        }
    }

    public function candidates(string $name, ?string $acronym, ?string $website, $organizations)
    {
        $normalized = self::normalize($name);
        $short = self::normalize($acronym);
        $domain = self::domain($website);

        return $organizations->map(function ($organization) use ($normalized, $short, $domain) {
            $other = self::normalize($organization->name);
            $otherDomain = self::domain($organization->website_url) ?: Str::lower((string) $organization->website_domain);
            $exact = $normalized !== '' && $normalized === $other;
            $sameDomain = $domain !== '' && $domain === $otherDomain;
            $sameAcronym = strlen($short) >= 3 && ($short === $other || Str::startsWith($other, $short . ' '));
            similar_text($normalized, $other, $similarity);
            if (! ($exact || $sameDomain || $sameAcronym || $similarity >= 68)) {
                return null;
            }

            return [
                'id' => $organization->id,
                'score' => ($exact ? 100 : 0) + ($sameDomain ? 80 : 0) + ($sameAcronym ? 55 : 0) + $similarity / 2,
                'reasons' => array_values(array_filter([
                    $exact ? 'Exact name' : null,
                    $sameDomain ? 'Same website domain' : null,
                    $sameAcronym ? 'Acronym' : null,
                    $similarity >= 68 && ! $exact ? 'Similar name' : null,
                ])),
                'domain_agrees' => $sameDomain,
                'domain_missing' => $domain === '' || $otherDomain === '',
            ];
        })->filter()->sortByDesc('score')->take(8)->values();
    }

    private function categoryConflict(string $name, ?MarketOrganization $organization): bool
    {
        if (! $organization) {
            return false;
        }
        $name = self::normalize($name);
        $civil = Str::contains($name, ['civil service', 'public servant', 'public officer', 'fonctionnaire']);

        return $civil && in_array($organization->organization_subcategory,
            ['pensions_military', 'pensions_private_sector', 'social_security_administration'], true);
    }
}
