<?php

namespace App\Services;

use App\Models\MarketOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MarketOrganizationMergeService
{
    private const REFERENCES = [
        'country_update_organizations' => 'market_organization_id',
        'directory_image_entries' => 'market_organization_id',
        'market_crawler_runs' => 'market_organization_id',
        'market_organization_activities' => 'market_organization_id',
        'market_organization_communications' => 'market_organization_id',
        'market_organization_contacts' => 'market_organization_id',
        'market_organization_merges' => 'target_organization_id',
        'market_organization_priority_opportunity' => 'market_organization_id',
        'market_organization_tasks' => 'market_organization_id',
        'priority_opportunities' => 'primary_organization_id',
        'social_security_admin_candidates' => 'market_organization_id',
        'tender_awarded_companies' => 'market_organization_id',
        'tenders_on_time_documents' => 'market_organization_id',
        'campaign_organization_reviews' => 'matched_organization_id',
        'sls_tasks' => 'market_organization_id',
    ];

    public function merge(MarketOrganization $target, MarketOrganization $source, ?int $userId): void
    {
        if ($target->id === $source->id) {
            throw ValidationException::withMessages(['merge' => 'Choose two different SLS records.']);
        }

        DB::transaction(function () use ($target, $source, $userId) {
            $locked = MarketOrganization::query()->whereIn('id', [$target->id, $source->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $locked->get($target->id);
            $source = $locked->get($source->id);
            if (! $target || ! $source || $target->workspace_id !== $source->workspace_id
                || $target->country_iso !== $source->country_iso
                || $target->organization_subcategory !== $source->organization_subcategory
                || $target->product_id !== $source->product_id) {
                throw ValidationException::withMessages(['merge' => 'Records must share a workspace, country, product, and category. Link the campaign row instead if these are distinct source slots.']);
            }
            $sameName = CampaignOrganizationMatcher::normalize($target->name) === CampaignOrganizationMatcher::normalize($source->name);
            $sameDomain = filled($target->website_domain) && $target->website_domain === $source->website_domain;
            if (! $sameName && ! $sameDomain) {
                throw ValidationException::withMessages(['merge' => 'Names or website domains must agree before these SLS records can be combined.']);
            }
            foreach (['website_url', 'procurement_page_url', 'leadership_page_url', 'hr_page_url', 'it_page_url', 'news_page_url'] as $field) {
                if (filled($target->$field) && filled($source->$field) && trim($target->$field) !== trim($source->$field)) {
                    throw ValidationException::withMessages(['merge' => 'Conflicting ' . str_replace('_', ' ', $field) . ' values need manual review first.']);
                }
            }
            if (filled($target->organization_phone) && filled($source->organization_phone)
                && trim($target->organization_phone) !== trim($source->organization_phone)) {
                throw ValidationException::withMessages(['merge' => 'Conflicting phone numbers need manual review first.']);
            }
            $this->assertKnownReferences();
            $snapshot = $source->toArray();
            $fill = [];
            foreach (['website_url', 'website_domain', 'organization_phone', 'procurement_page_url', 'leadership_page_url', 'hr_page_url', 'it_page_url', 'news_page_url'] as $field) {
                if (blank($target->$field) && filled($source->$field)) {
                    $fill[$field] = $source->$field;
                }
            }
            if (filled($source->notes) && trim((string) $source->notes) !== trim((string) $target->notes)) {
                $fill['notes'] = trim((string) $target->notes . "\n\nMerged from SLS #{$source->id}:\n" . $source->notes);
            }
            if ($fill) {
                $target->update($fill);
            }

            $moved = [];
            foreach (self::REFERENCES as $table => $column) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $rows = DB::table($table)->where($column, $source->id);
                $moved[$table] = (clone $rows)->count();
                if ($table === 'country_update_organizations') {
                    $existing = DB::table($table)->where($column, $target->id)->pluck('context', 'country_update_id');
                    foreach ((clone $rows)->whereIn('country_update_id', $existing->keys())->get() as $overlap) {
                        if ($existing[$overlap->country_update_id] !== $overlap->context) {
                            throw ValidationException::withMessages(['merge' => 'The records have different roles on the same country update.']);
                        }
                        DB::table($table)->where('id', $overlap->id)->delete();
                    }
                }
                if ($table === 'market_organization_priority_opportunity') {
                    $existing = DB::table($table)->where($column, $target->id)->pluck('relationship_type', 'priority_opportunity_id');
                    foreach ((clone $rows)->whereIn('priority_opportunity_id', $existing->keys())->get() as $overlap) {
                        if ($existing[$overlap->priority_opportunity_id] !== $overlap->relationship_type) {
                            throw ValidationException::withMessages(['merge' => 'The records have different roles on the same opportunity.']);
                        }
                        DB::table($table)->where('id', $overlap->id)->delete();
                    }
                }
                DB::table($table)->where($column, $source->id)->update([$column => $target->id]);
            }
            DB::table('market_organization_merges')->insert([
                'workspace_id' => $target->workspace_id,
                'source_organization_id' => $source->id,
                'target_organization_id' => $target->id,
                'reviewed_by' => $userId,
                'source_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'moved_counts' => json_encode($moved),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $source->delete();
        });
    }

    private function assertKnownReferences(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $actual = DB::select('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?', ['market_organizations']);
        foreach ($actual as $reference) {
            if ((self::REFERENCES[$reference->TABLE_NAME] ?? null) !== $reference->COLUMN_NAME) {
                throw ValidationException::withMessages(['merge' => 'A new SLS organization link needs review before records can be merged.']);
            }
        }
    }
}
