<?php

namespace Tests\Feature\Service;

use App\AdminUser;
use Auth;
use Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Password;
use Tests\StoreTestCase;
use URL;

class ResetPasswordTest extends StoreTestCase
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

    public function testAResetUpdatesThePasswordWithoutLoggingIn(): void
    {
        $token = Password::broker('admins')->createToken($this->adminUser);
        $tokenBeforeReset = $this->adminUser->fresh()->remember_token;

        // The reset form posts to the same URI as the link request form.
        $this->post(URL::route('admin.password.request'), [
            'token' => $token,
            'email' => 'testadmin@example.com',
            'password' => 'N3w_admin_pass!',
            'password_confirmation' => 'N3w_admin_pass!',
        ]);

        $this->assertTrue(Auth::guard('admin')->guest());
        $this->assertTrue(Auth::guard('web')->guest(), 'The reset logged the admin into the web guard');

        $admin = $this->adminUser->fresh();
        $this->assertTrue(Hash::check('N3w_admin_pass!', $admin->password));
        $this->assertNotSame($tokenBeforeReset, $admin->remember_token);

        $this->assertRedirectedToRoute('admin.login');
        $this->assertSessionHas('status', trans('passwords.reset'));

        $this->followRedirects()
            ->seeRouteIs('admin.login')
            ->see(trans('passwords.reset'));
    }

    public function testAnInvalidTokenDoesNotChangeThePassword(): void
    {
        $this->post(URL::route('admin.password.request'), [
            'token' => 'not-a-valid-token',
            'email' => 'testadmin@example.com',
            'password' => 'N3w_admin_pass!',
            'password_confirmation' => 'N3w_admin_pass!',
        ]);

        $this->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('test_admin_pass', $this->adminUser->fresh()->password));
        $this->assertTrue(Auth::guard('admin')->guest());
        $this->assertTrue(Auth::guard('web')->guest());
    }
}
