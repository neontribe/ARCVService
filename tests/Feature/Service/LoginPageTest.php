<?php

namespace Tests\Feature\Service;

use App\AdminUser;
use Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\StoreTestCase;
use URL;

class LoginPageTest extends StoreTestCase
{
    use RefreshDatabase;

    private $adminUser;

    public function setUp(): void
    {
        parent::setUp();

        $this->adminUser = factory(AdminUser::class)->create([
            'email' => 'testadmin@example.com',
            'password' => bcrypt('test_admin_pass'),
        ]);
    }

    public function testLogoutCyclesTheRememberTokenAndExpiresTheRecallerCookie(): void
    {
        $this->post(URL::route('admin.login'), [
            'email' => 'testadmin@example.com',
            'password' => 'test_admin_pass',
            'remember' => '1',
        ]);
        $this->assertTrue(Auth::guard('admin')->check());

        // The browser sends back the (encrypted) recaller cookie it was given at login.
        $recallerName = Auth::guard('admin')->getRecallerName();
        $loginRecaller = collect($this->response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === $recallerName);
        $this->assertNotNull($loginRecaller, 'The recaller cookie was not set on login');

        $tokenBeforeLogout = $this->adminUser->fresh()->remember_token;
        $this->assertNotEmpty($tokenBeforeLogout);

        $this->call('POST', URL::route('admin.logout'), [], [$recallerName => $loginRecaller->getValue()]);

        $this->assertTrue(Auth::guard('admin')->guest());
        $this->assertNotSame($tokenBeforeLogout, $this->adminUser->fresh()->remember_token);

        $recaller = collect($this->response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === $recallerName);
        $this->assertNotNull($recaller, 'The recaller cookie was not sent on logout');
        $this->assertTrue($recaller->isCleared(), 'The recaller cookie was not expired on logout');
    }

    public function testLockoutBlocksACorrectPassword(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(URL::route('admin.login'), [
                'email' => 'testadmin@example.com',
                'password' => 'wrong_admin_pass',
            ]);
        }

        $this->post(URL::route('admin.login'), [
            'email' => 'testadmin@example.com',
            'password' => 'test_admin_pass',
        ]);

        $this->assertTrue(Auth::guard('admin')->guest());
        $this->assertSessionHasErrors('email');
        $this->assertStringStartsWith(
            Str::before(trans('auth.throttle'), ':seconds'),
            session('errors')->first('email')
        );
    }

    public function testASuccessfulLoginClearsTheAttemptCounter(): void
    {
        $throttleKey = 'testadmin@example.com|127.0.0.1';

        for ($i = 0; $i < 4; $i++) {
            $this->post(URL::route('admin.login'), [
                'email' => 'testadmin@example.com',
                'password' => 'wrong_admin_pass',
            ]);
        }
        $this->assertSame(4, RateLimiter::attempts($throttleKey));

        $this->post(URL::route('admin.login'), [
            'email' => 'testadmin@example.com',
            'password' => 'test_admin_pass',
        ]);
        $this->assertTrue(Auth::guard('admin')->check());
        $this->assertSame(0, RateLimiter::attempts($throttleKey));

        $this->post(URL::route('admin.logout'));

        for ($i = 0; $i < 4; $i++) {
            $this->post(URL::route('admin.login'), [
                'email' => 'testadmin@example.com',
                'password' => 'wrong_admin_pass',
            ]);
        }

        $this->post(URL::route('admin.login'), [
            'email' => 'testadmin@example.com',
            'password' => 'test_admin_pass',
        ])->assertRedirectedToRoute('admin.dashboard');
        $this->assertTrue(Auth::guard('admin')->check());
    }
}
