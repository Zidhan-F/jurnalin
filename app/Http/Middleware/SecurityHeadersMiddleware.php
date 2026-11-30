<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web.
 * CSP masih mengizinkan skrip inline dan 'unsafe-eval' karena Alpine (build standar) dan beberapa skrip
 * kecil di halaman memerlukannya; sumber eksternal tetap dibatasi ke ubin peta OpenStreetMap.
 * Saat `npm run dev` (Vite hot) CSP dilewati supaya server dev lokal tetap bisa dimuat.
 */
final class SecurityHeadersMiddleware
{
    private const CSP = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob: https://*.tile.openstreetmap.org",
        "font-src 'self'",
        "connect-src 'self'",
        "media-src 'self' blob:",
        "worker-src 'self'",
        "manifest-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Kamera (swafoto), lokasi (presensi), dan mikrofon (isi jurnal dengan suara) hanya untuk situs ini.
        $headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(self), payment=(), usb=(), interest-cohort=()');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if (! $headers->has('Content-Security-Policy') && ! Vite::isRunningHot()) {
            $headers->set('Content-Security-Policy', implode('; ', self::CSP));
        }

        return $response;
    }
}
