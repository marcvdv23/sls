<?php

namespace App\Services;

use App\Models\Country;
use App\Models\CountryMonitorRun;
use App\Models\CountryTopic;
use App\Models\CountryUpdate;
use App\Models\TendersOnTimeShortlist;
use App\Support\CountryUpdateDedupeRules;
use App\Support\ReviewFocuses;
use App\Support\WorkspaceContext;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

class TendersOnTimeImportService
{
    public function import(
        string $date,
        bool $dryRun = false,
        ?string $endpoint = null,
        ?string $username = null,
        ?string $key = null,
        int $timeoutSeconds = 45,
        int $inspectRawLimit = 0,
        bool $checkDocuments = false,
        ?string $excludeCountries = null,
    ): array {
        $startedAt = now();
        $postingDate = Carbon::parse($date)->toDateString();
        $endpoint ??= (string) (WorkspaceContext::settingValue('crawler_settings', 'tendersontime_endpoint_url') ?: env('TENDERSONTIME_ENDPOINT', 'https://tmproject.tendersontime.org/tmpApi/tender-pull-json-2interact.php'));
        $username ??= (string) (WorkspaceContext::settingValue('crawler_settings', 'tendersontime_username') ?: env('TENDERSONTIME_USERNAME', '2interact'));
        if ($key === null) {
            $storedKey = WorkspaceContext::settingValue('crawler_settings', 'tendersontime_api_key');
            if (filled($storedKey)) {
                try {
                    $key = Crypt::decryptString((string) $storedKey);
                } catch (\Throwable) {
                    throw new RuntimeException('Stored TendersOnTime API key cannot be decrypted. Enter it again in Crawler Settings.');
                }
            } else {
                $key = env('TENDERSONTIME_KEY');
            }
        }

        if (blank($username) || blank($key)) {
            throw new RuntimeException('TendersOnTime credentials are not configured. Set them in 2Interact Crawler Settings or on the server.');
        }

        $excludedCountryIsos = $this->excludedCountryIsos($excludeCountries);

        try {
            $response = Http::timeout(max(10, $timeoutSeconds))
                ->acceptJson()
                ->get($endpoint, [
                    'username' => $username,
                    'key' => $key,
                    'date' => $postingDate,
                ]);
        } catch (\Throwable) {
            throw new RuntimeException('TendersOnTime API request failed. Check the endpoint and server connectivity.');
        }

        if (! $response->ok()) {
            throw new RuntimeException('TendersOnTime API returned HTTP ' . $response->status() . '.');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('TendersOnTime API did not return a JSON object.');
        }

        if (($payload['status'] ?? null) !== 'success') {
            throw new RuntimeException('TendersOnTime API rejected the request. Check the account and API validity.');
        }

        $parsedItems = collect($payload['data'] ?? [])
            ->filter(fn ($item) => is_array($item))
            ->map(fn (array $item) => $this->normalizeTender($item, $postingDate))
            ->values();
        $totalFound = (int) ($payload['total_found'] ?? $payload['total'] ?? $parsedItems->count());
        $totalShown = (int) ($payload['total_shown'] ?? $parsedItems->count());
        $feedIncomplete = $totalFound > $parsedItems->count() || $totalShown > $parsedItems->count();

        if ($feedIncomplete) {
            Log::warning('TendersOnTime returned fewer records than reported for the posting date.', [
                'posting_date' => $postingDate,
                'total_found' => $totalFound,
                'total_shown' => $totalShown,
                'records_received' => $parsedItems->count(),
            ]);
        }

        $validItems = $parsedItems
            ->filter(fn (array $item) => $this->isHttpUrl((string) $item['source_url']) && filled($item['title']));
        $countryItems = $validItems
            ->filter(fn (array $item) => preg_match('/^[A-Z]{2}$/', (string) $item['country_iso']) === 1);
        $allowedItems = $countryItems
            ->reject(fn (array $item) => in_array($item['country_iso'], $excludedCountryIsos, true));
        $matchedItems = $allowedItems
            ->map(fn (array $item) => $this->withMatchedKeywords($item))
            ->values();
        $keywordItems = $matchedItems
            ->filter(fn (array $item) => $item['matched_keywords'] !== [])
            ->values();
        $subjectItems = $keywordItems
            ->reject(fn (array $item) => $this->isOutOfScopeTender($item))
            ->values();
        $items = $subjectItems
            ->filter(fn (array $item) => $this->hasRelevantProductScope($item))
            ->values();
        $excludedItems = $dryRun
            ? $countryItems->diffKeys($allowedItems)
                ->map(fn (array $item) => $this->withMatchedKeywords($item))
                ->filter(fn (array $item) => $item['matched_keywords'] !== []
                    && ! $this->isOutOfScopeTender($item)
                    && $this->hasRelevantProductScope($item))
                ->values()
            : collect();
        $filteredOut = $parsedItems->count() - $items->count();
        $rawInspectionItems = $inspectRawLimit > 0
            ? $parsedItems
                ->take($inspectRawLimit)
                ->map(fn (array $item) => $this->inspectTender($this->withMatchedKeywords($item), $checkDocuments, $timeoutSeconds))
                ->values()
                ->all()
            : [];

        $stored = collect();
        $errors = [];

        if (! $dryRun) {
            $stored = $items->map(function (array $item) use (&$errors) {
                try {
                    return $this->storeTender($item);
                } catch (\Throwable $exception) {
                    $errors[] = $item['external_id'] . ': ' . $exception->getMessage();

                    return null;
                }
            })->filter()->values();

            $this->storeMonitorRuns($stored, $items, $startedAt, $endpoint, $errors);
        }

        return [
            'posting_date' => $postingDate,
            'endpoint' => $endpoint,
            'total_found' => $totalFound,
            'total_shown' => $totalShown,
            'feed_incomplete' => $feedIncomplete,
            'items_parsed' => $parsedItems->count(),
            'items_invalid' => $parsedItems->count() - $validItems->count(),
            'items_missing_country' => $validItems->count() - $countryItems->count(),
            'items_excluded_country' => $countryItems->count() - $allowedItems->count(),
            'items_unmatched' => $matchedItems->count() - $keywordItems->count(),
            'items_out_of_scope' => $keywordItems->count() - $subjectItems->count(),
            'items_no_product_scope' => $subjectItems->count() - $items->count(),
            'excluded_country_isos' => $excludedCountryIsos,
            'rejection_examples' => [
                'missing_country' => $validItems->diffKeys($countryItems)->take(3)->map(fn (array $item) => $item['title'])->values()->all(),
                'excluded_country' => $countryItems->diffKeys($allowedItems)->take(3)->map(fn (array $item) => $item['country_iso'] . ' | ' . $item['title'])->values()->all(),
                'unmatched' => $matchedItems->filter(fn (array $item) => $item['matched_keywords'] === [])->take(3)->map(fn (array $item) => $item['country_iso'] . ' | ' . $item['title'])->values()->all(),
                'out_of_scope' => $keywordItems->filter(fn (array $item) => $this->isOutOfScopeTender($item))->take(3)->map(fn (array $item) => $item['country_iso'] . ' | ' . $item['title'])->values()->all(),
                'no_product_scope' => $subjectItems->reject(fn (array $item) => $this->hasRelevantProductScope($item))->take(3)->map(fn (array $item) => $item['country_iso'] . ' | ' . $item['title'])->values()->all(),
            ],
            'items_found' => $items->count(),
            'items_filtered_out' => $filteredOut,
            'stored_count' => $stored->count(),
            'errors' => $errors,
            'items' => $items->all(),
            'excluded_items' => $excludedItems->all(),
            'raw_inspection_items' => $rawInspectionItems,
        ];
    }

