<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun dengan kata sandi awal (mis. admin pertama dari seeder produksi) dialihkan ke pengaturan keamanan sampai menggantinya (T1-13). */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // hasAttribute: model baru dari factory/registrasi belum memuat kolom bawaan database.
        if ($user !== null && $user->hasAttribute('must_change_password') && $user->must_change_password) {
            return redirect()->route('security.edit')->with('status', __('auth.password_change_required'));
        }

        return $next($request);
    }
}
