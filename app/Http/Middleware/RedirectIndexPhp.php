<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /index.php and /index.php/quran are the same pages as / and /quran. Left open they made a second copy of the site whose
 * canonical and links all carried /index.php, so a visitor or crawler is sent to the real address for good.
 */
class RedirectIndexPhp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() && preg_match('#^/index\.php(?=[/?]|$)/*(.*)$#s', $request->getRequestUri(), $m)) {
            return redirect()->away($request->getSchemeAndHttpHost().'/'.$m[1], 301);
        }

        return $next($request);
    }
}
