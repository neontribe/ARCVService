<?php

namespace Tests\Unit\Models;

use App\Carer;
use App\Centre;
use App\CentreUser;
use App\Delivery;
use App\Family;
use Auth;
use App\Bundle;
use App\Registration;
use App\Voucher;
use Carbon\Carbon;
use Faker\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BundleModelTest extends TestCase
{
    use RefreshDatabase;

    protected Bundle $bundle;
    protected function setUp(): void
    {
        parent::setUp();
        // create a blank factory
        $this->bundle = factory(Bundle::class)->create();
    }

    public function testBundleIsCreatedWithExpectedAttributes(): void
    {
        $b = $this->bundle;
        $this->assertInstanceOf(Bundle::class, $b);
        $this->assertIsInt($b->registration_id);
        $this->assertIsInt($b->entitlement);
        // a blank bundle hasn't been disbursed.
        $this->assertNull($b->collecting_carer_id);
        $this->assertNull($b->disbursing_centre_id);
        $this->assertNull($b->disbursing_user_id);
        $this->assertNull($b->disbursed_at);
        // a blank bundle doesn't have vouchers.
        $this->assertEmpty($b->vouchers);
    }

    public function testPopulatedBundleIsCreatedWithExpectedAttributes(): void
    {
        $centre = factory(Centre::class)->create();
        $user = factory(CentreUser::class)->create(['centre_id' => $centre->id]);
        Auth::login($user);

        // family and carer needed to collect the bundle

        $family = factory(Family::class)->create(['initial_centre_id' => $user->centre_id]);
        $carer = factory(Carer::class)->create(['name' => 'Bob','family_id' => $family->id]);

        //create three vouchers and transition to collected.
        $vs = factory(Voucher::class, 3)->state('printed')
            ->create()
            ->each(function ($v) {
                $v->applyTransition('dispatch');
                $v->applyTransition('collect');
                $v->bundle()->associate($this->bundle);
                $v->save();
            });
        //just to check we have the expected number of vouchers before continuing
        $this->assertEquals($vs->count(), $this->bundle->vouchers()->count());

        $disbursedBundle = $this->bundle;

        $disbursedBundle->disbursed_at = Carbon::now()->startOfDay();
        $disbursedBundle->collecting_carer_id = $carer->id;
        $disbursedBundle->disbursing_centre_id = $family->initial_centre_id;
        $disbursedBundle->disbursing_user_id = $user->id;

        $this->assertIsInt($disbursedBundle->collecting_carer_id);
        $this->assertIsInt($disbursedBundle->disbursing_centre_id);
        $this->assertIsInt($disbursedBundle->disbursing_user_id);
        $this->assertInstanceOf(Carbon::class, $disbursedBundle->disbursed_at);
        $this->assertNotEmpty($disbursedBundle->vouchers);
    }

    public function testBundleCanHaveManyVouchers(): void
    {
        $user = factory(CentreUser::class)->create();
        Auth::login($user);

        // Create three vouchers.
        $vs = factory(Voucher::class, 3)->state('printed')
            ->create()
            ->each(function ($v) {
                $v->bundle()->associate($this->bundle);
                $v->save();
            });
        $this->assertEquals($vs->count(), $this->bundle->vouchers()->count());
    }


    public function testItCanGetOnlyDisbursedBundles(): void
    {
        // Make a registration
        $registration = factory(Registration::class)->create();

        // Grab a Faker to make some random stuff later
        $faker = Factory::create();

        // Add a disbursed bundle history
        $disbursedBundles = factory(Bundle::class, 4)->create([
            'disbursed_at' => Carbon::yesterday()
                ->startOfDay()
                ->addHours(
                    // Make some wiggle on those hours
                    $faker->unique()->randomDigitNotNull()
                )
        ]);

        // Save the bundles
        $registration->bundles()->saveMany($disbursedBundles);
        $registration->bundles()->save($this->bundle);

        // Fresh and check the bundles
        $registration->refresh();
        $this->assertEquals($disbursedBundles->count(), $registration->bundles()->disbursed()->count());
    }


    public function testItCannotAlterTheBundleToIncludeADisbursedVoucher(): void
    {
        $user = factory(CentreUser::class)->create();
        Auth::login($user);

        // Make a bundle
        /** @var Bundle $disbursedBundle */
        $disbursedBundle = factory(Bundle::class)->create();

        // Make some vouchers and add those to it.
        $vs = factory(Voucher::class, 3)->state('printed')
            ->create()
            ->each(function ($v) use ($disbursedBundle) {
                $v->applyTransition('dispatch');
                $v->bundle()->associate($disbursedBundle);
                $v->save();
            });

        // Disburse it
        $disbursedBundle->disbursed_at = Carbon::now()->startOfDay();

        // See there are vouchers
        $this->assertEquals(3, $disbursedBundle->vouchers()->count());

        // Try to remove its vouchers by setting them to null
        $errors = $disbursedBundle->alterVouchers($vs, [], null);

        // See errors
        $this->assertArrayHasKey("disbursed", $errors);

        $codes = $vs->pluck("code")->toArray();
        foreach ($codes as $value) {
            $this->assertContains($value, $errors["disbursed"]);
        }

        // See it has the vouchers still
        $this->assertEquals(3, $disbursedBundle->vouchers()->count());

        // NOW, try to add the vouchers to our empty bundle, stealing them
        $errors = $this->bundle->alterVouchers($vs, [], $this->bundle);

        // See errors.
        $this->assertArrayHasKey("disbursed", $errors);

        $codes = $vs->pluck("code")->toArray();
        foreach ($codes as $value) {
            $this->assertContains($value, $errors["disbursed"]);
        }
        // See it has the vouchers still.
        $this->assertEquals(3, $disbursedBundle->vouchers()->count());

        // See the new bundle is still empty.
        $this->assertEquals(0, $this->bundle->vouchers()->count());
    }

    public function testItCannotAddAnUndeliveredVoucher(): void
    {
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $this->assertNull($voucher->delivery_id);

        $errors = $this->bundle->addVouchers([$voucher->code]);

        $this->assertEquals(['undelivered' => [$voucher->code]], $errors);
        $this->assertNull($voucher->fresh()->bundle_id);
        $this->assertEquals(0, $this->bundle->vouchers()->count());
    }

    public function testItCanAddADeliveredVoucher(): void
    {
        $delivery = factory(Delivery::class)->create();
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $delivery->vouchers()->save($voucher);

        $errors = $this->bundle->addVouchers([$voucher->code]);

        $this->assertEmpty($errors);
        $this->assertEquals($this->bundle->id, $voucher->fresh()->bundle_id);
    }

    public function testItAddsDeliveredVouchersAndReportsUndeliveredOnes(): void
    {
        $delivery = factory(Delivery::class)->create();
        $delivered = factory(Voucher::class, 2)->state('dispatched')->create();
        $delivery->vouchers()->saveMany($delivered);
        $undelivered = factory(Voucher::class)->state('dispatched')->create();

        $codes = $delivered->pluck('code')->push($undelivered->code)->all();
        $errors = $this->bundle->addVouchers($codes);

        $this->assertEquals(['undelivered' => [$undelivered->code]], $errors);
        $this->assertEqualsCanonicalizing(
            $delivered->pluck('code')->all(),
            $this->bundle->vouchers()->pluck('code')->all()
        );
        $this->assertNull($undelivered->fresh()->bundle_id);
    }

    public function testItCanRemoveAnUndeliveredVoucher(): void
    {
        // Simulate a voucher that was bundled before the delivery rule existed.
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $voucher->bundle()->associate($this->bundle);
        $voucher->save();
        $this->assertNull($voucher->delivery_id);

        $errors = $this->bundle->alterVouchers(collect([$voucher->fresh()]), [], null);

        $this->assertEmpty($errors);
        $this->assertNull($voucher->fresh()->bundle_id);
        $this->assertEquals(0, $this->bundle->vouchers()->count());
    }

    public function testItCanAddAVoucherDeliveredToAnotherCentre(): void
    {
        $userCentre = factory(Centre::class)->create();
        $otherCentre = factory(Centre::class)->create();
        $user = factory(CentreUser::class)->create(['centre_id' => $userCentre->id]);
        Auth::login($user);

        $delivery = factory(Delivery::class)->create(['centre_id' => $otherCentre->id]);
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $delivery->vouchers()->save($voucher);

        $errors = $this->bundle->addVouchers([$voucher->code]);

        $this->assertEmpty($errors);
        $this->assertEquals($this->bundle->id, $voucher->fresh()->bundle_id);
    }

    public function testBundledTakesPriorityOverUndelivered(): void
    {
        $otherBundle = factory(Bundle::class)->create();
        $voucher = factory(Voucher::class)->state('dispatched')->create();
        $voucher->bundle()->associate($otherBundle);
        $voucher->save();

        $errors = $this->bundle->addVouchers([$voucher->code]);

        $this->assertArrayHasKey('bundled', $errors);
        $this->assertArrayNotHasKey('undelivered', $errors);
        $this->assertEquals($otherBundle->id, $voucher->fresh()->bundle_id);
    }
}
