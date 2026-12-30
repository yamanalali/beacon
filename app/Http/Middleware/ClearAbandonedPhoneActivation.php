<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\PhoneActivationController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Drop an unfinished phone activation when the visitor leaves the account form. */
class ClearAbandonedPhoneActivation
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->has(PhoneActivationController::SESSION_ENTERPRISE) && ! $this->keepsDraft($request)) {
            PhoneActivationController::abandon($request);
        }

        return $next($request);
    }

    private function keepsDraft(Request $request): bool
    {
        return $request->is('activate/account');
    }
}
