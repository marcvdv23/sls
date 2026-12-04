<?php

namespace App\Services;

use App\Models\Country;
use App\Models\CountryUpdate;
use App\Support\WorkspaceContext;
use Illuminate\Support\Facades\DB;

class TendersOnTimeEmailAlertReview
{
    public function __construct(
        private TendersOnTimeEmailAlertReader $reader,
        private TendersOnTimeImportService $importer,
    ) {
    }

    public function prepare(array $files, int $userId): array
    {
        $items = [];
        $seenInUpload = [];
        $counts = ['received' => 0, 'excluded_country' => 0, 'already_reviewed' => 0, 'duplicate_in_files' => 0, 'invalid' => 0];
        $workspaceId = WorkspaceContext::currentWorkspaceId();

        foreach ($files as $file) {
            foreach ($this->reader->read($file) as $row) {
                $counts['received']++;
                $id = trim((string) ($row['TOT_ID'] ?? ''));
                if (! preg_match('/^\d{1,30}$/', $id)) {
                    $counts['invalid']++;
                    continue;
                }
                if (isset($seenInUpload[$id])) {
                    $counts['duplicate_in_files']++;
                    continue;
                }
                $seenInUpload[$id] = true;

                $countryName = trim((string) ($row['Country'] ?? ''));
                $aliases = [
                    'usa' => 'US', 'united states' => 'US', 'viet nam' => 'VN',
                    'south korea' => 'KR', 'taiwan' => 'TW', 'turkey' => 'TR',
                    'czech republic' => 'CZ', 'russia' => 'RU', 'china' => 'CN',
                    'india' => 'IN', 'ecuador' => 'EC',
                ];
                $iso = $aliases[mb_strtolower($countryName)]
                    ?? strtoupper((string) Country::query()->where('name', $countryName)->value('iso_code'));
                if (in_array($iso, ['RU', 'IN', 'CN', 'EC'], true)
                    || in_array(mb_strtolower($countryName), ['russia', 'russian federation', 'india', 'china', 'ecuador'], true)) {
                    $counts['excluded_country']++;
                    continue;
                }
                if ($iso === '') {
                    $counts['invalid']++;
                    continue;
                }

                $item = $this->importer->normalizeEmailAlert($row, $iso);
                if ($item['title'] === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $item['publication_date'])
                    || ! filter_var($item['source_url'], FILTER_VALIDATE_URL)
                    || ! in_array(parse_url($item['source_url'], PHP_URL_SCHEME), ['http', 'https'], true)) {
                    $counts['invalid']++;
                    continue;
                }
                $alreadySeen = DB::table('tenders_on_time_reviewed_ids')
                    ->where('workspace_id', $workspaceId)->where('user_id', $userId)->where('external_id', $id)->exists();
                $alreadyStored = CountryUpdate::query()
                    ->where(fn ($query) => $query->where('source_url', $item['source_url'])
                        ->orWhere(fn ($query) => $query->where('source_name', 'like', '%TendersOnTime%')
                            ->where('summary', 'like', '%"external_id":"' . $id . '"%')))
                    ->exists();
                if ($alreadySeen || $alreadyStored) {
                    $counts['already_reviewed']++;
                    continue;
                }
                $items[] = $item;
            }
        }

        return ['items' => $items, 'counts' => $counts];
    }

    public function markReviewed(array $items, int $userId): void
    {
        $workspaceId = WorkspaceContext::currentWorkspaceId();
        $rows = collect($items)->pluck('external_id')->filter()->unique()->map(fn ($id) => [
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'external_id' => (string) $id,
            'reviewed_at' => now(),
        ])->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tenders_on_time_reviewed_ids')->insertOrIgnore($chunk);
        }
    }
}