    public function shortlist(array $item, ?int $userId, bool $allowExcludedCountry = false, bool $manualAlert = false): TendersOnTimeShortlist
    {
        $rawRecord = $item['raw_api_record'] ?? $item['metadata']['raw_api_record'] ?? null;
        if (is_array($rawRecord)) {
            $item = $this->withMatchedKeywords($this->normalizeTender($rawRecord, (string) ($item['publication_date'] ?? now()->toDateString())));
        }

        if (! $this->isHttpUrl((string) ($item['source_url'] ?? '')) || blank($item['title'] ?? null)
            || (! $manualAlert && (($item['matched_keywords'] ?? []) === [] || $this->isOutOfScopeTender($item) || ! $this->hasRelevantProductScope($item)))
            || ($manualAlert && in_array($item['country_iso'] ?? '', ['RU', 'IN', 'CN', 'EC'], true))
            || (! $manualAlert && ! $allowExcludedCountry && in_array($item['country_iso'] ?? '', $this->excludedCountryIsos(null), true))) {
            throw new RuntimeException('This tender is not eligible for the shortlist. Refresh the preview.');
        }

        $update = $this->storeTender($item);
        if ($update->review_status === 'rejected') {
            $update->forceFill([
                'review_status' => 'unreviewed',
                'rejection_reason_code' => null,
                'rejection_reason' => null,
                'rejected_at' => null,
            ])->save();
            $update = $this->storeTender($item);
        }

        $shortlist = TendersOnTimeShortlist::query()->updateOrCreate(
            ['workspace_id' => WorkspaceContext::currentWorkspaceId(), 'country_update_id' => $update->id],
            ['shortlisted_by_user_id' => $userId, 'raw_api_record' => $item['raw_api_record'] ?? null]
        );
        app(TendersOnTimePurchaserService::class)->link($shortlist);

        return $shortlist;
    }

