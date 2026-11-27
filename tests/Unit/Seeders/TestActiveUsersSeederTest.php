<?php

namespace Tests\Unit\Seeders;

use App\Bundle;
use App\Centre;
use App\Sponsor;
use Database\Seeders\TestActiveUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Vouchers must be delivered before they can be bundled, so the seeder has to deliver them first;
 * otherwise addVouchers() quietly refuses them and the "pickup" families get empty disbursed bundles.
 */
class TestActiveUsersSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_gives_each_pickup_family_a_disbursed_bundle_of_delivered_vouchers(): void
    {
        // The seeder hangs its centre off sponsor 1.
        factory(Sponsor::class)->create();

        (new TestActiveUsersSeeder())->run();

        $centre = Centre::where('name', 'Active User Test')->first();
        $this->assertNotNull($centre);

        $bundles = Bundle::whereNotNull('disbursed_at')
            ->where('disbursing_centre_id', $centre->id)
            ->with('vouchers.delivery')
            ->get();

        $this->assertCount(6, $bundles);
        foreach ($bundles as $bundle) {
            $this->assertCount(3, $bundle->vouchers, "bundle {$bundle->id} should hold its vouchers");
            foreach ($bundle->vouchers as $voucher) {
                $this->assertNotNull($voucher->delivery, "voucher {$voucher->code} should be delivered");
                $this->assertEquals($centre->id, $voucher->delivery->centre_id);
            }
        }
    }
}
