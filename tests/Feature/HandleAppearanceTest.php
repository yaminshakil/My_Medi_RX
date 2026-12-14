<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HandleAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_the_page_in_dark_mode_when_the_visitor_chose_dark(): void
    {
        $this->withUnencryptedCookie('appearance', 'dark')
            ->get('/login')
            ->assertOk()
            ->assertSee('<html lang="en" class="dark">', false);
    }

    public function test_renders_without_the_dark_class_when_the_visitor_chose_light(): void
    {
        $this->withUnencryptedCookie('appearance', 'light')
            ->get('/login')
            ->assertOk()
            ->assertDontSee('class="dark"', false)
            ->assertSee("const appearance = 'light';", false);
    }

    public function test_falls_back_to_the_system_setting_for_an_unknown_cookie_value(): void
    {
        $this->withUnencryptedCookie('appearance', '<script>')
            ->get('/login')
            ->assertOk()
            ->assertSee("const appearance = 'system';", false)
            ->assertDontSee("const appearance = '<script>'", false);
    }

    public function test_sends_admin_button_color_darkened_for_readable_white_text(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('--btn-base-color: #4576b7;', false);
    }
}