    public function normalizeEmailAlert(array $row, string $countryIso): array
    {
        $documents = array_values(array_filter(array_map('trim', explode(',', (string) ($row['Additional_Documents'] ?? '')))));
        $raw = [
            'tot_id' => $row['TOT_ID'] ?? '',
            'title' => $row['Summary'] ?? '',
            'description' => $row['Description'] ?? '',
            'country_iso' => $countryIso,
            'country' => $row['Country'] ?? '',
            'purchaser_name' => $row['Purchaser_Name'] ?? '',
            'purchaser_address' => $row['Purchaser_Address'] ?? '',
            'purchaser_email' => $row['Purchaser_EmailId'] ?? '',
            'purchaser_website' => $row['Purchaser_Url'] ?? '',
            'tender_notice_no' => $row['Notice_Ref_Number'] ?? '',
            'tender_value' => $row['Cost'] ?? '',
            'currency' => $row['Cost_Currency'] ?? '',
            'posting_date' => $row['Published_Date'] ?? '',
            'closing_date' => $row['Closing_Date'] ?? '',
            'financier' => $row['Financier_Name'] ?? '',
            'notice_document' => $row['Tender_Document'] ?? '',
            'additional_documents' => $documents,
        ];

        return $this->withMatchedKeywords($this->normalizeTender($raw, (string) ($row['Published_Date'] ?? now()->toDateString())));
    }

