<?php

namespace Tests\Feature\Service;

use App\AdminUser;
use App\Sponsor;
use App\Market;
use App\Trader;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\StoreTestCase;

class EditTradersPageTest extends StoreTestCase
{
    use RefreshDatabase;

    /** @var AdminUser $adminUser */
    private $adminUser;

    private Trader $trader;

    /** @var string $createRoute */
    private $createRoute;

    /** @var string $storeRoute */
    private $storeRoute;

    /** @var array $postData */
    private $postData;

    public function setUp(): void
    {
        parent::setUp();
        $this->adminUser = factory(AdminUser::class)->create();
        $sponsor = factory(Sponsor::class)->create();
        // make a market
        $market = factory(Market::class)->create([
            'sponsor_id' => $sponsor->id,
            'name' => 'Test Market',
            'payment_message' => 'Thanks, we got that market'
        ]);
        // trader without users
        $this->trader = factory(Trader::class)->create([
            'market_id' => $market->id,
            'name' => 'Test Trader',
        ]);

        $this->createRoute = route('admin.traders.edit', ['id' => $this->trader->id]);
        $this->storeRoute = route('admin.traders.update', ['id' => $this->trader->id]);

        // template for trader updates
        $this->postData = [
            '_method' => 'PUT',
            'market' => $market->id,
            'name' => 'Test Trader',
        ];
    }

    public function testItShowsATraderEditPage(): void
    {
        $this->actingAs($this->adminUser, 'admin')
            ->get($this->createRoute)
            ->assertResponseOk()
            ->seePageIs($this->createRoute)
            ->seeInElement('h1', 'Edit Trader')
            ->seeElement('form')
            ->seeInElement('label[for="market"]', 'Market')
            ->seeElement('select[name="market"]')
            ->seeInElement('label[for="name"]', 'Name')
            ->seeElement('input[name="name"]')
            ->seeInElement('label[for="new-user-name"]', 'User Name')
            ->seeElement('input[id="new-user-name"]')
            ->seeInElement('label[for="new-user-email"]', 'User Email')
            ->seeElement('input[id="new-user-email"]')
            ->seeInElement('label[for="disable-toggle"]', 'Disabled')
            ->seeElement('input[type="checkbox"][id="disable-toggle"]')
            ->seeInElement('button[class="updateTrader"]', 'Update All')
            ->dontSeeElement('label[role="alert"]')
        ;
    }

    public function testItShowsAnErrorForBadMarket(): void
    {
        $this->actingAs($this->adminUser, 'admin')
            ->visit($this->createRoute)
            ->assertResponseOk()
        ;

        $postData = array_merge(
            $this->postData,
            [
                'market' => 999,
                '_token' => session('_token'),
            ]
        );

        $this->post($this->storeRoute, $postData)
            ->followRedirects()
            ->seePageIs($this->createRoute)
            ->seeElement('label[role="alert"][for="market"]')
        ;
    }

    public function testItShowsAnErrorForBadTraderName(): void
    {
        $this->actingAs($this->adminUser, 'admin')
            ->visit($this->createRoute)
            ->assertResponseOk()
        ;

        // set an impossible sponsor
        $postData = array_merge(
            $this->postData,
            [
                'name' => '',
                '_token' => session('_token'),
            ]
        );

        // see an error box for it
        $this->post($this->storeRoute, $postData)
            ->followRedirects()
            ->seePageIs($this->createRoute)
            ->seeElement('label[role="alert"][for="name"]')
        ;
    }

    public function testItShowsAnErrorForBadDisabledCheckbox(): void
    {
        $this->actingAs($this->adminUser, 'admin')
            ->visit($this->createRoute)
            ->assertResponseOk()
        ;

        $postData = array_merge(
            $this->postData,
            [
                'disabled' => 'Not a bool-a-like value',
                '_token' => session('_token'),
            ]
        );

        $this->post($this->storeRoute, $postData)
            ->followRedirects()
            ->seePageIs($this->createRoute)
            ->seeElement('label[role="alert"][for="disabled"]')
        ;
    }

    public function testDisablingTraderRevokesItsUsersAccessAndRefreshTokens(): void
    {
        $user = factory(User::class)->create();
        $this->trader->users()->attach($user->id);

        // Passport 13 only relates tokens whose client exists for the user's provider
        $client = app(ClientRepository::class)->createPasswordGrantClient(
            name: 'Test Password Grant Client',
            provider: 'users',
        );

        $accessTokenId = Str::uuid()->toString();
        $refreshTokenId = Str::uuid()->toString();
        $now = now();

        DB::table('oauth_access_tokens')->insert([
            'id' => $accessTokenId,
            'user_id' => $user->id,
            'client_id' => $client->id,
            'name' => 'test token',
            'scopes' => '[]',
            'revoked' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => $refreshTokenId,
            'access_token_id' => $accessTokenId,
            'revoked' => false,
            'expires_at' => $now->copy()->addYear(),
        ]);

        $this->actingAs($this->adminUser, 'admin')
            ->visit($this->createRoute)
            ->assertResponseOk();

        $this->post($this->storeRoute, array_merge(
            $this->postData,
            [
                'disabled' => true,
                '_token' => session('_token'),
            ]
        ));

        $this->assertTrue((bool) DB::table('oauth_access_tokens')
            ->where('id', $accessTokenId)
            ->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')
            ->where('id', $refreshTokenId)
            ->value('revoked'));
    }
}
