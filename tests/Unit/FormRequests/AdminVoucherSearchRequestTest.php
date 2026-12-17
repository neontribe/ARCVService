<?php

namespace Tests\Unit\FormRequests;

use App\Voucher;
use App\Http\Requests\VoucherSearchRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\StoreTestCase;

class AdminVoucherSearchRequestTest extends StoreTestCase
{
    use RefreshDatabase;

    private array $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rules = (new VoucherSearchRequest())->rules();
    }

    private function validate(array $data): bool
    {
        return Validator::make($data, $this->rules)->passes();
    }

    public function testAllowsSearchWithValidVoucherCode(): void
    {
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $this->assertTrue($this->validate(['voucher_code' => $voucher->code]));
    }

    public function testAllowsSearchWithShortVoucherCode(): void
    {
        factory(Voucher::class)->state('dispatched')->create(['code' => 'RAD7']);
        $this->assertTrue($this->validate(['voucher_code' => 'RAD7']));
    }

    public function testAllowsSearchWithZeroPaddedVoucherCode(): void
    {
        factory(Voucher::class)->state('dispatched')->create(['code' => 'RAD0000001']);
        $this->assertTrue($this->validate(['voucher_code' => 'RAD0000001']));
    }

    public function testRejectsSearchWithJunkAroundAVoucherCode(): void
    {
        // They exist, but aren't the shape of a voucher code.
        factory(Voucher::class)->state('dispatched')->create(['code' => 'RAD0001X']);
        factory(Voucher::class)->state('dispatched')->create(['code' => 'TOOLONGRAD0001']);

        $this->assertFalse($this->validate(['voucher_code' => 'RAD0001X']));
        $this->assertFalse($this->validate(['voucher_code' => 'TOOLONGRAD0001']));
    }

    public function testRejectsSearchWithInvalidVoucherCode(): void
    {
        $this->assertFalse($this->validate(['voucher_code' => 'InvalidCode']));
    }
}
