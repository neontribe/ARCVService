<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Guards against reintroducing the global helpers of the retired laravel/helpers package (L13-003).
 */
class LegacyHelpersTest extends TestCase
{
    /**
     * Helpers only laravel/helpers defined; use the Arr / Str method instead.
     */
    public const LEGACY_HELPERS = [
        'array_add', 'array_collapse', 'array_divide', 'array_dot', 'array_except', 'array_flatten',
        'array_forget', 'array_get', 'array_has', 'array_only', 'array_pluck', 'array_prepend',
        'array_pull', 'array_random', 'array_set', 'array_sort', 'array_sort_recursive', 'array_where',
        'array_wrap', 'camel_case', 'ends_with', 'kebab_case', 'snake_case', 'starts_with', 'str_after',
        'str_before', 'str_finish', 'str_is', 'str_limit', 'str_plural', 'str_random',
        'str_replace_array', 'str_replace_first', 'str_replace_last', 'str_singular', 'str_slug',
        'str_start', 'studly_case', 'title_case',
    ];

    /**
     * Globals now defined natively / by symfony/polyfill-php85 with different semantics.
     */
    public const AMBIGUOUS_HELPERS = ['array_first', 'array_last'];

    public const SCANNED_DIRS = ['app', 'database', 'resources/views', 'routes', 'tests'];

    public static function findCalls(string $source, array $names): array
    {
        $pattern = '/(?<![\w$>:\\\\])(' . implode('|', array_map('preg_quote', $names)) . ')\s*\(/';
        preg_match_all($pattern, $source, $matches);
        return array_values(array_unique($matches[1]));
    }

    public function testFindCallsDetectsGlobalCallsOnly(): void
    {
        $source = '<?php $a = array_get($x, "k"); str_contains($h, "n"); Arr::get($x, "k"); $o->array_get();'
            . ' {{ str_plural("child", 2) }} \Illuminate\Support\Str::plural("x"); array_first($x);';

        $this->assertSame(['array_get', 'str_plural'], self::findCalls($source, self::LEGACY_HELPERS));
        $this->assertSame(['array_first'], self::findCalls($source, self::AMBIGUOUS_HELPERS));
    }

    public function testProjectDoesNotUseLegacyHelpers(): void
    {
        $root = dirname(__DIR__, 2);
        $failures = [];

        foreach (self::SCANNED_DIRS as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir"));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php' || $file->getRealPath() === __FILE__) {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                $path = substr($file->getPathname(), strlen($root) + 1);
                foreach (self::findCalls($source, self::LEGACY_HELPERS) as $name) {
                    $failures[] = "$path: $name() came from the retired laravel/helpers; use Arr:: / Str::";
                }
                foreach (self::findCalls($source, self::AMBIGUOUS_HELPERS) as $name) {
                    $failures[] = "$path: global $name() differs between PHP versions; use Arr::"
                        . substr($name, strlen('array_')) . '()';
                }
            }
        }

        $this->assertSame([], $failures, implode(PHP_EOL, $failures));
    }
}
