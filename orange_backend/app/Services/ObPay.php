<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\{Cache, Http};

class ObPay
{
    private function client(): PendingRequest
    {
        if (!config('payments.obpay.key') || !config('payments.obpay.merchant_id')) {
            throw new \RuntimeException('ObPay credentials unavailable.');
        }

        return Http::baseUrl('https://obpay.online/api/public/v1')
            ->acceptJson()->withToken(config('payments.obpay.key'))
            ->withoutRedirecting()->connectTimeout(4)->timeout(12);
    }

    private function pingKey(): string
    {
        return 'obpay:verified:'.hash('sha256', config('payments.obpay.merchant_id').'|'.config('payments.obpay.key'));
    }

    public function ping(bool $force = false): void
    {
        if (!$force && Cache::has($this->pingKey())) return;
        Cache::forget($this->pingKey());
        $response = $this->client()->get('ping');
        if (!$response->ok() || $response->json('success') !== true
            || $response->json('data.live') !== true
            || (string)$response->json('data.merchant_id') !== (string)config('payments.obpay.merchant_id')) {
            throw new \RuntimeException('Cannot confirm ObPay merchant.');
        }
        Cache::put($this->pingKey(), now()->toIso8601String(), now()->addMinutes(15));
    }

    public function checks(bool $activation = true): array
    {
        $callback = parse_url((string)config('payments.obpay.callback_url'));
        return [
            'Merchant credentials' => filled(config('payments.obpay.key')) && filled(config('payments.obpay.merchant_id')),
            'Signed callback' => filled(config('payments.obpay.webhook_secret'))
                && ($callback['scheme'] ?? null) === 'https' && !empty($callback['host'])
                && ($callback['path'] ?? null) === '/api/payments/obpay/webhook'
                && !isset($callback['user']) && (!$activation || hash_equals(hash('sha256', config('payments.obpay.merchant_id').'|'.config('payments.obpay.webhook_secret')), (string)Cache::get('obpay:inbox:tested'))),
            'Worker heartbeat' => Cache::has('obpay:inbox:heartbeat'),
            'Deployment and finance approval' => config('payments.obpay.approved') === true,
        ];
    }

    public function ready(bool $activation = true): bool
    {
        return !in_array(false, $this->checks($activation), true);
    }

    public static function phone(?string $input): string
    {
        $number = preg_replace('/[\s-]/', '', (string)$input);
        if (!preg_match('/^(?:\+?256|0)(7[0-9]{8})$/D', $number, $parts)) {
            throw new \DomainException('Confirm a Ugandan mobile money number.');
        }
        return '256'.$parts[1];
    }

    public function submit(object $order, string $phone, string $name): array
    {
        $this->confirmMerchant($order);
        $response = $this->client()->post('collect', [
            'amount' => (int)$order->amount_minor,
            'currency' => 'UGX',
            'reference' => $order->provider_reference,
            'customer_name' => $name,
            'phone_number' => $phone,
            'callback_url' => config('payments.obpay.callback_url'),
            'description' => 'KETUA account top-up',
        ]);

        $data = $response->json('data', []);
        $prompt = $response->ok() && $response->json('success') === true
            && $response->json('duplicate') !== true && ($data['duplicate'] ?? false) !== true
            && ($data['reference'] ?? null) === $order->id && ($data['type'] ?? null) === 'collection'
            && ($data['currency'] ?? null) === 'UGX' && ($data['amount'] ?? null) === (int)$order->amount_minor
            && ($data['status'] ?? null) === 'pending' && ($data['prompt_sent'] ?? false) === true;
        $seconds = max(30, (int)$response->header('Retry-After'), (int)$response->json('retry_after'));
        return [
            'submission_state' => $prompt ? 'prompt_sent' : 'uncertain',
            'next_check_at' => now()->addSeconds(min(86400, $seconds)),
        ];
    }

    private function confirmMerchant(object $order): void
    {
        if ($order->currency_code !== 'UGX' || $order->id !== $order->provider_reference
            || !$order->provider_merchant || $order->provider_merchant !== (string)config('payments.obpay.merchant_id')) {
            throw new \DomainException('Merchant or reference mismatch.');
        }
        $this->ping();
    }

    public function verify(object $order): array
    {
        $this->confirmMerchant($order);
        $response = $this->client()->get('transactions/'.rawurlencode($order->provider_reference));
        if (!$response->ok() || $response->json('success') !== true) {
            throw new \RuntimeException('Verification unavailable.');
        }
        $data = $response->json('data');
        $amount = $data['amount'] ?? null;
        if (($data['reference'] ?? null) !== $order->provider_reference || ($data['type'] ?? null) !== 'collection'
            || ($data['currency'] ?? null) !== $order->currency_code
            || (!is_int($amount) && !is_string($amount)) || (string)$amount !== (string)$order->amount_minor
            || (isset($data['merchant_id']) && (string)$data['merchant_id'] !== $order->provider_merchant)) {
            throw new \DomainException('Payment details do not match.');
        }
        $status = match ($data['status'] ?? '') {
            'pending' => 0, 'success' => 1, 'failed' => 2,
            default => throw new \DomainException('Unrecognized provider response.'),
        };
        return [
            'merchant_reference' => $data['reference'], 'currency' => $data['currency'],
            'amount' => $amount, 'status_code' => $status,
            'fee_minor' => is_int($data['fee_amount'] ?? null) && $data['fee_amount'] >= 0 ? $data['fee_amount'] : null,
        ];
    }
}
