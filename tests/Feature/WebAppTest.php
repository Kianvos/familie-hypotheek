<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebAppTest extends TestCase
{
    public function test_home_screen_launch_uses_a_standalone_manifest_and_square_icons(): void
    {
        $this->withoutVite()->get('/')->assertOk()
            ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('name="apple-mobile-web-app-title" content="Familiehypotheek"', false)
            ->assertSee('rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png"', false);

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Familiehypotheek', $manifest['name']);
        $this->assertSame('Familiehypotheek', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame(['192x192', '512x512'], array_column($manifest['icons'], 'sizes'));
        foreach ([...$manifest['icons'], ['src' => '/apple-touch-icon.png', 'sizes' => '180x180']] as $icon) {
            [$width, $height, $type] = getimagesize(public_path($icon['src']));
            $this->assertSame(IMAGETYPE_PNG, $type);
            $this->assertSame($icon['sizes'], $width.'x'.$height);
        }
    }
}