    private function normalizeTender(array $item, string $postingDate): array
    {
        $requestedPostingDate = $postingDate;
        $externalId = $this->cleanText($item['tot_id'] ?? $item['id'] ?? $item['tender_id'] ?? '');
        $title = $this->cleanText($item['title'] ?? $item['tender_title'] ?? '');
        $description = $this->cleanText($item['description'] ?? $item['tender_description'] ?? '');
        $noticeDocument = trim((string) ($item['notice_document'] ?? $item['document_url'] ?? $item['url'] ?? ''));
        $noticeDocument = $this->isHttpUrl($noticeDocument) ? $noticeDocument : '';
        $additionalDocuments = collect($item['additional_documents'] ?? [])
            ->map(fn ($url) => trim((string) $url))
            ->filter(fn (string $url) => $this->isHttpUrl($url))
            ->values()
            ->all();
        $sourceUrl = $noticeDocument ?: ($additionalDocuments[0] ?? '');
        $countryIso = strtoupper($this->cleanText($item['country_iso'] ?? ''));
        $countryName = $this->cleanText($item['purchaser_country'] ?? $item['country'] ?? '');
        $closingDate = $this->dateOrNull($item['closing_date'] ?? null);
        $apiPostingDate = $this->dateOrNull($item['posting_date'] ?? null);
        $postingDate = $requestedPostingDate;
        $value = $this->cleanText($item['tender_value'] ?? '');
        $currency = strtoupper($this->cleanText($item['currency'] ?? ''));
        $purchaserName = $this->cleanText($item['purchaser_name'] ?? '');
        $purchaserAddress = $this->cleanText($item['purchaser_address'] ?? '');
        $purchaserEmail = $this->cleanText($item['purchaser_email'] ?? '');
        $purchaserWebsite = $this->cleanText($item['purchaser_website'] ?? '');
        $noticeNumber = $this->cleanText($item['tender_notice_no'] ?? '');
        $documentType = $this->cleanText($item['document_type'] ?? '');
        $biddingType = $this->cleanText($item['bidding_type'] ?? '');
        $financier = $this->cleanText($item['financier'] ?? '');
        $cpv = $this->cleanText($item['cpv'] ?? '');

        $summaryLines = array_values(array_filter([
            '[Official tender source] TendersOnTime tender notice.',
            $description,
            $noticeNumber ? 'Notice number: ' . $noticeNumber . '.' : null,
            $documentType ? 'Document type: ' . $documentType . '.' : null,
            $biddingType ? 'Bidding type: ' . $biddingType . '.' : null,
            $closingDate ? 'Closing date: ' . $closingDate . '.' : null,
            $purchaserName ? 'Purchaser: ' . $purchaserName . '.' : null,
            $purchaserEmail ? 'Purchaser email: ' . $purchaserEmail . '.' : null,
            $purchaserWebsite ? 'Purchaser website: ' . $purchaserWebsite . '.' : null,
            $value !== '' ? 'Tender value: ' . trim($value . ' ' . $currency) . '.' : null,
            $financier ? 'Financier: ' . $financier . '.' : null,
            $cpv ? 'CPV: ' . $cpv . '.' : null,
            $additionalDocuments !== [] ? 'Additional documents: ' . implode(', ', $additionalDocuments) : null,
        ]));

        $metadata = [
            'external_id' => $externalId,
            'description' => $description,
            'notice_number' => $noticeNumber,
            'document_type' => $documentType,
            'bidding_type' => $biddingType,
            'posting_date' => $postingDate,
            'api_posting_date' => $apiPostingDate,
            'closing_date' => $closingDate,
            'purchaser_name' => $purchaserName,
            'purchaser_country' => $countryName,
            'purchaser_address' => $purchaserAddress,
            'purchaser_email' => $purchaserEmail,
            'purchaser_website' => $purchaserWebsite,
            'tender_value' => $value,
            'currency' => $currency,
            'financier' => $financier,
            'cpv' => $cpv,
            'notice_document' => $noticeDocument,
            'additional_documents' => $additionalDocuments,
        ];

        return [
            'external_id' => $externalId,
            'country_iso' => $countryIso,
            'country_name' => $countryName,
            'title' => $title,
            'description' => $description,
            'raw_api_record' => $item,
            'match_text' => $title . ' ' . $description,
            'source_name' => 'TendersOnTime',
            'source_url' => $sourceUrl,
            'publication_date' => $postingDate,
            'summary' => implode(' ', $summaryLines) . "\n\n[TendersOnTime JSON]\n" . json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'summary_english' => implode(' ', $summaryLines),
            'relevance_score' => 82,
            'metadata' => $metadata,
        ];
    }

    private function withMatchedKeywords(array $item): array
    {
        $matched = $this->matchedKeywords($item);
        $item['matched_keywords'] = $matched;

        if ($matched !== []) {
            $keywordLine = 'Matched 2Interact keyword(s): ' . implode(', ', $matched) . '.';
            $item['summary'] = $keywordLine . ' ' . $item['summary'];
            $item['summary_english'] = $keywordLine . ' ' . $item['summary_english'];
        }

        return $item;
    }

    private function matchedKeywords(array $item): array
    {
        $text = $this->matchableText((string) ($item['match_text'] ?? ''));

        return $this->tenderKeywordTerms()
            ->filter(fn (string $term) => $this->textMatchesTerm($text, $term) && $this->hasRequiredContext($text, $term))
            ->take(10)
            ->values()
            ->all();
    }

    private function matchableText(string $text): string
    {
        $text = Str::lower(Str::ascii($text));

        // Bidder eligibility requirements are not the subject of the procurement.
        return preg_replace(
            '/\b(?:social security|nssf|national social security fund)\s+(?:clearance|certificate|compliance|registration number)\b/i',
            '',
            $text
        ) ?? $text;
    }

