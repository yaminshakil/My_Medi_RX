<?php

namespace Tests;

use App\Http\Middleware\EnsureDoctorIsApproved;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Most tests use a doctor without going through the approval first.
     * DoctorVerificationTest switches the check back on.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureDoctorIsApproved::class);
    }
}
