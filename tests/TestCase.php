<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Presentación: no confundir la indentación del HTML con cambios de contenido.
        TestResponse::macro('assertSeeFormatted', function ($values, bool $escape = true) {
            foreach ((array) $values as $value) {
                Assert::assertStringContainsString(
                    TestCase::normalizeMarkup($escape ? e($value) : $value),
                    TestCase::normalizeMarkup($this->getContent()),
                );
            }

            return $this;
        });

        TestResponse::macro('assertDontSeeFormatted', function ($values, bool $escape = true) {
            foreach ((array) $values as $value) {
                Assert::assertStringNotContainsString(
                    TestCase::normalizeMarkup($escape ? e($value) : $value),
                    TestCase::normalizeMarkup($this->getContent()),
                );
            }

            return $this;
        });
    }

    /** Normaliza únicamente espacios de presentación; conserva texto, atributos y valores. */
    public static function normalizeMarkup(string $markup): string
    {
        $markup = preg_replace('/\s+/u', ' ', $markup);
        $markup = preg_replace('/\s+(\/?>)/u', '$1', $markup);

        return trim(preg_replace('/>\s+</u', '><', $markup));
    }
}
