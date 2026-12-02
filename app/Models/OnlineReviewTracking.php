<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnlineReviewTracking extends Model
{
    protected $fillable = ['project_id', 'account_type', 'initial_total_reviews'];

    protected function casts(): array
    {
        return ['initial_total_reviews' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(OnlineReviewTrackingDay::class);
    }
}