    private function tenderKeywordTerms(): Collection
    {
        static $terms = null;

        if ($terms instanceof Collection) {
            return $terms;
        }

        $focusKeys = ['social_security', 'hrms_tenders', 'erms_tenders', 'ebpc_tenders'];
        $fallback = collect(config('country_intelligence.focuses', []))
            ->only($focusKeys)
            ->flatMap(fn (array $focus) => $focus['strong_signals'] ?? []);

        $focusTerms = collect($focusKeys)
            ->flatMap(function (string $focusKey) {
                try {
                    return ReviewFocuses::get($focusKey)['strong_signals'] ?? [];
                } catch (\Throwable) {
                    return [];
                }
            });

        $mustInclude = [
            'national provident fund',
            'provident fund',
            'national insurance',
            'social security',
            'social security administration',
            'social security administration software',
            'social insurance',
            'benefits administration',
            'pension administration',
            'pension payroll',
            'pensioner payroll',
            'benefits management',
            'benefits software',
            'benefits system',
            'benefit payment system',
            'payroll management',
            'human resources information system',
            'human resources management software',
            'human capital management',
            'enterprise resource planning',
            'enterprise resources planning',
            'compliance software',
            'risk management software',
            'budgeting software',
            'budget management',
            'time and attendance',
            'time & attendance',
            'time tracking',
            'absence management',
            'leave management',
            'leave tracking',
            'scheduling software',
            'recruitment management software',
            'applicant tracking software',
            'talent management',
            'performance management',
            'competency management',
            'learning management',
            'training software',
            'training management',
            'succession planning',
            'career planning',
            'risk management system',
        ];

        $terms = $focusTerms
            ->merge($fallback)
            ->merge($mustInclude)
            ->map(fn ($term) => Str::lower(Str::ascii(trim((string) $term))))
            ->filter()
            ->reject(fn (string $term) => in_array($term, [
                'bid',
                'css',
                'hcm',
                'rfp',
                'tender',
                'tenders',
                'government',
                'procurement',
                'human resource',
                'human resources',
                'request for proposal',
                'expression of interest',
            ], true))
            ->unique()
            ->sortByDesc(fn (string $term) => strlen($term))
            ->values();

        return $terms;
    }

    private function textMatchesTerm(string $text, string $term): bool
    {
        if ($term === '') {
            return false;
        }

        return (bool) preg_match('/(?<![a-z0-9])' . preg_quote($term, '/') . '(?![a-z0-9])/i', $text);
    }

    private function hasRequiredContext(string $text, string $term): bool
    {
        return match ($term) {
            'budgeting' => Str::contains($text, ['software', 'system', 'platform', 'application', 'financial planning', 'budget management']),
            'performance management' => Str::contains($text, ['employee', 'personnel', 'staff', 'workforce', 'talent', 'human resource', 'hrms', 'hris']),
            default => true,
        };
    }

    private function isOutOfScopeTender(array $item): bool
    {
        $title = Str::lower(Str::ascii((string) ($item['title'] ?? '')));

        // A relevant agency or compliance phrase does not make unrelated goods or notices a product opportunity.
        $physicalGoods = (bool) preg_match(
            '/\b(?:cleaning|janitorial|housekeeping|catering|landscaping|painting|plumbing|furniture|stationery|office supplies|construction|renovation|refurbishment|repair works?|civil works|road works?|building maintenance|maintenance of (?:buildings?|offices?|premises)|electrical works?|hvac|air conditioning|coal|boiler|vehicles?|medical supplies|security guards?|guarding services|pest control|waste collection|power back-?up equipment|ups power|graduate internship|internship programme|bursary scheme)\b|\b(?:provision|procurement|supply) of (?:general |medical |health |motor |property |group )?insurance (?:cover|services|polic(?:y|ies))\b/i',
            $title
        );

        $medicalSupply = (bool) preg_match(
            '/\b(?:supply|purchase|procurement|delivery)\s+of\b.*\b(?:drugs? for medical use|(?:medicinal|medical) product(?:s|\(s\))?|medical consumables|pharmaceuticals?|wheelchairs?|medical devices?|medical equipment|medicines?)(?![a-z0-9])/i',
            $title
        );

        $staffRecruitment = (bool) preg_match(
            '/\b(?:recruitment|hiring|selection|appointment|placement)\s+(?:and\s+selection\s+)?(?:of|for)\b.{0,60}\b(?:staff|personnel|employees?|consultants?|officers?|managers?)\b|\b(?:job vacancies|staffing services|recruitment services)\b/i',
            $title
        );

        return $physicalGoods || $medicalSupply || $staffRecruitment;
    }

