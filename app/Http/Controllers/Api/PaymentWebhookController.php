<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        protected PaymentWebhookService $webhookService
    ) {}

    public function handle(Request $request, ?string $driver = null): JsonResponse
    {
        $rawPayload = $request->getContent();
        $payload = $request->all();

        $signature = $request->header('X-Signature') ?? $request->header('MNT_SIGNATURE');
        $timestamp = $request->header('X-Timestamp');

        try {
            $result = $this->webhookService->handleWebhook(
                payload: $payload,
                rawPayload: $rawPayload,
                signature: $signature,
                timestamp: $timestamp
            );

            return response()->json($result);
        } catch (PaymentGatewayException $e) {
            Log::warning('Payment webhook rejected: '.$e->getMessage(), ['driver' => $driver]);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Throwable $e) {
            Log::error('Payment webhook processing error: '.$e->getMessage(), [
                'driver' => $driver,
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Internal webhook error',
            ], 500);
        }
    }
}
