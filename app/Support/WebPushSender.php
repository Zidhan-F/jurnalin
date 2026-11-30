<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PushSubscription;
use App\Models\User;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Kirim notifikasi push ke HP pengguna. Isi hanya judul singkat dan tautan dalam aplikasi
 * (bisa tampil di layar kunci, jadi tanpa nilai atau data sensitif). Data langganan dibaca
 * selama konteks sekolah masih aktif; pengiriman dilakukan setelah respons dikirim.
 */
final class WebPushSender
{
    public static function enabled(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public static function toUser(User $user, string $title, ?string $url = null): void
    {
        if (! self::enabled() || $user->school_id === null) {
            return;
        }
        try {
            $subs = PushSubscription::query()->where('user_id', $user->id)->get(['id', 'endpoint', 'public_key', 'auth_token'])
                ->map(fn ($s) => ['endpoint' => $s->endpoint, 'public_key' => $s->public_key, 'auth_token' => $s->auth_token])->all();
        } catch (Throwable $e) {
            report($e);

            return;
        }
        if ($subs === []) {
            return;
        }
        $payload = (string) json_encode(['title' => mb_substr($title, 0, 120), 'url' => self::safeUrl($url)], JSON_UNESCAPED_UNICODE);
        $schoolId = $user->school_id;
        $send = fn () => self::send($subs, $payload, $schoolId);
        app()->runningInConsole() ? $send() : dispatch($send)->afterResponse();
    }

    /** Hanya tautan dalam aplikasi; selain itu diarahkan ke halaman notifikasi. */
    public static function safeUrl(?string $url): string
    {
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/notifikasi';
    }

    /** @param list<array{endpoint:string, public_key:string, auth_token:string}> $subs */
    private static function send(array $subs, string $payload, string $schoolId): void
    {
        try {
            $push = new WebPush(['VAPID' => [
                'subject' => (string) config('services.webpush.subject'),
                'publicKey' => (string) config('services.webpush.public_key'),
                'privateKey' => (string) config('services.webpush.private_key'),
            ]], ['TTL' => 3600, 'urgency' => 'normal']);
            foreach ($subs as $s) {
                $push->queueNotification(Subscription::create(['endpoint' => $s['endpoint'], 'publicKey' => $s['public_key'], 'authToken' => $s['auth_token']]), $payload);
            }
            $expired = [];
            foreach ($push->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    $expired[] = hash('sha256', $report->getEndpoint());
                }
            }
            if ($expired !== []) {
                TenantContext::runInSchoolScope($schoolId, fn () => PushSubscription::query()->whereIn('endpoint_hash', $expired)->delete());
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
