<?php

namespace App\Enums;

/**
 * Why an application, a job or a Finish job click was turned down. Each action
 * has its own list and the last choice is always Other, with the user's own
 * words. The causes at the end are saved by the system and never offered.
 */
enum Reason: string
{
    // Withdraw application
    case NotAvailable = 'not_available';
    case FoundAnotherJob = 'found_another_job';
    case TooFar = 'too_far';
    case AppliedByMistake = 'applied_by_mistake';

    // Reject applicant
    case ExperienceNotSuitable = 'experience_not_suitable';
    case NotEnoughInformation = 'not_enough_information';
    case NotAvailableAllDates = 'not_available_all_dates';

    // Close job and Cancel job
    case NoLongerNeeded = 'no_longer_needed';
    case FoundSomeoneElsewhere = 'found_someone_elsewhere';
    case DetailsNeedToChange = 'details_need_to_change';
    case WorkerCannotCome = 'worker_cannot_come';
    case NoReply = 'no_reply';
    case BothAgreed = 'both_agreed';

    // Not finished
    case WorkNotDone = 'work_not_done';
    case PartlyDone = 'partly_done';
    case NotAsDescribed = 'not_as_described';
    case FilesMissing = 'files_missing';

    case Other = 'other';

    // Saved by the system
    case AnotherAccepted = 'another_accepted';
    case JobClosed = 'job_closed';
    case EndDatePassed = 'end_date_passed';
    case AccountDeleted = 'account_deleted';

    public function label(): string
    {
        return match ($this) {
            self::NotAvailable => 'Not available on the dates',
            self::FoundAnotherJob => 'Found another job',
            self::TooFar => 'Location is too far',
            self::AppliedByMistake => 'Applied by mistake',
            self::ExperienceNotSuitable => 'Experience does not suit the job',
            self::NotEnoughInformation => 'Not enough information in the application',
            self::NotAvailableAllDates => 'Not available for the full dates',
            self::NoLongerNeeded => 'No longer needed',
            self::FoundSomeoneElsewhere => 'Found someone elsewhere',
            self::DetailsNeedToChange => 'Job details need to change',
            self::WorkerCannotCome => 'Gig Worker cannot come',
            self::NoReply => 'Does not reply',
            self::BothAgreed => 'Both agreed to stop',
            self::WorkNotDone => 'Work was not done',
            self::PartlyDone => 'Only part of the work was done',
            self::NotAsDescribed => 'Does not match the job description',
            self::FilesMissing => 'Files are missing or cannot be opened',
            self::Other => 'Other',
            self::AnotherAccepted => 'Another applicant was accepted',
            self::JobClosed => 'The job was closed',
            self::EndDatePassed => 'The end date passed and no applicant was accepted',
            self::AccountDeleted => 'An account was deleted',
        };
    }

    /**
     * The system saved this cause. No user chose it.
     */
    public function isAutomatic(): bool
    {
        return in_array($this, [self::AnotherAccepted, self::JobClosed, self::EndDatePassed, self::AccountDeleted], true);
    }

    /**
     * What the user chose, in words: the choice, or their own words for Other.
     * Null for a cause saved by the system.
     */
    public function text(?string $note = null): ?string
    {
        return match (true) {
            $this->isAutomatic() => null,
            $this === self::Other => filled($note) ? $note : $this->label(),
            default => $this->label(),
        };
    }

    /**
     * @return array<int, self>
     */
    public static function forWithdraw(): array
    {
        return [self::NotAvailable, self::FoundAnotherJob, self::TooFar, self::AppliedByMistake, self::Other];
    }

    /**
     * @return array<int, self>
     */
    public static function forReject(): array
    {
        return [self::ExperienceNotSuitable, self::NotEnoughInformation, self::NotAvailableAllDates, self::Other];
    }

    /**
     * @return array<int, self>
     */
    public static function forClose(): array
    {
        return [self::NoLongerNeeded, self::FoundSomeoneElsewhere, self::DetailsNeedToChange, self::Other];
    }

    /**
     * @return array<int, self>
     */
    public static function forCancel(): array
    {
        return [self::WorkerCannotCome, self::NoReply, self::BothAgreed, self::NoLongerNeeded, self::Other];
    }

    /**
     * @return array<int, self>
     */
    public static function forNotFinished(): array
    {
        return [self::WorkNotDone, self::PartlyDone, self::NotAsDescribed, self::FilesMissing, self::Other];
    }
}
