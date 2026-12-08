<?php

namespace Tests\Feature\Service;

use App\AdminUser;
use App\Voucher;
use App\Http\Requests\VoucherSearchRequest;
use Tests\StoreTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Illuminate\Support\Facades\Validator;

class ServiceLiveVouchersPageTest extends StoreTestCase
{
    use RefreshDatabase;

    public function testAdminCanViewLiveVouchers(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $this->actingAs($this->adminUser, 'admin')
            ->get(route('admin.vouchers.index'))
            ->assertResponseOk()
            ->seeInElement('h1', 'View live vouchers')
            ->seeInElement('button', 'Search')
            ->seeInElement('a', 'Reset')
        ;
    }

    public function testAdminCanViewLiveVouchersWithoutSearchOrReset(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $voucher = factory(Voucher::class)->state('dispatched')->create();

        $this->actingAs($this->adminUser, 'admin')
            ->get(route('admin.vouchers.search'))
            ->assertResponseOk()
            ->seeInElement('h1', 'View live vouchers')
            ->seeInElement('td', $voucher->code)
        ;
    }

    public function testAdminCanSearchASingleLiveVoucher(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $this->voucherToSearch = factory(Voucher::class)->state('dispatched')->create();
        $this->otherVoucher = factory(Voucher::class)->state('dispatched')->create();
        $this->actingAs($this->adminUser, 'admin')
            ->visit(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucherToSearch->code)
            ->seeInElement('td', $this->otherVoucher->code)
            ->type($this->voucherToSearch->code, 'voucher_code')
            ->press('Search')
            ->seeInElement('td', $this->voucherToSearch->code)
            ->dontSeeInElement('td', $this->otherVoucher->code)
        ;
    }

    public function testAdminCannotSearchWithBadVoucherCode(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $badSearch = "<script type='javascript'>alert();</script>";
        $this->voucher = factory(Voucher::class)->state('dispatched')->create();
        $this->actingAs($this->adminUser, 'admin')
            ->visit(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucher->code)
            ->type($badSearch, 'voucher_code')
            ->press('Search')
            ->seeInElement('h1', 'View live vouchers')
        ;
    }

    public function testAdminCanViewHistoryOfSingleVoucher(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $this->voucherToSearch = factory(Voucher::class)->state('dispatched')->create();
        $this->actingAs($this->adminUser, 'admin')
            ->visit(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucherToSearch->code)
            ->type($this->voucherToSearch->code, 'voucher_code')
            ->press('Search')
            ->seeInElement('td', $this->voucherToSearch->code)
            ->click('edit')
            ->seeInElement('h1', "Voucher Code: " . $this->voucherToSearch->code)
        ;
    }

    public function testAdminCanResetSearch(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $this->voucherToSearch = factory(Voucher::class)->state('dispatched')->create();
        $this->otherVoucher = factory(Voucher::class)->state('dispatched')->create();
        $this->actingAs($this->adminUser, 'admin')
            ->visit(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucherToSearch->code)
            ->seeInElement('td', $this->otherVoucher->code)
            ->type($this->voucherToSearch->code, 'voucher_code')
            ->press('Search')
            ->seeInElement('td', $this->voucherToSearch->code)
            ->dontSeeInElement('td', $this->otherVoucher->code)
            ->click('reset')
            ->seePageIs(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucherToSearch->code)
            ->seeInElement('td', $this->otherVoucher->code)
        ;
    }
}
