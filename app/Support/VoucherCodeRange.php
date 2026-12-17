<?php

namespace App\Support;

use Generator;

final class VoucherCodeRange
{
    public const CONFLICT_PADDED = 'width_padded';
    public const CONFLICT_UNPADDED = 'width_unpadded';
    public const CONFLICT_MIXED = 'width_mixed';
    public readonly string $shortcode;
    public readonly int $start;
    public readonly int $end;
    public readonly int $width;
    public readonly ?int $sponsor_id;

    private function __construct(string $shortcode, int $start, int $end, int $width, ?int $sponsorId)
    {
        $this->shortcode = $shortcode;
        $this->start = $start;
        $this->end = $end;
        $this->width = $width;
        $this->sponsor_id = $sponsorId;
    }

    /**
     * The shortcode and width are taken from the start code.
     */
    public static function fromCodes(VoucherCode $start, VoucherCode $end, ?int $sponsorId = null): self
    {
        return new self($start->shortcode, $start->number(), $end->number(), $start->width(), $sponsorId);
    }

    public static function fromTypedDigits(
        string $shortcode,
        string $start,
        string $end,
        ?int $sponsorId = null
    ): self {
        return new self($shortcode, (int)$start, (int)$end, strlen($start), $sponsorId);
    }

    /**
     * The end, written at the start's width, must be exactly the end as typed.
     */
    public static function isConsistentlyPadded(string $startDigits, string $endDigits): bool
    {
        return str_pad((string)(int)$endDigits, strlen($startDigits), '0', STR_PAD_LEFT) === $endDigits;
    }

    /**
     * Every code from start to end, padded to the start's width; larger numbers grow past it.
     */
    public function codes(): Generator
    {
        for ($n = $this->start; $n <= $this->end; $n++) {
            yield $this->code($n);
        }
    }

    public function count(): int
    {
        return max(0, $this->end - $this->start + 1);
    }

    public function isPadded(): bool
    {
        return $this->width > strlen((string)$this->start);
    }

    public function widthConflict(?int $paddedMin, ?int $paddedMax, ?int $shortest): ?string
    {
        if ($shortest === null) {
            return null;
        }

        if ($paddedMin === null) {
            return ($this->isPadded() && $this->width > $shortest) ? self::CONFLICT_UNPADDED : null;
        }

        if ($paddedMin !== $paddedMax) {
            return ($this->isPadded() || $this->width < $paddedMax) ? self::CONFLICT_MIXED : null;
        }

        $fits = $this->isPadded() ? $this->width === $paddedMin : $this->width >= $paddedMin;

        return $fits ? null : self::CONFLICT_PADDED;
    }

    public function label(): string
    {
        return $this->code($this->start) . ' - ' . $this->code($this->end);
    }

    private function code(int $number): string
    {
        return $this->shortcode . str_pad((string)$number, $this->width, '0', STR_PAD_LEFT);
    }
}
