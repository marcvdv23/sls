<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class TendersOnTimeDocument extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'tenders_on_time_shortlist_id', 'source_document_id', 'market_organization_id'];

    public function sourceDocument()
    {
        return $this->belongsTo(SourceDocument::class);
    }

    public function organization()
    {
        return $this->belongsTo(MarketOrganization::class, 'market_organization_id');
    }
}
