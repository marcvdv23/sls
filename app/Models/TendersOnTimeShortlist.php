<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class TendersOnTimeShortlist extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tenders_on_time_shortlists';

    protected $fillable = ['workspace_id', 'country_update_id', 'shortlisted_by_user_id'];

    public function countryUpdate()
    {
        return $this->belongsTo(CountryUpdate::class);
    }
}
