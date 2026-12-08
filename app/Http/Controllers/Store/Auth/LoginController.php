<?php

namespace App\Http\Controllers\Store\Auth;

use App\Http\Controllers\Controller;
use Auth;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Log;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/dashboard';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest:store')->except('logout');
    }

    /**
     * Show the login form.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function showLoginForm()
    {
        return view('store.auth.login');
    }

    /**
     * Get the guard to be used during authentication and logout.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard('store');
    }

    public function login(Request $request)
    {
        // Validate the form data
        $this->validate($request, [
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);
        // Throttle uses AuthenticatesUser trait's ThrottleLogins.
        // Default 5 attempts per minute per email+IP.
        // Checked before the password, so a locked-out client is refused.
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);
            return $this->sendLockoutResponse($request);
        }

        // Attempt to log the user in
        if ($this->guard()->attempt(
            ['email' => $request->email, 'password' => $request->password],
            $request->boolean('remember')
        )) {
            $request->session()->regenerate();
            $this->clearLoginAttempts($request);
            // if successful, then redirect to their intended location
            return redirect()->intended(route('store.dashboard'));
        }

        // Login has Failed - increment attempts.
        $this->incrementLoginAttempts($request);
        Log::info(
            'Attempt to login with wrong credentials by '
            . $request->email . ' on '
            . $request->ip()
        );

        // If unsuccessful, then redirect back to the login with the form data
        // along with a message indicating the problem.
        return redirect()
            ->route('store.login')
            ->withInput($request->all(['email', 'remember']))
            ->withErrors(['error_message' => trans('auth.failed')])
            ;
    }
}
