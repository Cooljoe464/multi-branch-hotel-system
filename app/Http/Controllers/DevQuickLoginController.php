<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Navigation\NavigationBuilder;
use App\Support\DevBypass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DevQuickLoginController extends Controller
{
    public function __invoke(Request $request, NavigationBuilder $navigation): RedirectResponse
    {
        abort_unless(
            app()->environment(['local', 'testing']) && config()->boolean('auth.dev_bypass.enabled', false),
            404,
        );

        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()->where('email', (string) $validated['email'])->firstOrFail();

        abort_unless(DevBypass::allows($user), 403);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        return redirect($navigation->homeFor($user));
    }
}
