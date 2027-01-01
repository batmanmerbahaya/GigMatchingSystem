<?php

namespace App\Models;

use App\Enums\Reason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NOT_FINISHED_ANSWER. The Contract Entity's answer Not finished to a Finish
 * job click: a reason and an optional note. Never edited or deleted, so there
 * is no updated_at. The writer is always the owner of the job.
 */
#[Fillable(['reason', 'note'])]
class NotFinishedAnswer extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reason' => Reason::class];
    }

    /**
     * The reason in words. Null for Other, because the note is then the reason.
     */
    public function reasonText(): ?string
    {
        return $this->reason === Reason::Other ? null : $this->reason->text();
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
