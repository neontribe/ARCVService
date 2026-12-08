<?php

namespace Tests\Console\Commands;

use App\Centre;
use App\Delivery;
use App\Voucher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\MysqlStoreTestCase;
use Tests\CreatesApplication;

class CreateMasterVoucherLogReportTest extends MysqlStoreTestCase
{
    use CreatesApplication;


    public function testCommandOk(): void
    {
        $results = $this
            ->artisan("arc:createMVLReport", ["--force" => true]);
        $this->assertEquals(0, $results);
    }

    public function testCommandReturnsFailureWhenOutputCannotBeWritten(): void
    {
        $centre = factory(Centre::class)->create();
        $delivery = factory(Delivery::class)->create(['centre_id' => $centre->id]);
        factory(Voucher::class)->create(['delivery_id' => $delivery->id]);

        $disk = \Mockery::mock();
        $disk->shouldReceive('put')
            ->once()
            ->with('PART1.csv', \Mockery::type('string'))
            ->andThrow(new RuntimeException('write failed'));
        Storage::shouldReceive('disk')->once()->with('local')->andReturn($disk);
        Log::spy();

        $exitCode = $this->artisan('arc:createMVLReport', [
            '--force' => true,
            '--no-zip' => true,
            '--plain' => true,
        ]);

        $this->assertSame(1, $exitCode);
        Log::shouldHaveReceived('error')->with('write failed');
        Log::shouldHaveReceived('error')->with(
            "CreateMasterVoucherLogReport: Failed to write file for 'PART1.csv'"
        );
        Log::shouldHaveReceived('error')->with('Failed to write MVL output');
    }
}
