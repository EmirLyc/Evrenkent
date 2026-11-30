<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Faz I6 — askıya alınan hesabın açık oturumu bir sonraki istekte düşer (veritabanı oturumları
 * askıya alınırken zaten siliniyor; bu, "beni hatırla" ve diğer oturum sürücüleri için emniyet).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, 'Hesabınız askıya alınmıştır.');
            }

            return redirect()->route('login')->withErrors(['email' => self::message($user)]);
        }

        return $next($request);
    }

    public static function message(User $user): string
    {
        return $user->suspended_until
            ? 'Hesabınız '.$user->suspended_until->translatedFormat('j F Y').' tarihine kadar askıya alınmıştır.'
            : 'Hesabınız askıya alınmıştır.';
    }
}
