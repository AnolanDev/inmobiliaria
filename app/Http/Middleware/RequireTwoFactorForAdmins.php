<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administrators must confirm two-factor authentication before using the
 * panel. Until they do, they are sent to the security settings, the only
 * page (with profile and appearance) they can open.
 */
class RequireTwoFactorForAdmins
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isAdmin() && $user->two_factor_confirmed_at === null) {
            return redirect()->route('security.edit')->with('two-factor-required', true);
        }

        return $next($request);
    }
}
