<?php

namespace App\Models;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\SubmissionStatus;
use Carbon\CarbonInterface;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * APPLICATION. The accepted application acts as the contract between the
 * Gig Worker (user_id) and the Contract Entity who owns the job.
 */
#[Fillable(['message'])]
#[WithoutTimestamps]
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => ApplicationStage::class,
            'approval_method' => ApprovalMethod::class,
            'applied_at' => 'datetime',
            'accepted_at' => 'datetime',
            'worker_finished_at' => 'datetime',
            'employer_finished_at' => 'datetime',
            'finish_reminded_at' => 'datetime',
            'completed_at' => 'datetime',
            'ended_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /**
     * The Gig Worker who applied.
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Move to a new stage and record its timestamp.
     */
    public function moveTo(ApplicationStage $stage): void
    {
        $this->stage = $stage;
        $this->setAttribute($stage->timestampColumn(), now());
        $this->save();
    }

    public function isAt(ApplicationStage ...$stages): bool
    {
        return in_array($this->stage, $stages, true);
    }

    /**
     * Accepted or later: phones revealed, work and comments visible.
     */
    public function isContract(): bool
    {
        return $this->isAt(...ApplicationStage::contractStages());
    }

    /**
     * The Contract Entity cancelled the job after accepting this Gig Worker,
     * instead of closing it before anyone was accepted.
     */
    public function wasCancelledAfterAcceptance(): bool
    {
        return $this->isAt(ApplicationStage::Cancelled) && $this->accepted_at !== null;
    }

    /**
     * The comment thread is open until the job is Completed.
     */
    public function threadIsOpen(): bool
    {
        return $this->isAt(ApplicationStage::Accepted);
    }

    /**
     * When this party clicked Finish job, or null. Not finished takes the Gig
     * Worker's click away again.
     */
    public function finishedAt(User $user): ?CarbonInterface
    {
        return $user->id === $this->user_id ? $this->worker_finished_at : $this->employer_finished_at;
    }

    /**
     * The other party has clicked Finish job and this one has not responded.
     */
    public function awaitsResponseFrom(User $user): bool
    {
        return $this->isAt(ApplicationStage::Accepted)
            && $this->finishedAt($user) === null
            && $this->finishedAt($this->otherParty($user)) !== null;
    }

    /**
     * The party has clicked Finish job and the other has not responded.
     */
    public function awaitsOtherParty(User $user): bool
    {
        return $this->isAt(ApplicationStage::Accepted) && $this->finishedAt($user) !== null;
    }

    /**
     * The last answer was Not finished and the Gig Worker has not clicked
     * Finish job again. Needs the submissions, newest first.
     */
    public function wasNotFinished(): bool
    {
        return $this->isAt(ApplicationStage::Accepted)
            && $this->submissions->first()?->status === SubmissionStatus::ChangesRequested;
    }

    /**
     * When the job is Completed automatically because only one party clicked
     * Finish job. Null while nobody has. The days are counted from the click,
     * or from the end date if the click was earlier.
     */
    public function autoCompletesAt(): ?CarbonInterface
    {
        $clicked = $this->worker_finished_at ?? $this->employer_finished_at;

        if ($clicked === null || ! $this->isAt(ApplicationStage::Accepted)) {
            return null;
        }

        return $clicked->max($this->job->end_date)->copy()->addDays((int) config('gigs.auto_complete_days'));
    }

    /**
     * Scope: jobs where one party clicked Finish job and has now waited at
     * least this many days, counted like autoCompletesAt().
     */
    public function scopeUnansweredFor(Builder $query, int $days): Builder
    {
        $since = now()->subDays($days);

        return $query->where('stage', ApplicationStage::Accepted->value)
            ->where(fn (Builder $clicked) => $clicked
                ->where('worker_finished_at', '<=', $since)
                ->orWhere('employer_finished_at', '<=', $since))
            ->whereHas('job', fn (Builder $job) => $job->whereDate('end_date', '<=', $since));
    }

    public function isParty(User $user): bool
    {
        return $user->id === $this->user_id || $user->id === $this->job->user_id;
    }

    /**
     * The other party of the job, seen from the given user.
     */
    public function otherParty(User $user): User
    {
        return $user->id === $this->user_id ? $this->job->employer : $this->worker;
    }
}
