<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CampaignOrganizationReview extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id'];

    protected $casts = [
        'candidate_ids' => 'array',
        'candidate_evidence' => 'array',
        'rejected_ids' => 'array',
        'head_checked_at' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function matchedOrganization()
    {
        return $this->belongsTo(MarketOrganization::class, 'matched_organization_id');
    }
}
