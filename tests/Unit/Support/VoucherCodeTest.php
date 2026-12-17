<?php

namespace Tests\Unit\Support;

use App\Support\VoucherCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VoucherCodeTest extends TestCase
{
    #[Test]
    public function clean_strips_spaces_and_upper_cases(): void
    {
        $this->assertSame('RAD0000001', VoucherCode::clean(' rad 0000 001 '));
        $this->assertSame('RAD0000001', VoucherCode::clean('RAD0000001'));
    }

    #[Test]
    public function strip_spaces_leaves_the_case_alone(): void
    {
        $this->assertSame('rad0000001', VoucherCode::stripSpaces('rad 0000 001'));
    }

    #[Test]
    public function it_parses_a_padded_code(): void
    {
        $code = VoucherCode::tryParse('RAD0000001');

        $this->assertSame('RAD', $code->shortcode);
        $this->assertSame('0000001', $code->digits);
        $this->assertSame(1, $code->number());
        $this->assertSame(7, $code->width());
        $this->assertSame('RAD0000001', (string)$code);
    }

    #[Test]
    public function it_parses_a_short_code(): void
    {
        $code = VoucherCode::tryParse('RAD7');

        $this->assertSame('RAD', $code->shortcode);
        $this->assertSame('7', $code->digits);
        $this->assertSame(7, $code->number());
        $this->assertSame(1, $code->width());
    }

    #[Test]
    public function it_parses_a_code_with_spaces_in(): void
    {
        $this->assertSame('TST0123456', (string)VoucherCode::tryParse('TST 0123456'));
    }

    #[Test]
    public function it_parses_prefixes_the_strict_pattern_would_reject(): void
    {
        $long = VoucherCode::tryParse('TOOLONG123');
        $this->assertSame('TOOLONG', $long->shortcode);
        $this->assertSame('123', $long->digits);

        $short = VoucherCode::tryParse('x-123');
        $this->assertSame('x-', $short->shortcode);

        $none = VoucherCode::tryParse('123');
        $this->assertSame('', $none->shortcode);
        $this->assertSame(123, $none->number());
    }

    #[Test]
    public function it_does_not_parse_codes_that_do_not_end_in_digits(): void
    {
        $this->assertNull(VoucherCode::tryParse('RAD'));
        $this->assertNull(VoucherCode::tryParse('RAD123X'));
        $this->assertNull(VoucherCode::tryParse('RAD1A23'));
        $this->assertNull(VoucherCode::tryParse(''));
    }

    #[Test]
    #[DataProvider('codePatternProvider')]
    public function code_pattern_matches_only_well_formed_codes(string $code, bool $expected): void
    {
        $this->assertSame($expected, preg_match(VoucherCode::CODE_PATTERN, $code) === 1);
    }

    public static function codePatternProvider(): array
    {
        return [
            'short code' => ['RAD7', true],
            'seven wide' => ['RAD0000001', true],
            'longest allowed' => ['RVNTX12345678', true],
            'nine digits' => ['RAD123456789', false],
            'lower case' => ['rad0000001', false],
            'trailing junk' => ['RAD0000001X', false],
            'leading junk' => [' RAD0000001', false],
            'one letter prefix' => ['R0000001', false],
            'six letter prefix' => ['RADRAD0000001', false],
            'no digits' => ['RAD', false],
        ];
    }

    #[Test]
    #[DataProvider('digitsPatternProvider')]
    public function digits_pattern_matches_one_to_eight_digits(string $digits, bool $expected): void
    {
        $this->assertSame($expected, preg_match(VoucherCode::DIGITS_PATTERN, $digits) === 1);
    }

    public static function digitsPatternProvider(): array
    {
        return [
            'zero' => ['0', true],
            'eight digits' => ['00000001', true],
            'empty' => ['', false],
            'nine digits' => ['000000001', false],
            'letters' => ['12a', false],
            'negative' => ['-1', false],
            'spaced' => ['1 2', false],
        ];
    }

    #[Test]
    public function regex_rule_wraps_the_code_pattern(): void
    {
        $this->assertSame('regex:' . VoucherCode::CODE_PATTERN, VoucherCode::regexRule());
    }
}
