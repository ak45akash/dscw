<?php

namespace App\Services;

use App\Models\Booking;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayService
{
    private const API_BASE = 'https://api.razorpay.com/v1';

    public function __construct(private SettingsService $settings) {}

    public function isEnabled(): bool
    {
        $enabled = (bool) $this->settings->get('payment', 'razorpay_enabled', false);

        return $enabled && $this->hasApiKeys();
    }

    /** API keys present, regardless of the checkout enable flag (refunds/webhooks). */
    public function hasApiKeys(): bool
    {
        return filled($this->keyId()) && filled($this->keySecret());
    }

    public function keyId(): ?string
    {
        return config('services.razorpay.key')
            ?: $this->settings->get('payment', 'razorpay_key_id')
            ?: null;
    }

    public function keySecret(): ?string
    {
        return config('services.razorpay.secret') ?: null;
    }

    public function webhookSecret(): ?string
    {
        return config('services.razorpay.webhook_secret') ?: null;
    }

    /**
     * @return array{id: string, amount: int, currency: string}
     */
    public function createOrder(Booking $booking): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('Online payments are not configured.');
        }

        $response = $this->api()
            ->post(self::API_BASE.'/orders', [
                'amount' => (int) round($booking->onlinePayableAmount() * 100),
                'currency' => 'INR',
                'receipt' => $booking->reference,
                'notes' => [
                    'booking_reference' => $booking->reference,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Razorpay order creation failed: '.$this->errorMessage($response));
        }

        $data = $response->json();

        return [
            'id' => $data['id'],
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'INR',
        ];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = $this->keySecret();

        if (! $secret || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);

        return hash_equals($expected, $signature);
    }

    /** Razorpay signs the exact raw webhook body with the webhook secret. */
    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $secret = $this->webhookSecret();

        if (! $secret || ! $signature) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Refund of the amount actually collected online (the advance, which
     * may be partial — never more than the customer paid).
     *
     * @return array{id: string, status: string, amount: int}
     */
    public function refund(Booking $booking, ?float $amount = null): array
    {
        $amount ??= $booking->collectedAmount();
        $amount = max(0.0, min($booking->collectedAmount(), $amount));
        if (! $this->hasApiKeys()) {
            throw new RuntimeException(
                'Razorpay is not configured (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET missing), so the refund cannot be sent. '
                .'Set the keys in .env or refund manually from the Razorpay dashboard.'
            );
        }

        if (! $booking->razorpay_payment_id) {
            throw new RuntimeException('This booking has no Razorpay payment to refund.');
        }

        $response = $this->api()
            ->post(self::API_BASE.'/payments/'.urlencode($booking->razorpay_payment_id).'/refund', [
                'amount' => (int) round($amount * 100),
                'notes' => [
                    'booking_reference' => $booking->reference,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Razorpay refund failed: '.$this->errorMessage($response));
        }

        $data = $response->json();

        return [
            'id' => $data['id'],
            'status' => $data['status'] ?? Booking::REFUND_PENDING,
            'amount' => (int) ($data['amount'] ?? round($amount * 100)),
        ];
    }

    private function api()
    {
        return Http::withBasicAuth((string) $this->keyId(), (string) $this->keySecret())
            ->acceptJson()
            ->timeout(20);
    }

    private function errorMessage(Response $response): string
    {
        $description = $response->json('error.description');

        return is_string($description) && $description !== ''
            ? $description
            : 'HTTP '.$response->status();
    }
}
