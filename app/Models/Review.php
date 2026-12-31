<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['rating', 'review_text'])]
class Review extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    /**
     * Scope: reviews that everyone may read. Same rule as
     * Application::reviewsAreVisible(): the other party has written one too, or
     * enough days have passed.
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where(fn (Builder $either) => $either
            ->where('reviews.created_at', '<=', now()->subDays((int) config('gigs.review_hidden_days')))
            ->orWhereExists(fn ($other) => $other->selectRaw('1')
                ->from('reviews as others')
                ->whereColumn('others.application_id', 'reviews.application_id')
                ->whereColumn('others.id', '!=', 'reviews.id')));
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviewee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_id');
    }
}
