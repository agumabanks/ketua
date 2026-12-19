<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};

final class ObPayWebhookController
{
    /** The signed body is a wake-up signal. Only the provider status API can settle an order. */
    public function __invoke(Request $request)
    {
        $secret = (string) config('payments.obpay.webhook_secret');
        $merchant = (string) config('payments.obpay.merchant_id');
        if ($secret === '' || $merchant === '' || !\Illuminate\Support\Facades\Schema::hasTable('obpay_webhook_events')) return response('', 503);
        $raw = $request->getContent();
        if (strlen($raw) > 65536) return response('', 413);
        $signature = (string) $request->header('X-ObPay-Signature');
        if (!preg_match('/^[a-f0-9]{64}$/iD', $signature)
            || !hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($signature))) {
            return response('', 401);
        }

        $body = json_decode($raw, true, 32);
        $event = $body['event'] ?? null;
        if (!is_string($event)) return response('', 422);
        if (!in_array($event, ['test.ping', 'collection.success', 'collection.failed'], true)) {
            return response()->noContent();
        }

        $ping = $event === 'test.ping';
        $ref = $body['data']['reference'] ?? null;
        $valid = is_string($ref) && preg_match('/^[a-zA-Z0-9_.:-]{1,40}$/D', $ref);
        $state = $ping ? 'done' : ($valid ? 'queued' : 'review');
        // Persist only what is needed for independent verification, never customer data.
        $digest = hash('sha256', $merchant."\0".$raw);
        $inbox = DB::table('obpay_webhook_events');
        $inserted = $inbox->insertOrIgnore([
            'digest' => $digest, 'event' => $event, 'reference' => !$ping && $valid ? $ref : null,
            'state' => $state, 'reason' => $state === 'review' ? 'missing_reference' : null,
            'next_attempt_at' => $state === 'queued' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (!$inserted && !$inbox->where('digest', $digest)->exists()) return response('', 503);
        if ($inserted && $ping) {
            Cache::put('obpay:inbox:tested', hash('sha256', $merchant.'|'.$secret), now()->addDays(7));
        }
        if ($inserted && $state === 'review') \Log::warning('Signed ObPay event missing a usable reference');
        return response()->noContent();
    }
}
