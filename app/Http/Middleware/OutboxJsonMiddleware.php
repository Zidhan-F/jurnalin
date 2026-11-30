<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiriman dari kotak keluar offline (header X-Outbox) dijawab JSON singkat, bukan redirect,
 * supaya HP tahu kiriman berhasil atau gagal. Pesan sukses tetap disimpan untuk halaman berikutnya.
 */
final class OutboxJsonMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->header('X-Outbox') !== '1' || ! $response instanceof RedirectResponse) {
            return $response;
        }
        $session = $request->session();
        $errors = $session->get('errors');
        if ($errors && $errors->any()) {
            $message = $errors->first();
            $session->forget(['errors', '_old_input']);

            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return response()->json(['ok' => true, 'message' => (string) $session->get('status', 'Terkirim.')]);
    }
}
