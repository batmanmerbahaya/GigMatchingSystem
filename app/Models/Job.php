<?php

namespace App\Models;

use App\Enums\ApplicationStage;
use App\Enums\JobCategory;
use App\Enums\JobStatus;
use App\Enums\PayType;
use App\Enums\Reason;
use Database\Factories\JobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * JOB. user_id is the Contract Entity who posted it. user_id and status
 * are deliberately not fillable: only authorised controller code sets them.
 */
#[Fillable([
    'title',
    'description',
    'category',
    'location_id',
    'pay_rate',
    'pay_type',
    'start_date',
    'end_date',
])]
class Job extends Model
{
    /** @use HasFactory<JobFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => JobCategory::class,
            'pay_type' => PayType::class,
            'status' => JobStatus::class,
            'close_reason' => Reason::class,
            'pay_rate' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * The Contract Entity who posted the job.
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * The accepted application, which acts as the contract.
     */
    public function contract(): HasOne
    {
        return $this->hasOne(Application::class)
            ->whereIn('stage', ApplicationStage::contractStages());
    }

    /**
     * The Gig Worker who was accepted before the job was cancelled.
     */
    public function cancelledContract(): HasOne
    {
        return $this->hasOne(Application::class)
            ->where('stage', ApplicationStage::Cancelled->value)
            ->whereNotNull('accepted_at');
    }

    /**
     * Scope: jobs that appear in search. Jobs in progress and closed jobs never do, and
     * neither does a job past its end date, even before gigs:close-ended closes it.
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', JobStatus::Open->value)
            ->whereDate('end_date', '>=', today());
    }

    /**
     * Scope: adds waiting_count, the number of applications still at Applied.
     */
    public function scopeWithWaitingCount(Builder $query): Builder
    {
        return $query->withCount(['applications as waiting_count' => fn (Builder $applications) => $applications
            ->where('stage', ApplicationStage::Applied->value)]);
    }

    /**
     * Scope: jobs that need their owner first. A Finish job request that awaits
     * the owner's response comes before applicants who await a decision, the
     * same order as the green stub (UpNext). The rules match NextStep::forPosting.
     */
    public function scopeNeedsOwnerFirst(Builder $query): Builder
    {
        return $query
            ->withExists([
                'applications as needs_response' => fn (Builder $applications) => $applications
                    ->where('stage', ApplicationStage::Accepted->value)
                    ->whereNotNull('worker_finished_at')
                    ->whereNull('employer_finished_at'),
                'applications as needs_decision' => fn (Builder $applications) => $applications
                    ->where('stage', ApplicationStage::Applied->value)
                    ->where('jobs.status', JobStatus::Open->value)
                    ->whereDate('jobs.end_date', '>=', today()),
            ])
            ->orderByDesc('needs_response')
            ->orderByDesc('needs_decision');
    }

    /**
     * Still takes applications: the status is open and the end date has not passed.
     */
    public function isOpen(): bool
    {
        return $this->status === JobStatus::Open && ! $this->hasEnded();
    }

    /**
     * True from 12.00 am on the start date. Finish job is available from then on.
     */
    public function hasStarted(): bool
    {
        return $this->start_date->lte(today());
    }

    /**
     * True from 12.00 am on the day after the end date.
     */
    public function hasEnded(): bool
    {
        return $this->end_date->lt(today());
    }

    /**
     * True if the two jobs share at least one day.
     */
    public function overlaps(self $other): bool
    {
        return $this->start_date->lte($other->end_date) && $other->start_date->lte($this->end_date);
    }

    public function payLabel(): string
    {
        return config('gigs.currency').' '.number_format((float) $this->pay_rate, 2).' '.$this->pay_type->suffix();
    }

    /**
     * Number of calendar days the job runs, counting both ends.
     */
    public function durationDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    /**
     * The reason the owner chose when closing the job, in words. Null if the
     * job was not closed by hand.
     */
    public function closeReasonText(): ?string
    {
        return $this->close_reason?->text($this->close_note);
    }

    public function dateRangeLabel(): string
    {
        if ($this->start_date->isSameDay($this->end_date)) {
            return $this->start_date->format('D, j M Y');
        }

        return $this->start_date->format('j M').' to '.$this->end_date->format('j M Y');
    }

    /**
     * Close the listing, save why and cancel every application still at
     * Applied. The note is the owner's own words for Other. Pages and tasks
     * go through JobTracker, which locks the job first and sends the emails
     * afterwards.
     *
     * @return Collection<int, Application> the cancelled applications
     */
    public function closeListing(Reason $reason, ?string $note = null): Collection
    {
        $this->status = JobStatus::Closed;
        $this->close_reason = $reason;
        $this->close_note = $note;
        $this->save();

        $cancelled = $this->applications()
            ->where('stage', ApplicationStage::Applied->value)
            ->get();

        foreach ($cancelled as $application) {
            $application->setRelation('job', $this)->endAs(ApplicationStage::Cancelled, $reason->isAutomatic() ? $reason : Reason::JobClosed);
        }

        return $cancelled;
    }
}
