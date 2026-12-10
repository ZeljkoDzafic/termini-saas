<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Seo\OgImage;
use Tests\TestCase;

final class OgImageTest extends TestCase
{
    public function test_falls_back_to_the_default_image_and_uses_a_localised_one_only_when_the_file_exists(): void
    {
        $default = url('/images/og-nadjitermin.png');
        $this->assertSame($default, OgImage::url('bs'));
        $this->assertSame($default, OgImage::url('../../etc/passwd'));

        $localised = public_path('images/og-nadjitermin-en.png');
        file_put_contents($localised, 'x');

        try {
            $this->assertSame(url('/images/og-nadjitermin-en.png'), OgImage::url('en'));
            $this->assertSame($default, OgImage::url('hr'));
        } finally {
            unlink($localised);
        }
    }
}