    private function hasRelevantProductScope(array $item): bool
    {
        $title = Str::lower(Str::ascii((string) ($item['title'] ?? '')));
        $description = Str::lower(Str::ascii((string) ($item['description'] ?? '')));
        $domain = '/\b(?:social security|social insurance|national insurance|provident fund|pension(?:s|er)?|benefit(?!\s+of\b)s?|payroll|human resources?|workforce|recruitment management|applicant tracking|talent management|performance management|competenc(?:y|ies) management|learning management|training management|training|budget(?:ing| management| planning)|financial management|enterprise risk|risk management|compliance management|time (?:and|&) attendance|time management|time tracking|attendance management|absence management|leave management|leave tracking|succession planning|career planning)\b/i';
        $solution = '/\b(?:software|information systems?|management systems?|digital platforms?|online portals?|web applications?|mobile applications?|system implementation|systems integration|automation)\b/i';
        $namedSystem = '/\b(?:hrms|hris|hrmis|hrims|ssas|erp|ifmis|fmis|erms|grc)\b|\b(?:human resources? information system|enterprise resource planning|(?:social security|social insurance|national insurance|provident fund|pension(?:s|er)?|payroll|benefits?|benefit payment|time (?:and|&) attendance|leave(?: tracking)?|training|learning|competenc(?:y|ies)|budget(?:ing| management)|risk management) (?:administration |management )?systems?)\b/i';
        $consulting = '/\b(?:consultancy|consulting|technical assistance|advisory services|systems? design|feasibility study)\b/i';

        if (preg_match($namedSystem, $title)) {
            return true;
        }

        if (preg_match($solution, $title) && preg_match($domain, $title)) {
            return true;
        }

        $specificDescription = '/\b(?:social security administration|social insurance administration|provident fund|pension administration|pension payroll|benefits? administration|benefits? management|payroll management|human resources? management|time (?:and|&) attendance|time tracking|attendance management|absence management|leave management|learning management|training management|performance management|competenc(?:y|ies) management|budget management|enterprise risk management|risk management)\b/i';

        if (preg_match($consulting, $title)
            && preg_match('/\b(?:social security|social insurance|provident fund|pension(?:s|er)?|benefits? administration|human resources?|budget(?:ing| management)|risk management)\s+(?:administration|reform|moderni[sz]ation|digital transformation|system|policy)\b/i', $title)) {
            return true;
        }

        if (! preg_match($specificDescription, $description)) {
            return false;
        }

        $describesSystem = (bool) preg_match('/\b(?:software|systems?|platforms?|applications?|portals?)\b/i', $description);

        return (bool) (($describesSystem && (preg_match($consulting, $title) || preg_match($solution, $title)))
            || (preg_match($consulting, $title) && preg_match('/\b(?:reform|moderni[sz]ation)\b/i', $description)));
    }

    private function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function excludedCountryIsos(?string $override): array
    {
        $configured = $override ?? (string) (WorkspaceContext::settingValue('crawler_settings', 'tendersontime_excluded_country_isos') ?? '');
        $codes = collect(preg_split('/[\s,]+/', strtoupper($configured)) ?: [])
            ->filter()
            ->unique()
            ->values();

        if ($codes->contains(fn (string $code) => preg_match('/^[A-Z]{2}$/', $code) !== 1)) {
            throw new RuntimeException('TendersOnTime excluded countries must be comma-separated two-letter ISO codes.');
        }

        return $codes->merge(['CN', 'IN', 'RU'])->unique()->values()->all();
    }

