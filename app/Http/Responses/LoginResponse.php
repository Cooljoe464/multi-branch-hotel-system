<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Services\Navigation\NavigationBuilder;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * @param  Request  $request
     * @return Response
     */
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        return redirect()->intended($this->redirectPath($request));
    }

    /**
     * Each role lands on its own workspace home: platform owners without a
     * branch on the platform console, front desk on the front desk board,
     * housekeepers on housekeeping, and so on.
     *
     * @param  Request  $request
     */
    private function redirectPath($request): string
    {
        $user = $request->user();

        if ($user instanceof User) {
            return app(NavigationBuilder::class)->homeFor($user);
        }

        return Fortify::redirects('login');
    }
}
