<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_opens_in_bulgarian_whatever_the_browser_prefers(): void
    {
        $this->get('/', ['Accept-Language' => 'en-US,en;q=0.9'])->assertRedirect('/bg');
        $this->get('/', ['Accept-Language' => 'fr'])->assertRedirect('/bg');
        $this->get('/')->assertRedirect('/bg');
    }

    public function test_locale_prefix_sets_the_application_locale(): void
    {
        $this->get('/en')->assertOk();
        $this->assertSame('en', app()->getLocale());

        $this->get('/bg')->assertOk();
        $this->assertSame('bg', app()->getLocale());
    }

    public function test_unsupported_locale_falls_through_to_the_default_home(): void
    {
        $this->get('/fr/login')->assertRedirect('/bg');
    }
}
