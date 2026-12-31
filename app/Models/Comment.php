<?php

namespace App\Models;

use App\Enums\Reason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * COMMENT. Plain text, never edited or deleted, so there is no updated_at.
 * A reply points at the comment it answers through parent_id. A comment with a
 * return_reason is the Contract Entity's answer Not finished.
 */
#[Fillable(['body', 'submission_id', 'parent_id'])]
class Comment extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['return_reason' => Reason::class];
    }

    /**
     * The reason chosen with Not finished. Null for Other, because the note
     * is then the reason.
     */
    public function returnReasonText(): ?string
    {
        return $this->return_reason === Reason::Other ? null : $this->return_reason?->text();
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The comment this one replies to, if any.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
