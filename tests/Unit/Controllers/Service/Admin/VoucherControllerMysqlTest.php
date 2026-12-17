<?php

namespace Tests\Unit\Controllers\Service\Admin;

use App\AdminUser;
use App\Sponsor;
use App\User;
use App\Voucher;
use Auth;
use Tests\MysqlStoreTestCase;

class VoucherControllerMysqlTest extends MysqlStoreTestCase
{
    protected $user;
    protected $sponsor;
    protected $rangeCodes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rangeCodes = [
            'TST0101',
            'TST0102',
            'TST0103',
            'TST0104',
            'TST0105',
            'TST0106',

            'TST0201',
            'TST0202',
            'TST0203',
            'TST0204',
            'TST0205',

            'TST0301',
            'TST0302',
            'TST0303',
            'TST0304',
            'TST0305',
        ];

        // Make a sponsor to match
        $this->sponsor = factory(Sponsor::class)->create(
            ['shortcode' => 'TST']
        );

        $this->user = factory(User::class)->create();

        Auth::login($this->user);

        foreach ($this->rangeCodes as $rangeCode) {
            $voucher = factory(Voucher::class)->state('printed')->create([
                'code' => $rangeCode,
                'sponsor_id' => $this->sponsor->id,
            ]);
            $voucher->applyTransition('dispatch');
        }

