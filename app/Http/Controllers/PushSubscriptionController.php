<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Simpan atau hapus langganan push perangkat milik pengguna yang sedang masuk. */
final class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $user = $request->user();
        abort_if($user->school_id === null, 403);

        $hash = hash('sha256', $data['endpoint']);
        // Perangkat yang sama dipakai akun lain di sekolah ini: langganan dipindah ke akun yang sedang masuk.
        PushSubscription::query()->where('endpoint_hash', $hash)->delete();
        PushSubscription::query()->create([
            'school_id' => $user->school_id, 'user_id' => $user->id, 'endpoint' => $data['endpoint'], 'endpoint_hash' => $hash,
            'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true, 'message' => 'Notifikasi aktif di perangkat ini.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        PushSubscription::query()->where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['ok' => true, 'message' => 'Notifikasi dimatikan di perangkat ini.']);
    }
}
