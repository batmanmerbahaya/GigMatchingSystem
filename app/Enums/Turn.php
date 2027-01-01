<?php

namespace App\Enums;

/**
 * Where a job stands for the person looking at it. App\Support\NextStep
 * decides which one it is.
 */
enum Turn
{
    /** Open, and nobody has applied. */
    case NoApplicants;

    /** Applied, and the Contract Entity has not decided. */
    case Decision;

    /** The end date passed with nobody accepted. The closing task closes the job. */
    case EndDatePassed;

    /** Accepted, before the start date. */
    case NotStarted;

    /** Accepted and started, and this person has nothing to answer. */
    case InProgress;

    /** The other party clicked Finish job. */
    case Respond;

    /** This person clicked Finish job. */
    case AwaitingResponse;

    /** The Contract Entity answered Not finished. Only for the Gig Worker. */
    case NotFinished;

    case Completed;

    /** Withdrawn, rejected, cancelled or closed. */
    case Ended;
}
