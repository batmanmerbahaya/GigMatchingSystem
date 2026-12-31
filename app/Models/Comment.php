<?php

namespace App\Models;

use App\Enums\Reason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * COMMENT. The Contract Entity's answer Not finished: a return_reason and an
 * optional note. Never edited or deleted, so there is no updated_at. Comments
 * without a return_reason are from the old comment box and are not shown.
 */
#[Fillable(['body'])]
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

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
