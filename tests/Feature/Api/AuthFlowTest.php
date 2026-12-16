<?php

namespace Tests\Feature\Api;

use App\AdminUser;
use App\Http\Middleware\VerifyCsrfToken;
use App\Market;
use App\Sponsor;
use App\Trader;
use App\User;
use DateInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * The market app's login -> use -> refresh -> logout flow, with real Passport bearer tokens.
 */
class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Trader $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $market = factory(Market::class)->create([
            'sponsor_id' => factory(Sponsor::class)->create()->id,
        ]);
        $this->trader = factory(Trader::class)->create(['market_id' => $market->id]);
        $this->user = factory(User::class)->create();
        $this->user->traders()->sync([$this->trader->id]);

        // Passport 13 stores hashed secrets; the plain one is only on the new client
        $client = app(ClientRepository::class)->createPasswordGrantClient(
            name: 'Test Password Grant Client',
            provider: 'users',
            confidential: true,
        );

        config([
            'passport.password_client' => (int) $client->id,
            'passport.password_client_secret' => $client->plainSecret,
        ]);
    }

    private function login(): array
    {
        $response = $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ])->assertOk()->assertJsonStructure(['access_token', 'expires_in', 'refresh_token']);

        $this->forgetGuards();

        return $response->json();
    }

    private function refresh(?string $refreshToken): TestResponse
    {
        $response = $this->postJson(
            route('api.login.refresh'),
            $refreshToken === null ? [] : ['refresh_token' => $refreshToken]
        );
        $this->forgetGuards();

        return $response;
    }

    private function getTraders(?string $accessToken): TestResponse
    {
        $headers = $accessToken === null ? [] : ['Authorization' => 'Bearer ' . $accessToken];
        $response = $this->getJson(route('api.traders'), $headers);
        $this->forgetGuards();

        return $response;
    }

    private function logout(?string $accessToken): TestResponse
    {
        $headers = $accessToken === null ? [] : ['Authorization' => 'Bearer ' . $accessToken];
        $response = $this->postJson(route('api.logout'), [], $headers);
        $this->forgetGuards();

        return $response;
    }

    /**
     * The guard caches the user between requests in one test.
     */
    private function forgetGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function testLoginTokenWorksOnProtectedRoute(): void
    {
        $tokens = $this->login();

        $this->getTraders($tokens['access_token'])
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->trader->id);
    }

    public function testLoginEligibilityQueryDoesNotGroupUserRecords(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->login();

        $eligibilityQuery = collect($queries)->first(fn ($sql) => str_contains($sql, 'trader_user'));
        $this->assertNotNull($eligibilityQuery);
        $this->assertStringNotContainsString('group by', strtolower($eligibilityQuery));
    }

    public function testLoginRequiresAnEnabledTrader(): void
    {
        $this->trader->update(['disabled_at' => now()]);

        $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ])->assertUnauthorized()->assertJsonPath('error', 'invalid_credentials');

        $this->user->traders()->detach();
        $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ])->assertUnauthorized()->assertJsonPath('error', 'invalid_credentials');
    }

    public function testLoginRejectsDeletedTraders(): void
    {
        $this->trader->delete();

        $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ])->assertUnauthorized()->assertJsonPath('error', 'invalid_credentials');
    }

    public function testProtectedRouteRejectsMissingOrJunkToken(): void
    {
        $this->getTraders(null)->assertUnauthorized();
        $this->getTraders('not-a-real-token')->assertUnauthorized();
    }

    /**
     * Pins the refresh-response bug in KNOWN_ISSUES.md: LoginController::refresh() wraps the
     * proxy's JsonResponse in response()->json(), so the tokens arrive under "original".
     */
    public function testRefreshIssuesNewWorkingTokens(): void
    {
        $tokens = $this->login();

        $response = $this->refresh($tokens['refresh_token'])
            ->assertOk()
            ->assertJsonStructure(['headers', 'original' => ['access_token', 'expires_in', 'refresh_token']])
            ->assertJsonMissingPath('access_token');

        $this->assertNotEquals($tokens['access_token'], $response->json('original.access_token'));
        $this->assertNotEquals($tokens['refresh_token'], $response->json('original.refresh_token'));

        $this->getTraders($response->json('original.access_token'))->assertOk();
    }

    /**
     * Pins the refresh-response bug in KNOWN_ISSUES.md: a rejected refresh returns 200
     * with {"headers":{}} rather than the OAuth error and its 4xx status.
     */
    private function assertRefreshRejected(TestResponse $response): void
    {
        $response->assertOk()->assertExactJson(['headers' => []]);
    }

    public function testRefreshTokenCannotBeReused(): void
    {
        $tokens = $this->login();

        $this->refresh($tokens['refresh_token'])->assertJsonPath('original.expires_in', 86400);

        $this->assertRefreshRejected($this->refresh($tokens['refresh_token']));
    }

    public function testRefreshWithBadOrMissingToken(): void
    {
        $this->assertRefreshRejected($this->refresh('not-a-real-refresh-token'));
        $this->assertRefreshRejected($this->refresh(null));
    }

    /**
     * Pins the cookie bug in KNOWN_ISSUES.md: LoginProxy queues an HttpOnly refresh_token
     * cookie, but the api middleware group has no AddQueuedCookiesToResponse, so it is never sent.
     */
    public function testLoginDoesNotSendQueuedRefreshTokenCookie(): void
    {
        $response = $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ])->assertOk();

        $this->assertNull($response->getCookie('refresh_token', false));
    }

    public function testLogoutRevokesAccessAndRefreshTokens(): void
    {
        $tokens = $this->login();

        $this->assertEquals(1, DB::table('oauth_access_tokens')->where('revoked', false)->count());
        $this->assertEquals(1, DB::table('oauth_refresh_tokens')->where('revoked', false)->count());

        $this->logout($tokens['access_token'])->assertNoContent();

        $this->assertEquals(0, DB::table('oauth_access_tokens')->where('revoked', false)->count());
        $this->assertEquals(0, DB::table('oauth_refresh_tokens')->where('revoked', false)->count());

        $this->getTraders($tokens['access_token'])->assertUnauthorized();
        $this->assertRefreshRejected($this->refresh($tokens['refresh_token']));
    }

    public function testLogoutWithoutTokenIsUnauthorized(): void
    {
        $this->logout(null)->assertUnauthorized();
    }

    public function testExpiredAccessTokenIsRejected(): void
    {
        // oauth2-server checks expiry against the system clock, so travel() can't be used;
        // issue a token that expired an hour ago instead.
        $expired = new DateInterval('PT1H');
        $expired->invert = 1;
        Passport::tokensExpireIn($expired);

        $tokens = $this->login();

        $this->getTraders($tokens['access_token'])->assertUnauthorized();
    }

    public function testDisablingTraderRevokesItsUsersTokens(): void
    {
        $tokens = $this->login();
        $accessId = DB::table('oauth_access_tokens')->where('user_id', $this->user->id)->value('id');
        $refreshId = DB::table('oauth_refresh_tokens')->where('access_token_id', $accessId)->value('id');

        $this->actingAs(factory(AdminUser::class)->create(), 'admin')
            ->withoutMiddleware(VerifyCsrfToken::class)
            ->put(route('admin.traders.update', ['id' => $this->trader->id]), [
                'market' => $this->trader->market_id,
                'name' => $this->trader->name,
                'disabled' => '1',
                'users' => [['name' => $this->user->name, 'email' => $this->user->email]],
            ])
            ->assertRedirect(route('admin.traders.index'));
        $this->forgetGuards();

        $this->assertNotNull($this->trader->fresh()->disabled_at);
        $this->assertDatabaseHas('oauth_access_tokens', ['id' => $accessId, 'revoked' => true]);
        $this->assertDatabaseHas('oauth_refresh_tokens', ['id' => $refreshId, 'revoked' => true]);
        $this->getTraders($tokens['access_token'])->assertUnauthorized();
        $this->assertRefreshRejected($this->refresh($tokens['refresh_token']));
    }
}
