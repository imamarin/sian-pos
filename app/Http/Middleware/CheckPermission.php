<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Handle an incoming request.
     * Supports checking one or multiple permissions (OR logic: user must have at least one of the listed permissions).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // Pastikan katalog permission sudah tersinkron jika tabel masih menggunakan data seeder lama
        if (\App\Models\Permission::count() < count(\App\Models\Permission::catalog())) {
            \App\Models\Permission::ensureCatalogSeeded();
            $user->load('role.permissions');
        }

        if (!$user->hasPermission($permissions)) {
            abort(403, 'Akses Ditolak: Peran (' . ($user->role?->name ?? 'User') . ') Anda tidak memiliki izin untuk mengakses fitur ini.');
        }

        return $next($request);
    }
}
