<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineReviewTrackingDay extends Model
{
    protected $fillable = ['online_review_tracking_id', 'report_date', 'reviews_added'];

    protected function casts(): array
    {
        return ['report_date' => 'date', 'reviews_added' => 'integer'];
    }

    public function tracking(): BelongsTo
    {
        return $this->belongsTo(OnlineReviewTracking::class, 'online_review_tracking_id');
    }
}
