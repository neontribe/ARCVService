<?php

namespace Tests\Unit\Controllers\Service\Admin;

use App\AdminUser;
use App\Market;
use App\Sponsor;
use App\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $market;
    protected $admin_user;


    protected function setUp(): void
    {
        parent::setUp();
        $this->admin_user = factory(AdminUser::class)->create();
        $this->market = factory(Market::class)->create();
    }

    public function testStoreBatchWithoutStartEndSponsor(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => '',
                'start' => '',
                'end' => '',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors([
                'start' => 'The start field is required.',
                'end' => 'The end field is required.',
                'sponsor_id' => 'The sponsor id field is required.',
            ]);
    }

    public function testStoreBatchStartEndSwapped(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => '10',
                'end' => '1',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors([
                'end-serial' => 'The end must be greater than or equal to start.',
            ]);
    }

    public function testStoreBatchInvalidSponsor(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id + 1,
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors([
                'sponsor_id' => 'The selected sponsor id is invalid.',
            ]);
    }

    public function testStoreBatchEndPaddedWiderThanStart(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => '00001',
                'end' => '0000500',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors([
                'end' => 'The end must be zero-padded the same way as the start.',
            ]);

        $this->assertSame(0, Voucher::count());
    }

    public function testStoreBatchEndPaddedNarrowerThanStart(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => '0001',
                'end' => '500',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors([
                'end' => 'The end must be zero-padded the same way as the start.',
            ]);

        $this->assertSame(0, Voucher::count());
    }

    public function testStoreBatchStartTooLong(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => '000000001',
                'end' => '000000010',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors(['start', 'end']);

        $this->assertSame(0, Voucher::count());
    }

    public function testStoreBatchStartNotDigits(): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => '1a',
                'end' => '10',
            ])
            ->assertStatus(302)
            ->assertSessionMissing('notification')
            ->assertSessionHasErrors(['start'])
            ->assertSessionDoesntHaveErrors(['end']);

        $this->assertSame(0, Voucher::count());
    }

    public function testStoreBatchRejectsPaddedStartWiderThanTheExistingWidth(): void
    {
        $this->addVouchersForCurrentSponsor(['00001', '00002']);

        $this->assertWidthConflict(
            '0000501',
            '0001000',
            trans('service.messages.vouchers_create.width_padded', ['width' => 5]),
            2
        );
    }

    public function testStoreBatchRejectsShortUnpaddedBatchForPaddedSponsor(): void
    {
        $this->addVouchersForCurrentSponsor(['00001', '00002']);

        $this->assertWidthConflict(
            '12',
            '20',
            trans('service.messages.vouchers_create.width_padded', ['width' => 5]),
            2
        );
    }

    public function testStoreBatchRejectsPaddingLongerThanShortestUnpaddedCode(): void
    {
        $this->addVouchersForCurrentSponsor(['100', '2000']);

        $this->assertWidthConflict(
            '0001',
            '0099',
            trans('service.messages.vouchers_create.width_unpadded', ['width' => 3]),
            2
        );
    }

    public function testStoreBatchRejectsPaddedBatchForSponsorWithMixedWidths(): void
    {
        $this->addVouchersForCurrentSponsor(['00001', '0000002']);

        $this->assertWidthConflict(
            '00003',
            '00004',
            trans('service.messages.vouchers_create.width_mixed'),
            2
        );
    }

    private function addVouchersForCurrentSponsor(array $digits): void
    {
        $sponsor = Sponsor::findOrFail($this->market->sponsor_id);

        foreach ($digits as $number) {
            factory(Voucher::class)->create([
                'sponsor_id' => $sponsor->id,
                'code' => $sponsor->shortcode . $number,
            ]);
        }
    }

    private function assertWidthConflict(string $start, string $end, string $message, int $existingCount): void
    {
        $this->actingAs($this->admin_user, 'admin')
            ->post(route('admin.vouchers.storebatch'), [
                'sponsor_id' => $this->market->sponsor_id,
                'start' => $start,
                'end' => $end,
            ])
            ->assertStatus(302)
            ->assertRedirect(route('admin.vouchers.create'))
            ->assertSessionHas('error_message', $message);

        $this->assertSame($start, $this->app['session.store']->getOldInput('start'));
        $this->assertSame($end, $this->app['session.store']->getOldInput('end'));
        $this->assertSame(
            $existingCount,
            Voucher::where('sponsor_id', $this->market->sponsor_id)->count()
        );
    }
}
