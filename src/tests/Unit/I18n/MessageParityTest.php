<?php

declare(strict_types=1);

namespace Tests\Unit\I18n;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The lang catalogs guard themselves: ru/kk/en must ship the same files, the
 * same keys and the same placeholders. A missing key only surfaces at runtime
 * as the raw `__('messages...')` key, so the test fails the build instead.
 */
final class MessageParityTest extends TestCase
{
    /** @var list<string> */
    private const LOCALES = ['ru', 'kk', 'en'];

    /**
     * @return array<string, array{0: string}>
     */
    public static function catalogFiles(): array
    {
        $cases = [];

        foreach (glob(self::langDirectory('ru').'/*.php') ?: [] as $path) {
            $name = basename($path);
            $cases[$name] = [$name];
        }

        return $cases;
    }

    #[DataProvider('catalogFiles')]
    public function test_every_locale_has_the_catalog_file(string $file): void
    {
        foreach (self::LOCALES as $locale) {
            $this->assertFileExists(self::langDirectory($locale)."/{$file}");
        }
    }

    public function test_locale_directories_have_the_same_files(): void
    {
        $expected = array_keys(self::catalogFiles());

        foreach (self::LOCALES as $locale) {
            $actual = [];

            foreach (glob(self::langDirectory($locale).'/*.php') ?: [] as $path) {
                $actual[] = basename($path);
            }

            sort($actual);
            $sorted = $expected;
            sort($sorted);

            $this->assertSame($sorted, $actual, "Catalog files differ in {$locale}");
        }
    }

    #[DataProvider('catalogFiles')]
    public function test_catalog_has_the_same_keys_in_all_locales(string $file): void
    {
        $flat = [];

        foreach (self::LOCALES as $locale) {
            $flat[$locale] = $this->flatten($this->catalog($locale, $file));
        }

        $keys = array_keys($flat['ru']);

        foreach (self::LOCALES as $locale) {
            $this->assertSame(
                [],
                array_values(array_diff($keys, array_keys($flat[$locale]))),
                "{$file}: missing keys in {$locale}",
            );
            $this->assertSame(
                [],
                array_values(array_diff(array_keys($flat[$locale]), $keys)),
                "{$file}: extra keys in {$locale}",
            );
        }
    }

    #[DataProvider('catalogFiles')]
    public function test_catalog_values_are_non_empty_strings(string $file): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->flatten($this->catalog($locale, $file)) as $key => $value) {
                $this->assertIsString($value, "{$file}: {$locale}.{$key} is not a string");
                $this->assertNotSame('', trim($value), "{$file}: {$locale}.{$key} is empty");
            }
        }
    }

    #[DataProvider('catalogFiles')]
    public function test_catalog_placeholders_match_across_locales(string $file): void
    {
        $russian = $this->flatten($this->catalog('ru', $file));

        foreach (self::LOCALES as $locale) {
            $localized = $this->flatten($this->catalog($locale, $file));

            foreach ($russian as $key => $message) {
                $this->assertSame(
                    $this->placeholders((string) $message),
                    $this->placeholders((string) ($localized[$key] ?? '')),
                    "{$file}: placeholders differ for {$key} in {$locale}",
                );
            }
        }
    }

    public function test_message_keys_are_used_and_defined(): void
    {
        $defined = array_map(
            static fn (string $key): string => 'messages.'.$key,
            array_keys($this->flatten($this->catalog('ru', 'messages.php'))),
        );
        $used = [];

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/app', FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('/__\(\s*[\'"](messages\.[a-z0-9_.]+)[\'"]/', $source, $matches);

            foreach ($matches[1] as $key) {
                $used[$key] = true;
            }
        }

        $keys = array_keys($used);
        sort($keys);
        $sorted = $defined;
        sort($sorted);

        $this->assertSame([], array_values(array_diff($keys, $defined)), 'Undefined message keys are used');
        $this->assertSame([], array_values(array_diff($sorted, $keys)), 'Message keys are not used');
    }

    private static function langDirectory(string $locale): string
    {
        // Static data providers run before the application is booted.
        return dirname(__DIR__, 3)."/lang/{$locale}";
    }

    /**
     * @return array<string, mixed>
     */
    private function catalog(string $locale, string $file): array
    {
        /** @var array<string, mixed> $catalog */
        $catalog = require self::langDirectory($locale)."/{$file}";

        return $catalog;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function flatten(array $values, string $prefix = '', array &$flat = []): array
    {
        foreach ($values as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (is_array($value)) {
                $this->flatten($value, $name, $flat);
            } else {
                $flat[$name] = $value;
            }
        }

        return $flat;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $message): array
    {
        preg_match_all('/:\w+/', $message, $matches);

        $found = array_values(array_unique($matches[0]));
        sort($found);

        return $found;
    }
}
