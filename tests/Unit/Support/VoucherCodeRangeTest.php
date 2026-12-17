<?php

namespace Tests\Unit\Support;

use App\Support\VoucherCode;
use App\Support\VoucherCodeRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VoucherCodeRangeTest extends TestCase
{
    #[Test]
    #[DataProvider('paddingProvider')]
    public function it_checks_the_end_is_padded_like_the_start(string $start, string $end, bool $expected): void
    {
        $this->assertSame($expected, VoucherCodeRange::isConsistentlyPadded($start, $end));
    }

    public static function paddingProvider(): array
    {
        return [
            'seven wide' => ['0000001', '0000500', true],
            'five wide to its last width' => ['00001', '10000', true],
            'unpadded' => ['1', '500', true],
            'rollover' => ['99990', '100010', true],
            'padded start, rolled over end' => ['00001', '100000', true],
            'single voucher' => ['12', '12', true],
            'end padded wider' => ['00001', '0000500', false],
            'end padded narrower' => ['0001', '500', false],
            'end not padded' => ['01', '5', false],
        ];
    }

    #[Test]
    #[DataProvider('codesProvider')]
    public function it_generates_codes_at_the_start_width(string $start, string $end, array $expected): void
    {
        $range = VoucherCodeRange::fromTypedDigits('TST', $start, $end);

        $this->assertSame($expected, iterator_to_array($range->codes(), false));
        $this->assertSame(count($expected), $range->count());
    }

    public static function codesProvider(): array
    {
        return [
            'seven wide' => ['0000001', '0000003', ['TST0000001', 'TST0000002', 'TST0000003']],
            'no added zeros' => ['50', '52', ['TST50', 'TST51', 'TST52']],
            'unpadded crossing' => ['8', '11', ['TST8', 'TST9', 'TST10', 'TST11']],
            'fills its width' => ['09998', '10001', ['TST09998', 'TST09999', 'TST10000', 'TST10001']],
            'rollover' => ['99998', '100001', ['TST99998', 'TST99999', 'TST100000', 'TST100001']],
            'single member' => ['00500', '00500', ['TST00500']],
            'zero' => ['00', '00', ['TST00']],
            'reversed' => ['5', '4', []],
        ];
    }

    #[Test]
    #[DataProvider('paddedProvider')]
    public function it_identifies_zero_padded_starts(string $digits, bool $expected): void
    {
        $range = VoucherCodeRange::fromTypedDigits('TST', $digits, $digits);

        $this->assertSame($expected, $range->isPadded());
    }

    public static function paddedProvider(): array
    {
        return [
            'zero' => ['0', false],
            'double zero' => ['00', true],
            'padded number' => ['00501', true],
            'unpadded number' => ['501', false],
        ];
    }

    #[Test]
    #[DataProvider('widthConflictProvider')]
    public function it_checks_a_batch_against_the_sponsor_widths(
        string $start,
        ?int $paddedMin,
        ?int $paddedMax,
        ?int $shortest,
        ?string $expected
    ): void {
        $range = VoucherCodeRange::fromTypedDigits('TST', $start, $start);

        $this->assertSame($expected, $range->widthConflict($paddedMin, $paddedMax, $shortest));
    }

    public static function widthConflictProvider(): array
    {
        return [
            'no vouchers accepts padded start' => ['00001', null, null, null, null],
            'no vouchers accepts unpadded start' => ['1', null, null, null, null],
            'padded width accepts same width' => ['00501', 5, 5, 5, null],
            'padded width accepts natural rollover' => ['100000', 5, 5, 5, null],
            'padded width rejects wider padding' => ['0000501', 5, 5, 5, VoucherCodeRange::CONFLICT_PADDED],
            'padded width rejects narrower padding' => ['0501', 5, 5, 5, VoucherCodeRange::CONFLICT_PADDED],
            'padded width rejects shorter unpadded batch' => ['12', 5, 5, 5, VoucherCodeRange::CONFLICT_PADDED],
            'unpadded codes accept padding within shortest width' => ['001', null, null, 3, null],
            'unpadded codes accept shorter padding' => ['01', null, null, 3, null],
            'unpadded codes reject longer padding' => ['0001', null, null, 3, VoucherCodeRange::CONFLICT_UNPADDED],
            'unpadded codes accept unpadded batch' => ['7', null, null, 3, null],
            'mixed widths reject padded batch' => ['00001', 5, 7, 5, VoucherCodeRange::CONFLICT_MIXED],
            'mixed widths reject short unpadded batch' => ['123456', 5, 7, 5, VoucherCodeRange::CONFLICT_MIXED],
            'mixed widths accept unpadded batch at widest width' => ['1234567', 5, 7, 5, null],
        ];
    }

    #[Test]
    public function it_stamps_the_first_and_last_codes_as_typed(): void
    {
        $range = VoucherCodeRange::fromTypedDigits('RAD', '0000001', '0000500', 7);
        $codes = iterator_to_array($range->codes(), false);

        $this->assertSame('RAD0000001', $codes[0]);
        $this->assertSame('RAD0000500', end($codes));
        $this->assertSame(500, $range->count());

        $this->assertSame('RAD', $range->shortcode);
        $this->assertSame(1, $range->start);
        $this->assertSame(500, $range->end);
        $this->assertSame(7, $range->width);
        $this->assertSame(7, $range->sponsor_id);
    }

    #[Test]
    public function it_can_be_made_from_two_codes(): void
    {
        $range = VoucherCodeRange::fromCodes(
            VoucherCode::tryParse('TST0102'),
            VoucherCode::tryParse('TST0104'),
            3
        );

        // The properties the old rangeDef object had.
        $this->assertSame(3, $range->sponsor_id);
        $this->assertSame('TST', $range->shortcode);
        $this->assertSame(102, $range->start);
        $this->assertSame(104, $range->end);

        $this->assertSame(4, $range->width);
        $this->assertSame(['TST0102', 'TST0103', 'TST0104'], iterator_to_array($range->codes(), false));
    }

    #[Test]
    public function the_sponsor_is_optional(): void
    {
        $range = VoucherCodeRange::fromCodes(VoucherCode::tryParse('TST1'), VoucherCode::tryParse('TST2'));

        $this->assertNull($range->sponsor_id);
    }

    #[Test]
    public function it_takes_its_shortcode_and_width_from_the_start_code(): void
    {
        $range = VoucherCodeRange::fromCodes(VoucherCode::tryParse('TST08'), VoucherCode::tryParse('OTH0011'));

        $this->assertSame(['TST08', 'TST09', 'TST10', 'TST11'], iterator_to_array($range->codes(), false));
    }

    #[Test]
    public function it_has_a_label(): void
    {
        $this->assertSame(
            'RAD0000001 - RAD0000500',
            VoucherCodeRange::fromTypedDigits('RAD', '0000001', '0000500')->label()
        );
        $this->assertSame(
            'RAD99990 - RAD100010',
            VoucherCodeRange::fromTypedDigits('RAD', '99990', '100010')->label()
        );
    }
}
