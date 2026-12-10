<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        $userRoles = [$this->normalizeRole($user->role)];

        if ($user->tipe_guru_id == 2 || ($user->tipeGuru && str_contains(strtolower($user->tipeGuru->nama_tipe), 'wakil kepala sekolah'))) {
            $userRoles[] = 'wakasek';
        }

        $allowedRoles = array_map(fn (string $role): string => $this->normalizeRole($role), $roles);

        if (empty(array_intersect($userRoles, $allowedRoles))) {
            abort(403, 'Unauthorized access.');
        }

        return $next($request);
    }

    private function normalizeRole(?string $role): string
    {
        $normalized = strtolower(trim((string) $role));

        return $normalized === 'superadmin' ? 'super admin' : $normalized;
    }
}
