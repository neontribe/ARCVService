<?php

namespace Tests\Feature\Store;

use Tests\StoreTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Centre;
use App\CentreUser;
use Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use URL;

class LoginPageTest extends StoreTestCase
{
    use RefreshDatabase;

    private $centreUser = null;
    private $centre = null;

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

        // Create a deleted CentreUser
        $this->deletedcu = factory(CentreUser::class)->create([
            'name' => "testman",
            'email' => "deletedtestman@test.co.uk",
            "password" => bcrypt('deleted_user_pass'),
            'deleted_at' => date("Y-m-d H:i:s")
        ]);
    }


    public function testItShowsALoginPageWhenRouted(): void
    {
        $this->visit(URL::route('store.login'))
            ->assertResponseStatus(200)
            ->assertResponseOK()
            ->seeInElement('title', 'Login')
        ;
    }


    public function testItDoesNotShowTheLoggedInUserDetails(): void
    {
        $this->visit(URL::route('store.login'))
            ->dontSee($this->centreUser->name)
            ->dontSee($this->centreUser->centre->name)
        ;
    }


    public function testItShowsAForgotPasswordLink(): void
    {
        $this->visit(URL::route('store.login'))
            ->see('href="' . route('store.password.request') . '"')
        ;
    }


    public function testItShowsAUsernameInputBox(): void
    {
        $this->visit(URL::route('store.login'))
            ->seeElement('input[id=email]')
        ;
    }


    public function testItShowsAPasswordInputBox(): void
    {
        $this->visit(URL::route('store.login'))
            ->seeElement('input[id=password]')
        ;
    }


    public function testItDoesNotShowTheAuthUserMastheadWithLogoutLink(): void
    {
        $this->visit(URL::route('store.login'))
            ->dontSee('href="' . route('store.login') . '"')
        ;
    }


    public function testItAllowsAValidUserToLogin(): void
    {
        $this->visit(URL::route('store.login'))
            ->type('testuser@example.com', 'email')
            ->type('test_user_pass', 'password')
            ->press('Log In')
            ->seePageIs(URL::route('store.dashboard'))
        ;
    }


    public function testItForbidsAnInvalidUserToLogin(): void
    {
        $this->visit(URL::route('store.login'))
            ->type('notauser@example.com', 'email')
            ->type('bad_user_pass', 'password')
            ->press('Log In')
            ->seePageIs(URL::route('store.login'))
            ->see(trans('auth.failed'))
        ;
    }


    public function testItForbidsADeletedUserToLogin(): void
    {
        $this->visit(URL::route('store.login'))
            ->type($this->deletedcu->email, 'email')
            ->type('deleted_user_pass', 'password')
            ->press('Log In')
            ->seePageIs(URL::route('store.login'))
            ->see(trans('auth.failed'))
        ;
    }


    public function testItRequiresAPasswordToLogin(): void
    {
        $this->visit(URL::route('store.login'))
            ->type('testuser@example.com', 'email')
            ->press('Log In')
            ->seePageIs(URL::route('store.login'))
            ->see(trans('validation.required', ['attribute' => "password"]));
        ;
    }


    public function testItRequiresAnEmailToLogin(): void
    {
        $this->visit(URL::route('store.login'))
            ->type('test_user_pass', 'password')
            ->press('Log In')
            ->seePageIs(URL::route('store.login'))
            ->see(trans('validation.required', ['attribute' => "email"]));
    }

    public function testItShowsACookieNotice(): void
    {
        $this->visit(URL::route('store.login'))
            ->see('cookie-agree')
            ->see(config('arc.links.privacy_policy'))
            ->see('cookie-notice')
        ;
    }

    public function testLogoutCyclesTheRememberTokenAndExpiresTheRecallerCookie(): void
    {
        $this->post(URL::route('store.login'), [
            'email' => 'testuser@example.com',
            'password' => 'test_user_pass',
            'remember' => '1',
        ]);
        $this->assertTrue(Auth::guard('store')->check());

        // The browser sends back the (encrypted) recaller cookie it was given at login.
        $recallerName = Auth::guard('store')->getRecallerName();
        $loginRecaller = collect($this->response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === $recallerName);
        $this->assertNotNull($loginRecaller, 'The recaller cookie was not set on login');

        $tokenBeforeLogout = $this->centreUser->fresh()->remember_token;
        $this->assertNotEmpty($tokenBeforeLogout);

        $this->call('POST', URL::route('store.logout'), [], [$recallerName => $loginRecaller->getValue()]);

        $this->assertTrue(Auth::guard('store')->guest());
        $this->assertNotSame($tokenBeforeLogout, $this->centreUser->fresh()->remember_token);

        $recaller = collect($this->response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === $recallerName);
        $this->assertNotNull($recaller, 'The recaller cookie was not sent on logout');
        $this->assertTrue($recaller->isCleared(), 'The recaller cookie was not expired on logout');
    }

    public function testLockoutBlocksACorrectPassword(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(URL::route('store.login'), [
                'email' => 'testuser@example.com',
                'password' => 'wrong_user_pass',
            ]);
        }

        $this->post(URL::route('store.login'), [
            'email' => 'testuser@example.com',
            'password' => 'test_user_pass',
        ]);

        $this->assertTrue(Auth::guard('store')->guest());
        $this->assertSessionHasErrors('email');
        $this->assertStringStartsWith(
            Str::before(trans('auth.throttle'), ':seconds'),
            session('errors')->first('email')
        );
    }

    public function testASuccessfulLoginClearsTheAttemptCounter(): void
    {
        $throttleKey = 'testuser@example.com|127.0.0.1';

        for ($i = 0; $i < 4; $i++) {
            $this->post(URL::route('store.login'), [
                'email' => 'testuser@example.com',
                'password' => 'wrong_user_pass',
            ]);
        }
        $this->assertSame(4, RateLimiter::attempts($throttleKey));

        $this->post(URL::route('store.login'), [
            'email' => 'testuser@example.com',
            'password' => 'test_user_pass',
        ]);
        $this->assertTrue(Auth::guard('store')->check());
        $this->assertSame(0, RateLimiter::attempts($throttleKey));

        $this->post(URL::route('store.logout'));

        for ($i = 0; $i < 4; $i++) {
            $this->post(URL::route('store.login'), [
                'email' => 'testuser@example.com',
                'password' => 'wrong_user_pass',
            ]);
        }

        $this->post(URL::route('store.login'), [
            'email' => 'testuser@example.com',
            'password' => 'test_user_pass',
        ])->assertRedirectedToRoute('store.dashboard');
        $this->assertTrue(Auth::guard('store')->check());
    }
}
