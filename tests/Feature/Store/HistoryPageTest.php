<?php

namespace Tests\Feature\Store;

use Tests\StoreTestCase;
use App\Centre;
use App\CentreUser;
use App\Bundle;
use App\Registration;
use App\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use URL;

class HistoryPageTest extends StoreTestCase
{
    use RefreshDatabase;

    /**
     * @var Centre $centre
     * @var CentreUser $centreUser
     * @var Registration $registration
     */
    private $centre;
    private $centreUser;
    private $registration;

    public function setUp(): void
    {
        parent::setUp();

        $this->centre = factory(Centre::class)->create();

        // Create a CentreUser
        $this->centreUser =  factory(CentreUser::class)->create([
            "name"  => "test user",
            "email" => "testuser@example.com",
            "password" => bcrypt('test_user_pass'),
        ]);
        $this->centreUser->centres()->attach($this->centre->id, ['homeCentre' => true]);

        // make centre some registrations
        $this->registration = factory(Registration::class)->create([
            "centre_id" => $this->centre->id,
        ]);
    }

    public function testItShowsAlertWhenRegistrationHasNoBundlesAssigned(): void
    {
        $this->actingAs($this->centreUser, 'store')
            ->visit(URL::route('store.registration.collection-history', [ 'registration' => $this->registration ]))
            ->see('This family has not collected.')
        ;
    }

    public function testItShowsWeeklyVoucherTotalsAndZeroForEmptyWeeks(): void
    {
        $disbursedAt = now()->subWeeks(3)->startOfWeek()->addDay();
        $bundle = factory(Bundle::class)->create([
            'registration_id' => $this->registration->id,
            'disbursed_at' => $disbursedAt,
        ]);
        factory(Voucher::class, 2)->create(['bundle_id' => $bundle->id]);

        $this->actingAs($this->centreUser, 'store')
            ->visit(URL::route('store.registration.collection-history', [ 'registration' => $this->registration ]));

        $weekDate = $disbursedAt->copy()->startOfWeek()->format('d-m-y');
        $this->seeInElementAtPos('tr.week-row td:first-child', $weekDate, 3);
        $this->seeInElementAtPos('tr.week-row td:nth-child(2)', '2', 3);
        $this->seeInElementAtPos('tr.week-row td:nth-child(2)', '0', 0);
    }
}
