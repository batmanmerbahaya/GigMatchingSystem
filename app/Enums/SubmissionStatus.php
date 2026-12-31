<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * What became of a Gig Worker's Finish job click: no response yet, the job
 * was Completed, or the Contract Entity answered Not finished.
 */
enum SubmissionStatus: string
{
    use HasValues;

    case Pending = 'pending';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting response',
            self::Approved => 'Finished',
            self::ChangesRequested => 'Not finished',
        };
    }
}
