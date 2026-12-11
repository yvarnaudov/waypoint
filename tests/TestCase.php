<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The tests render pages but do not look at the compiled assets. Without this they need `npm run build` first
        // (`public/build` is not in git), which a fresh checkout, or CI, does not have.
        $this->withoutVite();
    }
}
