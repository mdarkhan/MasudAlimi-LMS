<?php

namespace App\Http\Middleware;

use App\Services\Settings\Appearance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the super admin's chosen design before any view renders. Global (not only the web group) so
 * error pages such as a 404 wear the same design as the rest of the site.
 */
class ApplyAppearance
{
    public function __construct(private readonly Appearance $appearance) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->appearance->apply();

        return $next($request);
    }
}
