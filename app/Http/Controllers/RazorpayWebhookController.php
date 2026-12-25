<?php

namespace App\Http\Controllers;

use App\Services\BookingService;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        private RazorpayService $razorpay,
        private BookingService $bookings,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->razorpay->webhookSecret()) {
            Log::warning('Razorpay webhook received but RAZORPAY_WEBHOOK_SECRET is not configured.');

            return response()->json(['message' => 'Webhook not configured.'], 503);
        }

        // Signature is over the exact raw body; never verify against
        // re-encoded JSON.
        $signature = $request->header('X-Razorpay-Signature');

        if (! $this->razorpay->verifyWebhookSignature($request->getContent(), $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $payload = $request->json()->all();

        if (! is_array($payload) || empty($payload['event'])) {
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        $this->bookings->handleRazorpayWebhook($payload);

        // Always 200 for verified events (including unknown orders/events)
        // so Razorpay does not keep retrying deliveries we cannot act on.
        return response()->json(['status' => 'ok']);
    }
}
