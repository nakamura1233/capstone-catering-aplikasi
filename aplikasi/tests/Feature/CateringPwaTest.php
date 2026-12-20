<?php

namespace Tests\Feature;

use Tests\TestCase;

class CateringPwaTest extends TestCase
{
    public function test_catering_login_links_to_pwa_metadata_and_registration(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('rel="manifest"', false)->assertSee('/manifest.webmanifest')
            ->assertSee('/pwa/register.js')->assertSee('name="theme-color"', false)->assertSee('rel="apple-touch-icon"', false);
    }

    public function test_manifest_points_to_login_and_describes_real_install_icons(): void
    {
        $this->assertFileExists(public_path('manifest.webmanifest'));
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('id', $manifest['lang']);
        $this->assertSame('./masuk', $manifest['start_url']);
        $this->assertSame('./', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);

        $sizes = [];
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path($icon['src']));
            [$width, $height, $type] = getimagesize(public_path($icon['src']));
            $this->assertSame("{$width}x{$height}", $icon['sizes']);
            $this->assertSame(IMAGETYPE_PNG, $type);
            $sizes[] = $icon['sizes'];
        }
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
    }
}
