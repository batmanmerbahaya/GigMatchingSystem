<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ApplicationStage;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * USER. Column mapping to the ERD: id = user_id, name = full_name,
 * password = password_hash.
 *
 * 'role' is only written from validated registration data. account_status
 * and deleted_at are never mass assignable.
 */
#[Fillable(['name', 'email', 'password', 'phone_number', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deleted_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'account_status' => AccountStatus::class,
        ];
    }

    public function isGigWorker(): bool
    {
        return $this->role === UserRole::GigWorker;
    }

    public function isContractEntity(): bool
    {
        return $this->role === UserRole::ContractEntity;
    }

    /**
     * The page this user starts on: Find Jobs for a Gig Worker, My Postings for a Contract Entity.
     */
    public function homeUrl(): string
    {
        return route($this->isContractEntity() ? 'employer.jobs.index' : 'worker.jobs.index');
    }

    public function isDeleted(): bool
    {
        return $this->account_status === AccountStatus::Deleted;
    }

    public function gigWorker(): HasOne
    {
        return $this->hasOne(GigWorker::class, 'user_id');
    }

    public function contractEntity(): HasOne
    {
        return $this->hasOne(ContractEntity::class, 'user_id');
    }

    /**
     * Jobs posted by this Contract Entity.
     */
    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class, 'user_id');
    }

    /**
     * Applications made by this Gig Worker.
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'user_id');
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_id');
    }

    /**
     * Name shown to other users: the organisation name for a business,
     * otherwise the person's name.
     */
    public function displayName(): string
    {
        if ($this->isContractEntity() && filled($this->contractEntity?->organisation_name)) {
            return $this->contractEntity->organisation_name;
        }

        return $this->name;
    }

    /**
     * The average rating and the number of reviews others can read, calculated
     * when needed. The average is null before enough ratings. Reviews of
     * cancelled jobs can be read, but their stars are not in the average.
     *
     * @return array{average: ?float, count: int}
     */
    public function reviewSummary(): array
    {
        $completed = ApplicationStage::Completed->value;

        $row = $this->reviewsReceived()->visible()
            ->join('applications', 'applications.id', '=', 'reviews.application_id')
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(case when applications.stage = ? then 1 end) as rated', [$completed])
            ->selectRaw('avg(case when applications.stage = ? then reviews.rating end) as average', [$completed])
            ->first();

        return [
            'average' => $row->rated >= config('gigs.review_min_ratings') ? round((float) $row->average, 1) : null,
            'count' => (int) $row->total,
        ];
    }

    /**
     * True while the user has accepted work that is not yet Completed.
     * This blocks account deletion (spec section 10).
     */
    public function hasUnfinishedWork(): bool
    {
        return $this->applicationsAsParty()
            ->whereIn('stage', ApplicationStage::unfinishedStages())
            ->exists();
    }

    /**
     * Applications where this user is one of the two parties.
     */
    public function applicationsAsParty(): Builder
    {
        if ($this->isGigWorker()) {
            return Application::query()->where('user_id', $this->id);
        }

        return Application::query()->whereHas('job', fn ($query) => $query->where('user_id', $this->id));
    }

    /**
     * Deleted accounts have a placeholder address, so mail is never sent.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->isDeleted() ? null : $this->email;
    }

    /**
     * Remove everything personal but keep the row, so the other party keeps
     * their records (UC20, spec section 10). JobTracker::deleteAccount calls
     * this after closing the user's jobs and applications.
     */
    public function anonymise(): void
    {
        $oldEmail = $this->email;

        $this->forceFill([
            'name' => 'Deleted account',
            'email' => 'deleted-'.$this->id.'-'.Str::lower(Str::random(10)).'@deleted.invalid',
            'password' => null,
            'phone_number' => null,
            'email_verified_at' => null,
            'remember_token' => null,
            'account_status' => AccountStatus::Deleted,
            'deleted_at' => now(),
        ])->save();

        $this->gigWorker()->update(['bio' => null]);
        $this->contractEntity()->update(['organisation_name' => null]);

        DB::table('sessions')->where('user_id', $this->id)->delete();
        DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
    }
}
