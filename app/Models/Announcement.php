<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'audience', 'published_at', 'expires_at', 'created_by'];

    protected $casts = ['published_at' => 'datetime', 'expires_at' => 'datetime'];

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $audiences = $user->isStudent() ? ['all', 'students'] : ['all', 'staff'];

        return $q->whereIn('audience', $audiences)
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
