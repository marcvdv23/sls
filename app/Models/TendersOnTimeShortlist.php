<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class TendersOnTimeShortlist extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tenders_on_time_shortlists';

    protected $fillable = [
        'workspace_id', 'country_update_id', 'shortlisted_by_user_id', 'raw_api_record',
        'plan_response', 'questions_deadline_at', 'response_deadline_at', 'deadline_timezone', 'purchaser_name_override',
    ];

    protected $casts = [
        'raw_api_record' => 'array',
        'plan_response' => 'boolean',
        'questions_deadline_at' => 'datetime',
        'response_deadline_at' => 'datetime',
    ];

    public function countryUpdate()
    {
        return $this->belongsTo(CountryUpdate::class);
    }

    public function documents()
    {
        return $this->hasMany(TendersOnTimeDocument::class, 'tenders_on_time_shortlist_id');
    }
}