    private function inspectTender(array $item, bool $checkDocuments, int $timeoutSeconds): array
    {
        $metadata = $item['metadata'] ?? [];
        $documents = collect($this->documentLinks($item))
            ->map(function (array $document) use ($checkDocuments, $timeoutSeconds) {
                if ($checkDocuments) {
                    $document['check'] = $this->checkDocumentUrl((string) $document['url'], $timeoutSeconds);
                }

                return $document;
            })
            ->values()
            ->all();

        return [
            'external_id' => $item['external_id'] ?? '',
            'notice_number' => $metadata['notice_number'] ?? '',
            'country_iso' => $item['country_iso'] ?? '',
            'country_name' => $item['country_name'] ?? '',
            'title' => $item['title'] ?? '',
            'short_description' => $this->shortDescription((string) ($item['summary_english'] ?? '')),
            'posting_date' => $metadata['posting_date'] ?? $item['publication_date'] ?? '',
            'closing_date' => $metadata['closing_date'] ?? '',
            'document_type' => $metadata['document_type'] ?? '',
            'bidding_type' => $metadata['bidding_type'] ?? '',
            'purchaser_name' => $metadata['purchaser_name'] ?? '',
            'purchaser_country' => $metadata['purchaser_country'] ?? '',
            'purchaser_email' => $metadata['purchaser_email'] ?? '',
            'purchaser_website' => $metadata['purchaser_website'] ?? '',
            'tender_value' => trim((string) ($metadata['tender_value'] ?? '') . ' ' . (string) ($metadata['currency'] ?? '')),
            'financier' => $metadata['financier'] ?? '',
            'cpv' => $metadata['cpv'] ?? '',
            'source_url' => $item['source_url'] ?? '',
            'matched_keywords' => $item['matched_keywords'] ?? [],
            'documents' => $documents,
        ];
    }

    private function documentLinks(array $item): array
    {
        $metadata = $item['metadata'] ?? [];
        $links = [];

        if (filled($metadata['notice_document'] ?? null)) {
            $links[] = ['label' => 'notice_document', 'url' => (string) $metadata['notice_document']];
        }

        foreach (($metadata['additional_documents'] ?? []) as $index => $url) {
            if (filled($url)) {
                $links[] = ['label' => 'additional_document_' . ($index + 1), 'url' => (string) $url];
            }
        }

        if ($links === [] && filled($item['source_url'] ?? null)) {
            $links[] = ['label' => 'source_url', 'url' => (string) $item['source_url']];
        }

        return collect($links)
            ->unique('url')
            ->values()
            ->all();
    }

