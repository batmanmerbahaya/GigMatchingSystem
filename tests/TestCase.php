<?php

namespace Tests;

use App\Models\Job;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * The details of a job as the side panel of Find Jobs asks for them.
     */
    protected function openPanel(Job $job): TestResponse
    {
        return $this->get(route('worker.jobs.show', $job), ['X-Requested-With' => 'XMLHttpRequest']);
    }
}
