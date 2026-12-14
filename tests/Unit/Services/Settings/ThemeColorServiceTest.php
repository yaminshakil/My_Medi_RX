<?php

namespace Tests\Unit\Services\Settings;

use App\Services\Settings\ThemeColorService;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ThemeColorServiceTest extends TestCase
{
    public function test_keeps_a_color_that_already_contrasts_with_white_text(): void
    {
        $this->assertSame('#1656ad', (new ThemeColorService)->readableWithWhiteText('#1656ad', '#000000'));
    }

    #[TestWith(['#4b80c7'])]
    #[TestWith(['#ffcc00'])]
    #[TestWith(['#fff'])]
    public function test_darkens_a_light_color_until_white_text_meets_the_minimum(string $color): void
    {
        $service = new ThemeColorService;

        $result = $service->readableWithWhiteText($color, '#000000');

        $this->assertGreaterThanOrEqual(
            ThemeColorService::MINIMUM_TEXT_CONTRAST,
            $service->contrastWithWhite(sscanf($result, '#%02x%02x%02x')),
        );
    }

    #[TestWith([null])]
    #[TestWith(['not-a-color'])]
    #[TestWith(['#12345'])]
    public function test_falls_back_when_the_setting_is_missing_or_invalid(?string $color): void
    {
        $this->assertSame('#1656ad', (new ThemeColorService)->readableWithWhiteText($color, '#1656ad'));
    }
}
