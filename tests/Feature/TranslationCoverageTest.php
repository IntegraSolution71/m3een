<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every string the React pages pass to t() must have an Arabic version, so an
 * Arabic academy never shows an English sentence in the middle of a page.
 * Brand names (Paymob, Fawry, Stripe, PayPal) are not passed through t() as
 * literals and keep their own spelling.
 */
class TranslationCoverageTest extends TestCase
{
    public function test_every_interface_string_has_an_arabic_translation(): void
    {
        /** @var array<string, string> $arabic */
        $arabic = json_decode((string) file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];
        $seen = 0;

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js')));

        foreach ($files as $file) {
            if (! preg_match('/\.tsx?$/', $file->getFilename())) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            preg_match_all("/\\bt\\(\\s*'((?:\\\\.|[^'\\\\])*)'/s", $source, $matches);

            foreach ($matches[1] as $literal) {
                $seen++;
                $key = strtr($literal, ["\\'" => "'", '\\n' => "\n", '\\\\' => '\\']);

                if (! array_key_exists($key, $arabic)) {
                    $missing[$key] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        $this->assertGreaterThan(1000, $seen, 'The scan should find the interface strings');
        $this->assertSame([], $missing, 'Strings without an Arabic translation in lang/ar.json');
    }

    public function test_payment_method_names_are_translated(): void
    {
        $arabic = json_decode((string) file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('Transfer (InstaPay, wallet, bank)', $arabic);
        $this->assertArrayHasKey('Choose a file', $arabic);
        $this->assertArrayHasKey('No file chosen', $arabic);
    }
}
