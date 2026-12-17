<?php

namespace Tests\Feature\Service;

use App\StateToken;
use App\Trader;
use App\User;
use App\Voucher;
use App\VoucherState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\AdminUser;
use Tests\StoreTestCase;

class TraderPaymentHistoryPageTest extends StoreTestCase
{
    use RefreshDatabase;

    private $adminUser;

    public function setUp(): void
    {
        parent::setUp();

        $this->adminUser = factory(AdminUser::class)->create();

        //        $this->traderHistoryRoute = route('admin.trader-payment-history.show');

        // Create a voucher and a trader with some info
        // And a user otherwise transition rightly breaks integrity constraints
        $this->voucher = factory(Voucher::class)->state('printed')->create();
        $this->trader = factory(Trader::class)->state('withnullable')->create();
        $user = factory(User::class)->create();
        $this->voucher->code = 'TEST12345';
        $this->voucher->trader_id = $this->trader->id;
        $this->voucher->save();

        // Transition to PaymentPending
        $this->voucher->applyTransition('dispatch');
        $this->voucher->applyTransition('collect');
        $this->voucher->applyTransition('confirm');

        $stateToken = new StateToken();
        $stateToken->uuid = "a-real-uuid";
        $stateToken->save();

        $vs = $this->voucher->history->last();
        $vs->stateToken()->associate($stateToken);
        $vs->user_id = $user->id;
        $vs->save();
    }

    public function testItShowsATableWithHeaders(): void
    {
        $route = route('admin.trader-payment-history.show', ['trader' => $this->trader->id]);

        $this->actingAs($this->adminUser, 'admin')
            ->get($route)
            ->assertResponseOk()
            ->seeInElement('h1', 'Payment History')
            ->seeInElement('th', 'Request Date')
            ->seeInElement('th', 'Vouchers')
            ->seeInElement('th', 'Total');
        ;
    }

    public function testItPaginatesAllPendedDays(): void
    {
        for ($daysAgo = 0; $daysAgo < 16; $daysAgo++) {
            $voucher = factory(Voucher::class)->state('payment_pending')->create([
                'trader_id' => $this->trader->id,
            ]);
            VoucherState::where('voucher_id', $voucher->id)
                ->where('to', 'payment_pending')
                ->update(['created_at' => now()->subDays($daysAgo)->setTime(12, 0)]);
        }

        $route = route('admin.trader-payment-history.show', ['trader' => $this->trader->id]);
        $this->actingAs($this->adminUser, 'admin')
            ->get($route)
            ->assertResponseOk()
            ->seeInElement('ul.pagination', '2');

        $oldestPendedDay = now()->subDays(15)->format('d-m-Y');
        $this->actingAs($this->adminUser, 'admin')
            ->get($route . '?page=2')
            ->assertResponseOk()
            ->seeInElement('td', $oldestPendedDay)
            ->seeElement('span[data-target=".payment' . $oldestPendedDay . '"]');
    }
}