    private function checkDocumentUrl(string $url, int $timeoutSeconds): array
    {
        try {
            $response = Http::timeout(max(10, min($timeoutSeconds, 30)))->head($url);

            if ($response->status() === 405) {
                $response = Http::timeout(max(10, min($timeoutSeconds, 30)))
                    ->withHeaders(['Range' => 'bytes=0-0'])
                    ->get($url);
            }

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'content_type' => (string) $response->header('content-type', ''),
                'content_length' => (string) $response->header('content-length', ''),
            ];
        } catch (\Throwable $exception) {
            return [
                'ok' => false,
                'status' => null,
                'content_type' => '',
                'content_length' => '',
                'error' => Str::limit($exception->getMessage(), 180),
            ];
        }
    }

    private function shortDescription(string $summary): string
    {
        $summary = preg_replace('/\[TendersOnTime JSON\].*/s', '', $summary) ?? $summary;
        $summary = preg_replace('/^\[Official tender source\]\s*TendersOnTime tender notice\.\s*/', '', $summary) ?? $summary;
        $summary = preg_replace('/\s+/', ' ', $summary) ?? $summary;

        return Str::limit(trim($summary), 500);
    }

    private function storeTender(array $item): CountryUpdate
    {
        $country = $this->ensureCountry($item);
        $topic = $this->ensureTopic($country);
        $sourceUrl = (string) $item['source_url'];
        $fingerprint = CountryUpdateDedupeRules::sourceFingerprint($sourceUrl)
            ?: hash('sha256', 'tendersontime|' . ($item['external_id'] ?: $sourceUrl));

        $existing = CountryUpdate::query()
            ->where('country_id', $country->id)
            ->where(function ($query) use ($sourceUrl, $fingerprint, $item) {
                $query->where('source_url', $sourceUrl)
                    ->orWhere('source_fingerprint', $fingerprint);

                if (filled($item['external_id'])) {
                    $query->orWhere('summary', 'like', '%"external_id":"' . addcslashes((string) $item['external_id'], '\\%_') . '"%');
                }
            })
            ->orderByRaw("CASE WHEN review_status = 'rejected' THEN 0 WHEN map_processed_at IS NOT NULL THEN 1 WHEN archive_read_at IS NOT NULL THEN 2 ELSE 3 END")
            ->orderBy('id')
            ->first();

        $candidateKeys = CountryUpdateDedupeRules::semanticDuplicateKeys($item + ['country_id' => $country->id]);

        if (! $existing && $candidateKeys !== []) {
            $existing = CountryUpdate::query()
                ->where('country_id', $country->id)
                ->where('review_status', '!=', 'rejected')
                ->where(function ($query) {
                    $query->where('source_name', 'like', '%TendersOnTime%')
                        ->orWhere('summary', 'like', '%[TendersOnTime JSON]%');
                })
                ->orderByRaw("CASE WHEN map_processed_at IS NOT NULL THEN 0 WHEN archive_read_at IS NOT NULL THEN 1 ELSE 2 END")
                ->orderBy('id')
                ->get()
                ->first(fn (CountryUpdate $update) => array_intersect($candidateKeys, CountryUpdateDedupeRules::semanticDuplicateKeys($update)) !== []);
        }

        $payload = [
            'country_id' => $country->id,
            'country_topic_id' => $topic->id,
            'title' => $item['title'],
            'title_english' => $item['title'],
            'title_original' => $item['title'],
            'source_name' => $item['source_name'],
            'source_url' => $sourceUrl,
            'source_fingerprint' => $fingerprint,
            'publication_date' => $item['publication_date'],
            'retrieved_at' => now(),
            'summary' => $item['summary'],
            'summary_english' => $item['summary_english'],
            'relevance_score' => $item['relevance_score'],
        ];

        if ($existing) {
            if ($existing->review_status === 'rejected' || $existing->map_processed_at || $existing->archive_read_at) {
                if (blank($existing->source_fingerprint)) {
                    $existing->forceFill(['source_fingerprint' => $fingerprint])->save();
                }

                return $existing;
            }

            $existing->fill($payload)->save();

            return $existing;
        }

        return CountryUpdate::query()->create($payload + [
            'review_status' => 'unreviewed',
        ]);
    }

    private function ensureCountry(array $item): Country
    {
        $iso = strtoupper((string) ($item['country_iso'] ?: ''));
        $name = (string) ($item['country_name'] ?: $iso ?: 'Unknown');

        if ($iso !== '') {
            return Country::query()->firstOrCreate(
                ['iso_code' => $iso],
                ['name' => $name, 'profile_status' => 'draft'],
            );
        }

        return Country::query()->firstOrCreate(
            ['name' => $name],
            ['iso_code' => null, 'profile_status' => 'draft'],
        );
    }

    private function ensureTopic(Country $country): CountryTopic
    {
        return CountryTopic::query()->updateOrCreate(
            ['country_id' => $country->id, 'topic' => 'TendersOnTime tender feed'],
            ['tracking_status' => 'active'],
        );
    }

    private function storeMonitorRuns(Collection $stored, Collection $items, Carbon $startedAt, string $endpoint, array $errors): void
    {
        $stored->groupBy('country_id')->each(function (Collection $updates, int $countryId) use ($items, $startedAt, $endpoint, $errors): void {
            $countryIso = Country::query()->whereKey($countryId)->value('iso_code');
            $matchedItems = $items->filter(fn (array $item) => strtoupper((string) $item['country_iso']) === strtoupper((string) $countryIso));

            CountryMonitorRun::query()->create([
                'country_id' => $countryId,
                'focus' => 'tender_rfp',
                'started_at' => $startedAt,
                'finished_at' => now(),
                'sources_checked' => [$endpoint],
                'items_found' => $updates->filter(fn (CountryUpdate $update) => $update->wasRecentlyCreated)->count(),
                'status' => $errors === [] ? 'completed' : 'completed_with_errors',
                'error_message' => $errors === [] ? null : implode("\n", array_slice($errors, 0, 5)),
            ]);
        });
    }

    private function cleanText(mixed $value): string
    {
        $text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<br\s*\/?>/i', ' ', $text) ?? $text;
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($text);
    }

    private function dateOrNull(mixed $value): ?string
    {
        try {
            $value = trim((string) $value);

            return $value === '' ? null : Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
