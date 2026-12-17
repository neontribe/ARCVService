<?php

namespace App\Support;

final class VoucherCode
{
    // Strict patterns, for validating form input.
    public const CODE_PATTERN = '/^[A-Z]{2,5}[0-9]{1,8}$/';
    public const DIGITS_PATTERN = '/^[0-9]{1,8}$/';

    // Loose pattern, for parsing codes that already exist.
    private const PARSE_PATTERN = '/^(?<shortcode>\D*)(?<number>\d+)$/';

    public readonly string $shortcode;
    public readonly string $digits;

    private function __construct(string $shortcode, string $digits)
    {
        $this->shortcode = $shortcode;
        $this->digits = $digits;
    }

    /**
     * Removes spaces, leaving the case alone.
     */
    public static function stripSpaces(string $raw): string
    {
        return str_replace(" ", "", $raw);
    }

    /**
     * Removes spaces and upper-cases.
     */
    public static function clean(string $raw): string
    {
        return strtoupper(self::stripSpaces($raw));
    }

    /**
     * Splits a code into its shortcode and digits; null if it doesn't end in digits.
     */
    public static function tryParse(string $raw): ?self
    {
        $matches = [];
        return preg_match(self::PARSE_PATTERN, self::stripSpaces($raw), $matches) === 1
            ? new self($matches['shortcode'], $matches['number'])
            : null;
    }

    public static function regexRule(): string
    {
        return 'regex:' . self::CODE_PATTERN;
    }

    public function number(): int
    {
        return (int)$this->digits;
    }

    public function width(): int
    {
        return strlen($this->digits);
    }

    public function __toString(): string
    {
        return $this->shortcode . $this->digits;
    }
}
