<?php

namespace App\Http\Middleware;

use App\Actions\Fortify\VerifyRecaptcha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the CAPTCHA on the server for the forms that create accounts or send emails. The page asks for it too, but a
 * bot that calls the address directly never opens the page. Signing in has its own check (FortifyServiceProvider).
 */
class RequireRecaptcha
{
    private const PATHS = ['register', 'forgot-password'];

    public function __construct(private readonly VerifyRecaptcha $recaptcha) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $request->isMethod('POST') && in_array($request->path(), self::PATHS, true)
            ? $this->recaptcha->handle($request, $next)
            : $next($request);
    }
}
