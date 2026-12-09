<?php

namespace Tests\Feature\Store;

use App\Centre;
use App\CentreUser;
use Auth;
use Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Password;
use Tests\StoreTestCase;
use URL;

class ResetPasswordTest extends StoreTestCase
{
    use RefreshDatabase;

    private $centreUser;

    public function setUp(): void
    {
        parent::setUp();

        $centre = factory(Centre::class)->create();
        $this->centreUser = factory(CentreUser::class)->create([
            'email' => 'testuser@example.com',
            'password' => bcrypt('test_user_pass'),
        ]);
        $this->centreUser->centres()->attach($centre->id, ['homeCentre' => true]);
    }

    public function testAResetUpdatesThePasswordWithoutLoggingIn(): void
    {
        $token = Password::broker('store_users')->createToken($this->centreUser);

        // The reset form posts to the same URI as the link request form.
        $this->post(URL::route('store.password.request'), [
            'token' => $token,
            'email' => 'testuser@example.com',
            'password' => 'N3w_user_pass!',
            'password_confirmation' => 'N3w_user_pass!',
        ]);

        $this->assertRedirectedToRoute('store.login');
        $this->assertSessionHas('status', trans('passwords.reset'));
        $this->assertTrue(Hash::check('N3w_user_pass!', $this->centreUser->fresh()->password));

        $this->assertTrue(Auth::guard('store')->guest());
        $this->assertTrue(Auth::guard('web')->guest());
    }
}
