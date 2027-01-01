<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Job tracker stages, spec section 4.
 *
 * Main flow: Applied, Accepted, Completed. Completed is the last step.
 * Early endings: Withdrawn, Rejected, Cancelled.
 */
enum ApplicationStage: string
{
    use HasValues;

    case Applied = 'applied';
    case Accepted = 'accepted';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Applied => 'Applied',
            self::Accepted => 'Accepted',
            self::Completed => 'Completed',
            self::Withdrawn => 'Withdrawn',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * The stages shown as steps on the job tracker, in order.
     *
     * @return array<int, self>
     */
    public static function mainFlow(): array
    {
        return [self::Applied, self::Accepted, self::Completed];
    }

    /**
     * Stages in which the accepted application acts as the contract:
     * phone numbers are revealed and files and Not finished notes are visible.
     *
     * @return array<int, self>
     */
    public static function contractStages(): array
    {
        return [self::Accepted, self::Completed];
    }

    /**
     * Stages that can still move on. The others are in History.
     *
     * @return array<int, self>
     */
    public static function activeStages(): array
    {
        return [self::Applied, self::Accepted];
    }

    /**
     * Stages that ended before the job was Completed.
     *
     * @return array<int, self>
     */
    public static function earlyEndings(): array
    {
        return [self::Withdrawn, self::Rejected, self::Cancelled];
    }

    public function isEarlyEnding(): bool
    {
        return in_array($this, self::earlyEndings(), true);
    }

    /**
     * The application column that records when this stage was reached.
     */
    public function timestampColumn(): string
    {
        return match ($this) {
            self::Applied => 'applied_at',
            self::Accepted => 'accepted_at',
            self::Completed => 'completed_at',
            self::Withdrawn, self::Rejected, self::Cancelled => 'ended_at',
        };
    }
}
