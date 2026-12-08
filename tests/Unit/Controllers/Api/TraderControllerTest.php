<?php

namespace Tests\Unit\Controllers\Api;

use App\Events\VoucherHistoryEmailRequested;
use App\Listeners\SendVoucherHistoryEmail;
use App\Mail\VoucherHistoryEmail;
use App\Market;
use App\Voucher;
use App\Trader;
use App\User;
use App\Sponsor;
use App\Http\Controllers\API\TraderController;
use App\VoucherState;
use Auth;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class TraderControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $traders;
    protected $vouchers;
    protected $user;

    protected $states = [
        [
            'transition' => 'dispatch',
            'from' => 'printed',
            'to' => 'dispatched',
        ],
        [
            'transition' => 'collect',
            'from' => 'dispatched',
            'to' => 'recorded',
        ],
        [
            'transition' => 'confirm',
            'from' => 'recorded',
            'to' => 'payment_pending',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->traders = factory(Trader::class, 2)->create();
        $this->vouchers = factory(Voucher::class, 10)->state('printed')->create();
        $this->user = factory(User::class)->create();

        // Set up voucher states.
        Auth::login($this->user);
        foreach ($this->vouchers as $v) {
            $v->applyTransition('dispatch');
            $v->trader_id = 1;
            $v->applyTransition('collect');
        }

        // Progress one to pending_payment.
        $this->vouchers[0]->applyTransition('confirm');

        // Progress a couple to reimbursed.
        $this->vouchers[1]->applyTransition('confirm');
        $this->vouchers[1]->applyTransition('payout');
        $this->vouchers[2]->applyTransition('confirm');
        $this->vouchers[2]->applyTransition('payout');

        // A voucher not belonging to trader 1.
        $this->vouchers[9]->trader_id = 2;
        $this->vouchers[9]->save();

        // Todo set some of the pended_at times to yesterday.
    }

    /**
     * Test for the trader list index controller.
     *
     * Asserts that the correct JSON structure is returned along with the correct market data.
     */
    public function testTradersControllerIndex(): void
    {
        $trader = factory(Trader::class)->create(
            [
                'market_id' => factory(Market::class)->create([
                    'sponsor_id' => factory(Sponsor::class)->create(["can_tap" => false])->id,
                ])->id,
            ]
        );

        $this->user->traders()->sync([$trader->id]);

        $response = $this->actingAs($this->user, 'api')
            ->get(route('api.traders', $trader->id));
        $response->assertStatus(200);
        $response->assertJsonStructure([
            [
                "id", "name", "pic_url", "market_id", "featureOverride"
            ]
        ]);
        /**
         * TODO: This is not as good as the assertJsonStructure but that requires phpunit 7.5
         * * And the mail assertions won't let us upgrade.  This will need to be revisited in the future.
        */
        $response->assertJsonPath("0.id", 3);
        $response->assertJsonPath("0.market_id", 1);
        $response->assertJsonPath("0.id", 3);
        $response->assertJsonFragment([
            'id' => $trader->market_id,
            'sponsor_id' => $trader->market->sponsor_id,
            'sponsor_shortcode' => $trader->market->sponsor_shortcode,
            'payment_message' => $trader->market->payment_message,
        ]);
    }

    public function testShowVoucherHistoryCompilesListOfPaymentHistory(): void
    {
        $traderController = new TraderController();
        $data = json_decode(
            $traderController->showVoucherHistory($this->traders[0])->getContent(),
            false
        );

        $today = Carbon::now()->format('d-m-Y');

        // We should have one group of pended_on vouchers x3.
        $this->assertCount(1, $data);
        $this->assertEquals($data[0]->pended_on, $today);
        $this->assertCount(3, $data[0]->vouchers);

        // Check a few values as expected - just for fun.
        $this->assertEquals($this->vouchers[0]->code, $data[0]->vouchers[0]->code);
        $this->assertEquals('', $data[0]->vouchers[0]->reimbursed_on);
        $this->assertEquals($data[0]->vouchers[1]->recorded_on, $today);
        $this->assertEquals($data[0]->vouchers[2]->reimbursed_on, $today);
    }

    public function testItLimitsTheVoucherHistoryTo15(): void
    {
        $date = Carbon::now()->subMonths(3);

        // create 49 vouchers to bring the total of payment_pending to 50
        factory(Voucher::class, 49)->state('printed')->create([
            'trader_id' => $this->traders[0]->id,
            'created_at' => $date,
            'updated_at' => $date,
            'currentstate' => 'payment_pending'
        ])->each(function ($v) use (&$date) {
            // add a day to it
            $date->addDay();
            foreach ($this->states as $state) {
                $base = [
                    'voucher_id' => $v->id,
                    'created_at' => $date->addSeconds(10)->format('Y-m-d H:i:s')
                ];
                $attribs = array_merge($base, $state);
                factory(VoucherState::class)->create($attribs);
            }
        });

        // fire up the controller and ask for some things.
        $traderController = new TraderController();
        $response = $traderController->showVoucherHistory($this->traders[0]);
        $data = json_decode(
            $response->getContent(),
            false
        );
        // see there are 15 items in the body
        $this->assertCount(15, $data);
    }

    public function testItPutsPaginationInTheVoucherHistory(): void
    {
        $date = Carbon::now()->subMonths(3);

        // create 49 vouchers to bring the total of payment_pending to 50
        factory(Voucher::class, 49)->state('printed')->create([
            'trader_id' => $this->traders[0]->id,
            'created_at' => $date,
            'updated_at' => $date,
            'currentstate' => 'payment_pending'
        ])->each(function ($v) use (&$date) {
            // add a day to it
            $date->addDay();
            foreach ($this->states as $state) {
                $base = [
                    'voucher_id' => $v->id,
                    'created_at' => $date->addSeconds(10)->format('Y-m-d H:i:s')
                ];
                $attribs = array_merge($base, $state);
                factory(VoucherState::class)->create($attribs);
            }
        });

        // fire up the controller and ask for some things.
        $traderController = new TraderController();

        $response = $traderController->showVoucherHistory($this->traders[0]);

        $headers = $response->headers;

        // there is a links header
        $this->assertArrayHasKey('links', $headers->all());
        $links = $this->linkHeaderToArray($headers->get('links'));

        // see the keys are first, prev, next, last
        $this->assertEquals(['current', 'first', 'prev', 'next', 'last'], array_keys($links));

        // first is page 1
        $this->assertEquals(1, $links['first']['page']);
        $this->assertTrue((bool)filter_var($links['first']['link'], FILTER_VALIDATE_URL));

        // there is no previous page
        $this->assertNull($links["prev"]["page"]);
        $this->assertFalse((bool)filter_var($links['prev']['link'], FILTER_VALIDATE_URL));

        // there is a next page
        $this->assertEquals(2, $links['next']['page']);
        $this->assertTrue((bool)filter_var($links['next']['link'], FILTER_VALIDATE_URL));

        // see there are 4 pages, total
        $this->assertEquals(4, $links['last']['page']);
        $this->assertTrue((bool)filter_var($links['last']['link'], FILTER_VALIDATE_URL));
    }

    /**
     * Tests the email all voucher history API response.
     */
    public function testEmailVoucherHistoryAllDates(): void
    {
        Mail::fake();

        // Sync the user with trader 1.
        $this->user->traders()->sync([1]);
        $this->actingAs($this->user, 'api')
            ->json('POST', route('api.trader.voucher-history-email', 1), [
                'submission_date' => null,
            ])
            ->assertStatus(200)
            ->assertJson([
                'message' => trans('api.messages.email_voucher_history')
            ])
        ;

        Mail::assertSent(VoucherHistoryEmail::class);
    }

    /**
     * Tests the email specific date voucher history API response.
     */
    public function testEmailVoucherHistorySpecificDate(): void
    {
        Mail::fake();

        // Sync the user with trader 1.
        $this->user->traders()->sync([1]);
        // There should be some vouchers pended today.
        $date = Carbon::now()->format('d-m-Y');
        $this->actingAs($this->user, 'api')
            ->json('POST', route('api.trader.voucher-history-email', 1), [
                'submission_date' => $date,
            ])
            ->assertStatus(200)
            ->assertJson([
                'message' => trans(
                    'api.messages.email_voucher_history_date',
                    [
                        'date' => $date,
                    ]
                )
            ])
        ;

        Mail::assertSent(VoucherHistoryEmail::class);
    }

    /**
     * Tests an empty history (no confirmed vouchers) still returns 200 and emails an "empty report" message.
     */
    public function testEmailVoucherHistoryEmptyHistory(): void
    {
        Mail::fake();

        // Trader 2 only has an unconfirmed voucher.
        $this->user->traders()->sync([2]);

        foreach ([null, Carbon::now()->format('d-m-Y')] as $date) {
            $this->actingAs($this->user, 'api')
                ->json('POST', route('api.trader.voucher-history-email', 2), [
                    'submission_date' => $date,
                ])
                ->assertStatus(200);
        }

        Mail::assertSent(VoucherHistoryEmail::class, 2);
        Mail::assertSent(VoucherHistoryEmail::class, function ($mail) {
            return $mail->vouchers->count() === 0
                && str_contains($mail->render(), 'There are no voucher payment records');
        });
    }

    /**
     * Tests confirmed vouchers lacking a payment_pending state record don't crash the endpoint.
     */
    public function testEmailVoucherHistoryVoucherMissingPaymentPendingState(): void
    {
        Mail::fake();
        $this->user->traders()->sync([1]);

        // Voucher 0 remains confirmed but loses its payment_pending record.
        VoucherState::where('voucher_id', $this->vouchers[0]->id)
            ->where('to', 'payment_pending')
            ->delete();
        $this->assertNull($this->vouchers[0]->fresh()->paymentPendedOn);

        $today = Carbon::now()->format('d-m-Y');
        foreach ([null, $today] as $date) {
            $this->actingAs($this->user, 'api')
                ->json('POST', route('api.trader.voucher-history-email', 1), [
                    'submission_date' => $date,
                ])
                ->assertStatus(200);
        }

        Mail::assertSent(VoucherHistoryEmail::class, 2);
        // The dated email only counts vouchers 1 and 2, which still have their records.
        Mail::assertSent(VoucherHistoryEmail::class, function ($mail) use ($today) {
            return $mail->date === $today && $mail->vouchers->count() === 2;
        });
    }

    /**
     * Tests the dated CSV and email select the same vouchers, by the payment_pending created_at,
     * even when a state record's updated_at is on a different day.
     */
    public function testEmailVoucherHistoryCsvAndEmailAgreeOnDate(): void
    {
        Mail::fake();
        $this->user->traders()->sync([1]);

        // Voucher 0's payment_pending record was "touched" yesterday; it was still pended today.
        VoucherState::where('voucher_id', $this->vouchers[0]->id)
            ->where('to', 'payment_pending')
            ->update(['updated_at' => Carbon::yesterday()]);

        $today = Carbon::now()->format('d-m-Y');
        $this->actingAs($this->user, 'api')
            ->json('POST', route('api.trader.voucher-history-email', 1), [
                'submission_date' => $today,
            ])
            ->assertStatus(200);

        Mail::assertSent(VoucherHistoryEmail::class, function ($mail) {
            $csv_codes = collect(explode("\n", trim($mail->file)))
                ->map(fn ($row) => str_getcsv($row)[1])
                ->sort()
                ->values();
            $email_codes = $mail->vouchers->pluck('code')->sort()->values();

            return $email_codes->count() === 3
                && $csv_codes->all() === $email_codes->all()
                && $csv_codes->contains($this->vouchers[0]->code);
        });
    }

    /**
     * Tests getMinMaxVoucherDates with empty and incomplete collections.
     */
    public function testGetMinMaxVoucherDatesEdgeCases(): void
    {
        $this->assertSame([null, null], Voucher::getMinMaxVoucherDates(new \Illuminate\Database\Eloquent\Collection()));

        $trader = Trader::find(1);
        $today = Carbon::now()->format('d-m-Y');
        $this->assertSame([$today, null], Voucher::getMinMaxVoucherDates($trader->vouchersConfirmed));

        VoucherState::where('voucher_id', $this->vouchers[0]->id)->where('to', 'payment_pending')->delete();
        VoucherState::where('voucher_id', $this->vouchers[1]->id)->where('to', 'payment_pending')->delete();
        VoucherState::where('voucher_id', $this->vouchers[2]->id)->where('to', 'payment_pending')->delete();
        $this->assertSame([null, null], Voucher::getMinMaxVoucherDates(Trader::find(1)->vouchersConfirmed));
    }

    /**
     * Tests the voucher history not emailed to user not auth'd for trader.
     */
    public function testEmailVoucherHistoryToNonAuthdUser(): void
    {
        $this->actingAs($this->user, 'api')
            ->json('POST', route('api.trader.voucher-history-email', 1), [
                'submission_date' => null,
            ])
            ->assertStatus(403)
        ;
    }

    /**
     * @param string $header
     * @return array
     */
    private function linkHeaderToArray(string $header): array
    {
        $values = [];
        foreach (explode(',', $header) as $link) {
            $values = array_merge($values, $this->extractLinkData($link));
        }
        return $values;
    }

    /**
     * @param string $linkHeader
     * @return array[]
     */
    private function extractLinkData(string $linkHeader): array
    {
        preg_match('/<(.*?(?:(?:\?|\&)page=(\d+).*)?)>.*rel="(.*)"/', $linkHeader, $matches, PREG_UNMATCHED_AS_NULL);
        return [
            $matches[3] => [
                'link' => $matches[1],
                'page' => $matches[2],
            ],
        ];
    }


    public function testCalculateProgrammeVoucherAmounts(): void
    {
        $standardSponsor = factory(Sponsor::class)->create([
            'programme' => 0
        ]);
        $spSponsor = factory(Sponsor::class)->create([
            'programme' => 1
        ]);
        $standardVouchers = factory(Voucher::class, 12)->state('printed')->create([
            'sponsor_id' => $standardSponsor->id
        ]);
        $spVouchers = factory(Voucher::class, 18)->state('printed')->create([
            'sponsor_id' => $spSponsor->id
        ]);
        $vouchers = $standardVouchers->concat($spVouchers);
        $programme_amounts = TraderController::calculateProgrammeVoucherAmounts($vouchers);
        $this->assertEquals(array(
          'standard' => 12,
          'social_prescription' => 18,
        ), $programme_amounts);
    }


    public function testCalculateProgrammeVoucherAreaAmounts(): void
    {
        $standardSponsors = factory(Sponsor::class, 3)->create([
            'programme' => 0
        ]);
        $spSponsors = factory(Sponsor::class, 3)->create([
            'programme' => 1
        ]);
        $standardVouchers = $spVouchers = collect();
        foreach ($standardSponsors as $key => $standardSponsor) {
            $sv = factory(Voucher::class, 12)->state('printed')->create([
                'sponsor_id' => $standardSponsor->id
            ]);
            $standardVouchers = $standardVouchers->concat($sv);
        }
        foreach ($spSponsors as $key => $spSponsor) {
            $spv = factory(Voucher::class, 18)->state('printed')->create([
                'sponsor_id' => $spSponsor->id
            ]);
            $spVouchers = $spVouchers->concat($spv);
        }

        $vouchers = $standardVouchers->concat($spVouchers);
        $programme_voucher_areas = TraderController::calculateProgrammeVoucherAreas($vouchers);
        $this->assertArrayHasKey($standardSponsors[0]->name, $programme_voucher_areas[0]);
        $this->assertArrayHasKey($standardSponsors[1]->name, $programme_voucher_areas[0]);
        $this->assertArrayHasKey($standardSponsors[2]->name, $programme_voucher_areas[0]);
        $this->assertArrayHasKey($spSponsors[0]->name, $programme_voucher_areas[1]);
        $this->assertArrayHasKey($spSponsors[1]->name, $programme_voucher_areas[1]);
        $this->assertArrayHasKey($spSponsors[2]->name, $programme_voucher_areas[1]);
    }
}
