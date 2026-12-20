<?php

namespace App\Services;

use App\Models\CampaignOrganizationReview;
use App\Models\MarketOrganization;
use Illuminate\Validation\ValidationException;

class CampaignHeadContactService
{
    public function attach(CampaignOrganizationReview $review, MarketOrganization $organization): bool
    {
        $name = trim((string) $review->head_name);
        if ($name === '') {
            return false;
        }

        $email = trim((string) $review->head_email);
        $normalized = CampaignOrganizationMatcher::normalize($name);
        $contacts = $organization->contacts()->get();
        $byEmail = $email !== '' ? $contacts->first(fn ($contact) => strcasecmp((string) $contact->email, $email) === 0) : null;
        if ($byEmail && filled($byEmail->person_name)
            && CampaignOrganizationMatcher::normalize($byEmail->person_name) !== $normalized) {
            throw ValidationException::withMessages(['head' => 'The head email belongs to a different named contact on this organization. Review it before confirming.']);
        }
        $existing = $byEmail ?: $contacts->first(fn ($contact) => CampaignOrganizationMatcher::normalize($contact->person_name) === $normalized);
        if ($existing) {
            $fill = [];
            foreach (['person_name' => $name, 'job_title' => $review->head_title,
                'email' => $email ?: null, 'source_url' => $review->head_source_url] as $field => $value) {
                if (blank($existing->$field) && filled($value)) {
                    $fill[$field] = $value;
                }
            }
            if ($fill) {
                $existing->update($fill);
            }

            return false;
        }

        $organization->contacts()->create([
            'contact_type' => 'leadership',
            'person_name' => $name,
            'job_title' => $review->head_title,
            'email' => $email ?: null,
            'source_url' => $review->head_source_url,
            'notes' => $review->head_checked_at
                ? 'Campaign source checked ' . $review->head_checked_at->toDateString() : 'Campaign source; date not recorded',
            'verification_status' => 'manual',
            'extracted_at' => now(),
            'source_fingerprint' => hash('sha256', 'campaign-head|' . $review->workspace_id . '|' . $review->id),
        ]);

        return true;
    }
}
