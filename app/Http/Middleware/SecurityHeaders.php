<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Add the security headers, with a fresh CSP nonce for every request.
     *
     * Scripts need the nonce, so an injected <script> never runs. Two allowances:
     * 'unsafe-eval' because Alpine (inside Livewire) builds its expressions with
     * new Function(), and the kit's inline x-data objects (async methods, arrow
     * functions) are beyond Livewire's csp_safe parser; style 'unsafe-inline'
     * because Flux renders style="" attributes, and a style nonce would block them.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        header_remove('X-Powered-By');

        $response->headers->add([
            'Content-Security-Policy' => $this->policy($nonce),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ]);

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // The Vite dev server (npm run dev) serves scripts, styles and HMR from its own origin.
        $dev = Vite::isRunningHot() ? ' '.trim((string) file_get_contents(Vite::hotFile())) : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$dev}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: blob:",
            "font-src 'self' data:{$dev}",
            "connect-src 'self'".($dev === '' ? '' : $dev.' '.str_replace('http', 'ws', trim($dev))),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
