<?php

namespace App\Support;

use App\Enums\JobCategory;
use App\Models\Job;

/**
 * Hints for Submit files.
 *
 * Submit files, Finish job and Not finished are the same for every category. Online jobs
 * (Design & Digital, Data Entry & Admin) usually have files to hand in, and
 * in-person jobs such as event crew or delivery have at most a photo.
 */
final class WorkWording
{
    private function __construct(public readonly bool $inPerson) {}

    public static function for(Job|JobCategory $jobOrCategory): self
    {
        $category = $jobOrCategory instanceof Job ? $jobOrCategory->category : $jobOrCategory;

        return new self($category->isInPerson());
    }

    public function notePlaceholder(): string
    {
        return $this->inPerson
            ? 'For example: worked from 9 AM to 6 PM at the hall and packed up the chairs before leaving.'
            : 'Describe the work and anything the Contract Entity should look at.';
    }

    public function filesLabel(): string
    {
        return $this->inPerson ? 'Photos or files' : 'Files';
    }

    /**
     * Online work normally ends with a file, so the Gig Worker is told before
     * finishing without one.
     */
    public function finishWarning(bool $hasFiles): string
    {
        return $this->inPerson || $hasFiles ? '' : 'You have not submitted any files. ';
    }

    public function filesHint(): string
    {
        return $this->inPerson ? 'Proof such as a photo of the finished work. Up to' : 'Up to';
    }
}
