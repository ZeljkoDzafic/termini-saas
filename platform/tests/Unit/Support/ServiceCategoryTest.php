<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Catalog\ServiceCategory;
use Tests\TestCase;

final class ServiceCategoryTest extends TestCase
{
    public function test_known_code_is_translated_in_every_locale(): void
    {
        foreach (['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'] as $locale) {
            foreach (ServiceCategory::CODES as $code) {
                $label = ServiceCategory::label($code, $locale);
                $this->assertNotSame('ui.service_category_'.$code, $label, "{$locale} {$code}");
                $this->assertSame($code, ServiceCategory::codeFor($label), "{$locale} {$code}");
            }
        }

        $this->assertSame('Oralna hirurgija', ServiceCategory::label('surgery', 'bs'));
    }

    public function test_free_text_and_empty_are_kept(): void
    {
        $this->assertSame('Izbjeljivanje', ServiceCategory::label('Izbjeljivanje', 'bs'));
        $this->assertSame('Izbjeljivanje', ServiceCategory::codeFor(' Izbjeljivanje '));
        $this->assertNull(ServiceCategory::label('', 'bs'));
        $this->assertNull(ServiceCategory::codeFor(null));
    }
}
