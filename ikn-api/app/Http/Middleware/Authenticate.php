<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Rute ber-auth yang tetap boleh dipakai customer yang wajib mengganti kata sandi (ASUMSI A-108):
     * baca sesi, keluar, dan dua jalur ganti kata sandi. Rute ber-auth lain menjawab 403 PASSWORD_CHANGE_REQUIRED.
     */
    public const PASSWORD_CHANGE_ALLOWED = [
        'api/v1/auth/me',
        'api/v1/auth/logout',
        'api/v1/customer/password/required-change',
        'api/v1/customer/profile/password',
    ];

    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        $user = $request->user();
        $route = $request->route();

        if ($user && method_exists($user, 'mustChangePassword') && $user->mustChangePassword()
            && ! in_array($route ? $route->uri() : $request->path(), self::PASSWORD_CHANGE_ALLOWED, true)) {
            throw new ApiException(403, 'PASSWORD_CHANGE_REQUIRED', __('account.password_change_required'));
        }
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            return route('login');
        }
    }
}
