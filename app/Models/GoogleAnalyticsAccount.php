<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleAnalyticsAccount extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'token_expires_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }

    public function properties() { return $this->hasMany(GoogleAnalyticsProperty::class); }
}
