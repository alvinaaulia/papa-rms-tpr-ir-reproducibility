<?php

namespace App\Http\Middleware;

use App\Support\RoleNormalizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        if (!Auth::check()) {
            return redirect('/login');
        }

        $user = Auth::user();
        if (RoleNormalizer::matches((string) ($user->role ?? ''), $roles)) {
            return $next($request);
        }

        abort(403, 'Akses tidak diizinkan untuk role Anda.');
    }
}
