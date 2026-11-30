<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleAnalyticsProperty extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['last_checked_at' => 'datetime']; }
    public function account() { return $this->belongsTo(GoogleAnalyticsAccount::class, 'google_analytics_account_id'); }
    public function project() { return $this->belongsTo(Project::class); }
}
