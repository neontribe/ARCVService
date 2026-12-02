<?php

namespace Tests\Feature\Service;

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\AdminUser;
use App\Market;
use App\Sponsor;
use App\Trader;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\StoreTestCase;

class TradersPageTest extends StoreTestCase
{
    use RefreshDatabase;

    /** @var AdminUser */
    private $adminUser;

    private $tradersRoute;

    public function setUp(): void
    {
        parent::setUp();

        $this->adminUser = factory(AdminUser::class)->create();

        $this->tradersRoute = route('admin.traders.index');
    }

    /**
     * @return void
     */
    public function testItShowsATableWithHeaders(): void
    {
        $this->actingAs($this->adminUser, 'admin')
            ->visit($this->tradersRoute)
            ->assertResponseOk()
            ->seeInElement('h1', 'Traders')
            ->seeInElement('th', 'Name')
            ->seeInElement('th', 'Market')
            ->seeInElement('th', 'Area')
            ->seeInElement('th', 'Users')
            ->seeInElement('th', 'Payments')
        ;
    }

    /**
     * @return void
     */
    #[RunInSeparateProcess]
    public function testTradersCsvExportContainsTraderData(): void
    {
        $sponsor = factory(Sponsor::class)->create(['name' => 'CSV Area']);
        $market = factory(Market::class)->create(['name' => 'CSV Market', 'sponsor_id' => $sponsor->id]);
        factory(Trader::class)->create(['name' => 'CSV Trader', 'market_id' => $market->id]);

        ob_start();
        $this->actingAs($this->adminUser, 'admin')->call('GET', route('admin.traders.download'));
        $csv = ob_get_clean();

        $this->assertStringContainsString('Join Date', $csv);
        $this->assertStringContainsString('CSV Trader', $csv);
        $this->assertStringContainsString('CSV Market', $csv);
        $this->assertStringContainsString('CSV Area', $csv);
    }

    public function testItShowsADownloadTradersListButton(): void
    {
        $this->actingAs($this->adminUser, 'admin')
        ->visit($this->tradersRoute)
        ->assertResponseOk()
        ->seeInElement('a', 'Download Trader List')
        ;
    }
}