        Auth::logout();
    }


    public function testItCanVoidVoucherCodes(): void
    {
        // The post data
        $data = [
            'voucher-start' => 'TST0102',
            'voucher-end' => 'TST0104',
            'transition' => 'void'
        ];

        // Set some routes
        $formRoute = route('admin.vouchers.void');
        $requestRoute = route('admin.vouchers.retirebatch');
        $successRoute = route('admin.vouchers.index');

        // Set the message to look for
        $msg = trans('service.messages.vouchers_batchretiretransition.success', [
            'transition_to' => 'retired',
            'success_codes' => 'TST0102 TST0103 TST0104',
            'fail_code_details' => '',
        ]);

        // Make the patch
        $this->actingAs($this->user, 'admin')
            ->visit($formRoute)
            ->patch($requestRoute, $data)
            ->followRedirects()
            ->seePageIs($successRoute)
            ->see($msg)
        ;

        // fetch those back.
        $vouchers = Voucher::where('currentstate', 'retired')
            ->with('history')
            ->get()
        ;

        // Check there are 3.
        $this->assertCount(3, $vouchers);

        $vouchers->each(function ($v) {
            $this->assertEquals(1, $v->history->where('to', 'voided')->count());
            $this->assertEquals(1, $v->history->where('to', 'retired')->count());
        });
    }


    public function testItCanVoidVoucherCodesInABatchWithNonVoidables(): void
    {
        // The post data
        $data = [
            'voucher-start' => 'TST0102',
            'voucher-end' => 'TST0106',
            'transition' => 'void'
        ];

        // Set 0104 and 0106 back to printed
        $setToPrinted = Voucher::whereIn('code', ['TST0104', 'TST0106'])->get();
        foreach ($setToPrinted as $v) {
            $v->applyTransition('collect');
            $v->applyTransition('reject-to-printed');
        }

        // Set some routes
        $formRoute = route('admin.vouchers.void');
        $requestRoute = route('admin.vouchers.retirebatch');
        $successRoute = route('admin.vouchers.index');

        // Set the message to look for
        $msg = trans('service.messages.vouchers_batchretiretransition.success', [
            'transition_to' => 'retired',
            'success_codes' => 'TST0102 TST0103 TST0105',
            'fail_code_details' => 'TST0104 TST0106',
        ]);

        // Make the patch
        $this->actingAs($this->user, 'admin')
            ->visit($formRoute)
            ->patch($requestRoute, $data)
            ->followRedirects()
            ->seePageIs($successRoute)
            ->see($msg)
        ;

        // fetch those back.
        $vouchers = Voucher::where('currentstate', 'retired')
            ->with('history')
            ->get()
        ;

        // Check there are 3.
        $this->assertCount(3, $vouchers);

        $vouchers->each(function ($v) {
            $this->assertEquals(1, $v->history->where('to', 'voided')->count());
            $this->assertEquals(1, $v->history->where('to', 'retired')->count());
        });
    }


    public function testItCanExpireVoucherCodes(): void
    {
        {
            // The post data
            $data = [
                'voucher-start' => 'TST0102',
                'voucher-end' => 'TST0104',
                'transition' => 'expire'
            ];

            // Set some routes
            $formRoute = route('admin.vouchers.void');
            $requestRoute = route('admin.vouchers.retirebatch');
            $successRoute = route('admin.vouchers.index');

            // Set the message to look for
            $msg = trans('service.messages.vouchers_batchretiretransition.success', [
                'transition_to' => 'retired',
                'success_codes' => 'TST0102 TST0103 TST0104',
                'fail_code_details' => '',
            ]);

            // Make the patch
            $this->actingAs($this->user, 'admin')
                ->visit($formRoute)
                ->patch($requestRoute, $data)
                ->followRedirects()
                ->seePageIs($successRoute)
                ->see($msg)
            ;

            // fetch those back.
            $vouchers = Voucher::where('currentstate', 'retired')
                ->with('history')
                ->get()
            ;

            // Check there are 3.
            $this->assertCount(3, $vouchers);

            $vouchers->each(function ($v) {
                $this->assertEquals(1, $v->history->where('to', 'expired')->count());
                $this->assertEquals(1, $v->history->where('to', 'retired')->count());
            });
        }
    }


    public function testItCanExpireVoucherCodesInABatchWithNonExpireables(): void
    {
        {
            // The post data
            $data = [
                'voucher-start' => 'TST0102',
                'voucher-end' => 'TST0106',
                'transition' => 'expire'
            ];

            // Set 0104 and 0106 back to printed
            $setToPrinted = Voucher::whereIn('code', ['TST0104', 'TST0106'])->get();
            foreach ($setToPrinted as $v) {
                $v->applyTransition('collect');
                $v->applyTransition('reject-to-printed');
            }

            // Set some routes
            $formRoute = route('admin.vouchers.void');
            $requestRoute = route('admin.vouchers.retirebatch');
            $successRoute = route('admin.vouchers.index');

            // Set the message to look for
            $msg = trans('service.messages.vouchers_batchretiretransition.success', [
                'transition_to' => 'retired',
                'success_codes' => 'TST0102 TST0103 TST0105',
                'fail_code_details' => 'TST0104 TST0106',
            ]);

            // Make the patch
            $this->actingAs($this->user, 'admin')
                ->visit($formRoute)
                ->patch($requestRoute, $data)
                ->followRedirects()
                ->seePageIs($successRoute)
                ->see($msg)
            ;

            // fetch those back.
            $vouchers = Voucher::where('currentstate', 'retired')
                ->with('history')
                ->get()
            ;

            // Check there are 3.
            $this->assertCount(3, $vouchers);

            $vouchers->each(function ($v) {
                $this->assertEquals(1, $v->history->where('to', 'expired')->count());
                $this->assertEquals(1, $v->history->where('to', 'retired')->count());
            });
        }
    }


    public function testAdminCanVoidASingleVoucher(): void
    {
        $this->adminUser = factory(AdminUser::class)->create();
        $this->voucherToVoid = factory(Voucher::class)->state('dispatched')->create();
        $this->actingAs($this->adminUser, 'admin')
            ->visit(route('admin.vouchers.index'))
            ->seeInElement('td', $this->voucherToVoid->code)
            ->type($this->voucherToVoid->code, 'voucher_code')
            ->press('Search')
            ->seeInElement('td', $this->voucherToVoid->code)
            ->click('edit')
            ->seeInElement('h1', "Voucher Code: " . $this->voucherToVoid->code)
            ->press('transition')
        ;
        $this->seeInDatabase('vouchers', [
            'code' => $this->voucherToVoid->code,
            'currentstate' => 'retired'
        ]);
    }

    /**
     * Posts a batch to create, as an admin.
     */
    private function storeBatch(string $start, string $end): void
    {
        $this->actingAs(factory(AdminUser::class)->create(), 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->sponsor->id,
                'start' => $start,
                'end' => $end,
            ]);
    }

    /**
     * The codes made since setUp, in the order they were made.
     */
    private function newCodes(): array
    {
        return Voucher::whereNotIn('code', $this->rangeCodes)
            ->orderBy('id')
            ->pluck('code')
            ->all();
    }

    public function testStoreBatchSuccessMsg(): void
    {
        $this->storeBatch('1', '10');

        $this->assertRedirectedToRoute('admin.vouchers.index');
        $this->assertSessionHas('notification', trans('service.messages.vouchers_create.success', [
            'shortcode' => 'TST',
            'start' => '1',
            'end' => '10',
        ]));
    }

    public function testStoreBatchStampsZeroPaddedCodesAsTyped(): void
    {
        $this->storeBatch('0000001', '0000010');

        $this->assertRedirectedToRoute('admin.vouchers.index');
        $this->assertSame(
            [
                'TST0000001',
                'TST0000002',
                'TST0000003',
                'TST0000004',
                'TST0000005',
                'TST0000006',
                'TST0000007',
                'TST0000008',
                'TST0000009',
                'TST0000010',
            ],
            $this->newCodes()
        );

        $vouchers = Voucher::whereNotIn('code', $this->rangeCodes)->get();
        foreach ($vouchers as $voucher) {
            $this->assertEquals('printed', $voucher->currentstate);
            $this->assertEquals($this->sponsor->id, $voucher->sponsor_id);
        }
    }

    public function testStoreBatchAddsNoPaddingOfItsOwn(): void
    {
        $this->storeBatch('50', '59');

        $this->assertRedirectedToRoute('admin.vouchers.index');
        $this->assertSame(
            ['TST50', 'TST51', 'TST52', 'TST53', 'TST54', 'TST55', 'TST56', 'TST57', 'TST58', 'TST59'],
            $this->newCodes()
        );
    }

    public function testStoreBatchLargerThanOneChunk(): void
    {
        $this->storeBatch('09000', '11499');

        $this->assertRedirectedToRoute('admin.vouchers.index');

        $codes = $this->newCodes();
        $this->assertCount(2500, $codes);
        $this->assertCount(2500, array_unique($codes));
        $this->assertSame('TST09000', $codes[0]);
        $this->assertSame('TST09999', $codes[999]);
        $this->assertSame('TST10000', $codes[1000]);
        $this->assertSame('TST11499', $codes[2499]);
    }

    public function testStoreBatchRejectsARangeWithExistingVouchers(): void
    {
        // TST0101 to TST0106 exist already.
        $this->storeBatch('0099', '0110');

        $this->assertRedirectedToRoute('admin.vouchers.create');
        $this->assertSessionHas('error_message', trans('service.messages.vouchers_create.overlap'));
        $this->assertSessionMissing('notification');
        $this->assertHasOldInput();
        $this->assertSame('0099', $this->app['session.store']->getOldInput('start'));
        $this->assertSame('0110', $this->app['session.store']->getOldInput('end'));

        // Nothing made, not even the ones that were free.
        $this->assertSame([], $this->newCodes());
        $this->assertSame(count($this->rangeCodes), Voucher::count());
    }

    public function testStoreBatchRejectsExistingVouchersPaddedDifferently(): void
    {
        // TST0101 exists; TST101 would be the same voucher number.
        $this->storeBatch('101', '101');

        $this->assertRedirectedToRoute('admin.vouchers.create');
        $this->assertSessionHas('error_message', trans('service.messages.vouchers_create.overlap'));
        $this->assertSame([], $this->newCodes());
    }

    public function testStoreBatchAllowsAFreeRangeForTheSameSponsor(): void
    {
        $this->storeBatch('0107', '0110');

        $this->assertRedirectedToRoute('admin.vouchers.index');
        $this->assertSame(['TST0107', 'TST0108', 'TST0109', 'TST0110'], $this->newCodes());
    }

    public function testStoreBatchIgnoresOtherSponsorsVouchers(): void
    {
        $other = factory(Sponsor::class)->create(['shortcode' => 'OTH']);
        factory(Voucher::class)->state('printed')->create([
            'code' => 'OTH0001',
            'sponsor_id' => $other->id,
        ]);

        $this->storeBatch('0001', '0002');

        $this->assertRedirectedToRoute('admin.vouchers.index');
        $this->assertSame(['OTH0001', 'TST0001', 'TST0002'], $this->newCodes());
    }
}
