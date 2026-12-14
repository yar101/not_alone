<?php

namespace App\Http\Controllers;

use App\Models\PaymentIntent;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class StubPaymentController extends Controller
{
    public function show(Request $request, string $operationId): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $intent = PaymentIntent::where('gateway_operation_id', $operationId)->firstOrFail();
        $returnUrl = (string) $request->query('return_url', '/');

        $amount = number_format((float) $intent->amount, 2, '.', ' ');
        $csrf = csrf_token();
        $action = route('stub-payments.process', ['operationId' => $operationId]);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Тестовая оплата PayAnyWay (Stub)</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 32px; max-width: 420px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.4); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { color: #94a3b8; font-size: 14px; margin: 0 0 20px; }
        .amount { font-size: 28px; font-weight: 700; color: #38bdf8; margin-bottom: 24px; }
        .btn { display: block; width: 100%; padding: 12px 16px; border-radius: 10px; border: 0; font-weight: 600; font-size: 15px; cursor: pointer; margin-bottom: 10px; }
        .btn-sbp { background: #10b981; color: #fff; }
        .btn-card { background: #3b82f6; color: #fff; }
        .btn-fail { background: #475569; color: #e2e8f0; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Оплата Not Alone (Stub PayAnyWay)</h1>
        <p>Операция: {$operationId}</p>
        <div class="amount">{$amount} ₽</div>
        <form method="POST" action="{$action}">
            <input type="hidden" name="_token" value="{$csrf}">
            <input type="hidden" name="return_url" value="{$returnUrl}">
            <button type="submit" name="method" value="sbp" class="btn btn-sbp">Оплатить через СБП (по умолчанию)</button>
            <button type="submit" name="method" value="card" class="btn btn-card">Оплатить банковской картой</button>
            <button type="submit" name="action" value="fail" class="btn btn-fail">Отменить / Ошибка оплаты</button>
        </form>
    </div>
</body>
</html>
HTML;

        return response($html, 200)->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function process(Request $request, string $operationId, PaymentWebhookService $webhookService): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $intent = PaymentIntent::where('gateway_operation_id', $operationId)->firstOrFail();
        $returnUrl = (string) $request->input('return_url', '/');
        $action = (string) $request->input('action', 'pay');
        $method = (string) $request->input('method', 'sbp');

        if ($action !== 'fail') {
            $payload = [
                'event_id' => 'stub_evt_'.Str::lower(Str::random(16)),
                'event' => 'payment.succeeded',
                'idempotency_key' => 'stub_pay_'.$operationId,
                'data' => [
                    'operation_id' => $operationId,
                    'amount' => (float) $intent->amount,
                    'payment_method' => $method,
                    'is_card_hold' => $method === 'card',
                    'safe_deal_id' => 'sd_'.$operationId,
                ],
            ];

            $webhookService->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
        } else {
            $intent->update(['status' => PaymentIntent::STATUS_FAILED]);
        }

        return redirect()->to($returnUrl ?: '/');
    }
}
