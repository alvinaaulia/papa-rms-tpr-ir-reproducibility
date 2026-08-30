<?php

namespace App\Http\Middleware;

use App\Support\RoleNormalizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if ($request->routeIs('password.request', 'password.email', 'password.reset', 'password.update')) {
            return $next($request);
        }

        $guards = empty($guards) ? [null] : $guards;

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return redirect()->to($this->dashboardUrlForRole((string) Auth::guard($guard)->user()?->role));
            }
        }

        return $next($request);
    }

    private function dashboardUrlForRole(string $role): string
    {
        return match (RoleNormalizer::normalize($role)) {
            RoleNormalizer::EMPLOYEE => route('dashboard-employee'),
            RoleNormalizer::PROJECT_MANAGER => route('dashboard-PM'),
            RoleNormalizer::HRD => route('hrd.dashboard'),
            RoleNormalizer::DIRECTOR => route('dashboard-director'),
            default => url('/'),
        };
    }
}
