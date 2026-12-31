<?php

namespace App\Models;

use App\Enums\Reason;
use App\Enums\SubmissionStatus;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Gig Worker's Finish job click, with the optional note and files.
 */
#[Fillable(['note'])]
#[WithoutTimestamps]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'return_reason' => Reason::class,
            'submitted_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(SubmissionFile::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * The reason chosen with Not finished. Null for Other, because the
     * Contract Entity's note is then the reason.
     */
    public function returnReasonText(): ?string
    {
        return $this->return_reason === Reason::Other ? null : $this->return_reason?->text();
    }

    public function isPending(): bool
    {
        return $this->status === SubmissionStatus::Pending;
    }
}
