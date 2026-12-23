<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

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
    protected $redirectTo = '/dashboard'; // change this to set the redirect after authenticated

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }

    /** There is no separate login page: login is a pop-up on the home page. */
    public function showLoginForm()
    {
        return redirect('/?login=1');
    }

    /** Only active users may sign in (the Employer deactivates people on Team & roles). */
    protected function attemptLogin(Request $request)
    {
        return $this->guard()->attempt([...$this->credentials($request), 'active' => true], $request->boolean('remember'));
    }

    public function login(Request $request)
    {
        $this->validateLogin($request);

        // Check for too many login attempts
        if (method_exists($this, 'hasTooManyLoginAttempts') &&
            $this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        if ($this->attemptLogin($request)) {
            if ($request->hasSession()) {
                $request->session()->put('auth.password_confirmed_at', time());
            }

            // Handle request that sends json response for AJAX login.
            // New session id after login (stops session fixation) and reset the failed-attempt counter;
            // the JSON path skipped both before.
            if ($request->wantsJson()) {
                $request->session()->regenerate();
                $this->clearLoginAttempts($request);

                return response()->json([
                    'redirect' => $this->redirectPath(),
                ]);
            }

            // Otherwise, proceed with the default login response
            return $this->sendLoginResponse($request);
        }

        // Increment login attempts if the login was unsuccessful
        $this->incrementLoginAttempts($request);

        // Right password but switched off: say so, rather than "wrong password".
        $user = User::where('email', $request->input($this->username()))->first();
        $message = $user && ! $user->active && Hash::check((string) $request->input('password'), $user->password)
            ? 'This account has been deactivated. Ask the owner to turn it back on.'
            : trans('auth.failed');

        // Handle failed login attempt with AJAX
        if ($request->wantsJson()) {
            return response()->json([
                'errors' => [
                    $this->username() => [$message],
                ],
            ], 422);
        }

        // Otherwise, proceed with the default failed login response
        return $this->sendFailedLoginResponse($request);
    }
}
