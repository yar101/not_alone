<?php

namespace Database\Seeders;

use App\Enums\WalletTransactionType;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\Service;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\Payments\DirectPaymentService;
use App\Services\Payments\PaymentWebhookService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // ── 1. Safety Guard for Production ──────────────────────────────────
        if (app()->isProduction() && ! ($this->command?->option('force') ?? false)) {
            $this->command?->warn('TransactionSeeder отключен в продакшене для безопасности.');

            return;
        }

        // ── 2. Enforce Mock / Isolated Payment Mode ─────────────────────────
        Config::set('services.payments.mock_purchases', true);
        Config::set('services.payments.driver', 'mock');

        // ── 3. Idempotency Check ────────────────────────────────────────────
        $seededCount = WalletTransaction::whereJsonContains('metadata->seeded', true)->count();
        if ($seededCount >= 15) {
            $this->command?->info("TransactionSeeder: уже создано {$seededCount} тестовых транзакций. Пропуск.");

            return;
        }

        $walletService = app(WalletService::class);
        $orderService = app(OrderService::class);
        $directPaymentService = app(DirectPaymentService::class);
        $webhookService = app(PaymentWebhookService::class);

        $settleIntent = function (PaymentIntent $intent) use ($webhookService) {
            $payload = [
                'event_id' => 'seed_evt_'.Str::lower(Str::random(12)),
                'event' => 'payment.succeeded',
                'idempotency_key' => 'seed_pay_'.$intent->gateway_operation_id,
                'data' => [
                    'operation_id' => $intent->gateway_operation_id,
                    'amount' => (float) $intent->amount,
                    'payment_method' => 'sbp',
                    'safe_deal_id' => 'sd_'.$intent->gateway_operation_id,
                ],
            ];
            $webhookService->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
        };

        // ── 4. Retrieve Test Users ──────────────────────────────────────────
        $customer1 = User::where('email', 'u1@test.com')->first() ?? User::where('is_idol', false)->first();
        $customer2 = User::where('email', 'u3@test.com')->first() ?? User::where('is_idol', false)->skip(1)->first();
        $idol1 = User::where('email', 'u2@test.com')->first() ?? User::where('is_idol', true)->first();
        $idol2 = User::where('email', 'u4@test.com')->first() ?? User::where('is_idol', true)->skip(1)->first();

        if (! $customer1 || ! $idol1) {
            $this->command?->warn('TransactionSeeder: не найдены тестовые пользователи. Убедитесь, что запущен TestUsersSeeder.');

            return;
        }

        // Ensure idols have services
        $idol1Services = Service::where('user_id', $idol1->id)->where('is_active', true)->get();
        if ($idol1Services->isEmpty()) {
            Artisan::call('services:seed', ['--all' => true, '--force' => true]);
            $idol1Services = Service::where('user_id', $idol1->id)->where('is_active', true)->get();
        }
        $idol2Services = $idol2 ? Service::where('user_id', $idol2->id)->where('is_active', true)->get() : collect();

        if ($idol1Services->isEmpty()) {
            $this->command?->warn('TransactionSeeder: у айдолов нет активных услуг для генерации заказов.');

            return;
        }

        $this->command?->info('TransactionSeeder: генерация доменного цикла транзакций и заказов...');

        // Tracking transactions to adjust dates chronologically
        $createdTxIds = [];
        $createdOrders = [];

        $recordTx = function (WalletTransaction $tx) use (&$createdTxIds) {
            $tx->update([
                'metadata' => array_merge($tx->metadata ?? [], [
                    'seeded' => true,
                    'mock' => true,
                    'provider' => 'seed_generator',
                ]),
            ]);
            $createdTxIds[] = $tx->id;
        };

        // ── 5. Completed Orders Cycle (Direct Payment -> Safe Deal -> Closed) ──
        // Customer 1 with Idol 1
        $servicesToOrder = $idol1Services->take(3);
        foreach ($servicesToOrder as $srv) {
            for ($rep = 0; $rep < 3; $rep++) {
                [$order] = $orderService->createOrder($customer1, $idol1, [
                    ['id' => $srv->id, 'quantity' => 1],
                ]);
                $orderService->accept($order, $idol1);
                $payRes = $orderService->pay($order, $customer1);
                if (! empty($payRes['payment_intent_id'])) {
                    $settleIntent(PaymentIntent::findOrFail($payRes['payment_intent_id']));
                }

                $gwTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::GatewayPayment)
                    ->latest('id')
                    ->first();
                if ($gwTx) {
                    $recordTx($gwTx);
                }

                $orderService->confirmCompletion($order, $customer1);

                $payoutTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::OrderPayout)
                    ->latest('id')
                    ->first();
                if ($payoutTx) {
                    $recordTx($payoutTx);
                }

                $feeTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::PlatformFee)
                    ->latest('id')
                    ->first();
                if ($feeTx) {
                    $recordTx($feeTx);
                }

                $order->forceFill(['completed_at' => now()->subHours(rand(2, 48))])->save();
                $walletService->releaseIdolPayout($order);

                $createdOrders[] = $order;
            }
        }

        // Customer 2 with Idol 1 / Idol 2
        if ($customer2 && $idol2 && $idol2Services->isNotEmpty()) {
            foreach ($idol2Services->take(2) as $srv) {
                [$order] = $orderService->createOrder($customer2, $idol2, [
                    ['id' => $srv->id, 'quantity' => 1],
                ]);
                $orderService->accept($order, $idol2);
                $payRes = $orderService->pay($order, $customer2);
                if (! empty($payRes['payment_intent_id'])) {
                    $settleIntent(PaymentIntent::findOrFail($payRes['payment_intent_id']));
                }

                $gwTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::GatewayPayment)
                    ->latest('id')
                    ->first();
                if ($gwTx) {
                    $recordTx($gwTx);
                }

                $orderService->confirmCompletion($order, $customer2);

                $payoutTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::OrderPayout)
                    ->latest('id')
                    ->first();
                if ($payoutTx) {
                    $recordTx($payoutTx);
                }

                $feeTx = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $order->id)
                    ->where('type', WalletTransactionType::PlatformFee)
                    ->latest('id')
                    ->first();
                if ($feeTx) {
                    $recordTx($feeTx);
                }

                $order->forceFill(['completed_at' => now()->subHours(rand(2, 48))])->save();
                $walletService->releaseIdolPayout($order);

                $createdOrders[] = $order;
            }
        }

        // ── 7. Cancelled Orders Cycle (Safe Deal -> Direct Refund) ─────────────
        $cancelReasons = [
            'Не удалось согласовать время проведения встречи',
            'Изменились планы на вечер',
            'Заказ оформлен по ошибке',
        ];

        foreach ($cancelReasons as $reason) {
            $srv = $idol1Services->first();
            [$order] = $orderService->createOrder($customer1, $idol1, [
                ['id' => $srv->id, 'quantity' => 1],
            ]);
            $orderService->accept($order, $idol1);
            $payRes = $orderService->pay($order, $customer1);
            if (! empty($payRes['payment_intent_id'])) {
                $settleIntent(PaymentIntent::findOrFail($payRes['payment_intent_id']));
            }

            $gwTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('type', WalletTransactionType::GatewayPayment)
                ->latest('id')
                ->first();
            if ($gwTx) {
                $recordTx($gwTx);
            }

            $orderService->cancel($order, $idol1, $reason);

            $refundTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('type', WalletTransactionType::OrderRefund)
                ->latest('id')
                ->first();
            if ($refundTx) {
                $recordTx($refundTx);
            }

            $createdOrders[] = $order;
        }

        // ── 8. Active Orders in Safe Deal (Paid status) ──────────────────────
        $srv = $idol1Services->last();
        [$activeOrder] = $orderService->createOrder($customer1, $idol1, [
            ['id' => $srv->id, 'quantity' => 1],
        ]);
        $orderService->accept($activeOrder, $idol1);
        $payRes = $orderService->pay($activeOrder, $customer1);
        if (! empty($payRes['payment_intent_id'])) {
            $settleIntent(PaymentIntent::findOrFail($payRes['payment_intent_id']));
        }

        $gwTx = WalletTransaction::where('reference_type', Order::class)
            ->where('reference_id', $activeOrder->id)
            ->where('type', WalletTransactionType::GatewayPayment)
            ->latest('id')
            ->first();
        if ($gwTx) {
            $recordTx($gwTx);
        }
        $createdOrders[] = $activeOrder;

        // ── 9. Content Pack Purchases (Direct Split) ────────────────────────
        $packs = ContentPack::where('user_id', $idol1->id)->where('status', 'published')->get();
        if ($packs->isEmpty() && $idol2) {
            $packs = ContentPack::where('user_id', $idol2->id)->where('status', 'published')->get();
        }

        foreach ($packs->take(2) as $pack) {
            try {
                $packIntent = $directPaymentService->createContentPackIntent($customer1, collect([$pack]));
                $settleIntent($packIntent);

                $packTx = WalletTransaction::where('reference_type', ContentPack::class)
                    ->where('reference_id', $pack->id)
                    ->where('user_id', $customer1->id)
                    ->latest('id')
                    ->first();
                if ($packTx) {
                    $recordTx($packTx);
                }

                $saleTx = WalletTransaction::where('reference_type', ContentPack::class)
                    ->where('reference_id', $pack->id)
                    ->where('type', WalletTransactionType::PackSale)
                    ->latest('id')
                    ->first();
                if ($saleTx) {
                    $recordTx($saleTx);
                }

                $packFeeTx = WalletTransaction::where('reference_type', ContentPack::class)
                    ->where('reference_id', $pack->id)
                    ->where('type', WalletTransactionType::PlatformFee)
                    ->latest('id')
                    ->first();
                if ($packFeeTx) {
                    $recordTx($packFeeTx);
                }
            } catch (\Throwable $e) {
                // Ignore if already purchased
            }
        }

        // ── 10. Idol Withdrawals ────────────────────────────────────────────
        $idolWallet = $walletService->getOrCreateWallet($idol1);
        if ($idolWallet->pink_balance >= 1000) {
            $withdrawAmounts = [
                min(2000.00, (float) $idolWallet->pink_balance * 0.4),
                min(1500.00, (float) $idolWallet->pink_balance * 0.3),
            ];

            foreach ($withdrawAmounts as $wAmount) {
                $wAmount = round($wAmount, 2);
                if ($wAmount >= 100 && $idolWallet->fresh()->pink_balance >= $wAmount) {
                    $wTx = $walletService->withdraw(
                        $idol1,
                        $wAmount,
                        description: 'Вывод средств на карту *'.rand(1000, 9999),
                        metadata: ['seeded' => true, 'mock' => true]
                    );
                    $recordTx($wTx);
                }
            }
        }

        // ── 11. Additional Donations for Customer 1 to reach >25 transactions ─
        $c1TxCount = WalletTransaction::where('user_id', $customer1->id)->count();
        $needed = max(0, 26 - $c1TxCount);
        $donationService = app(\App\Services\DonationService::class);
        for ($k = 1; $k <= min($needed, 5); $k++) {
            try {
                $donation = $donationService->send($customer1, $idol1, (float) (100 + ($k * 50)));
                $donTx = WalletTransaction::where('reference_type', \App\Models\Donation::class)
                    ->where('reference_id', $donation->id)
                    ->where('user_id', $customer1->id)
                    ->first();
                if ($donTx) {
                    $recordTx($donTx);
                }
            } catch (\Throwable $e) {
                break;
            }
        }

        // ── 12. Chronological Timestamp Adjustment (Last 35 days) ───────────
        $createdTxIds = array_values(array_unique($createdTxIds));
        sort($createdTxIds);
        $totalTx = count($createdTxIds);

        if ($totalTx > 0) {
            $start = Carbon::now()->subDays(35);
            $end = Carbon::now()->subMinutes(15);
            $stepSeconds = max(60, (int) ($start->diffInSeconds($end) / $totalTx));

            $currentTime = $start->copy();
            foreach ($createdTxIds as $index => $txId) {
                $currentTime->addSeconds($stepSeconds + rand(10, 120));
                if ($currentTime->gt($end)) {
                    $currentTime = $end->copy()->subMinutes(rand(1, 10));
                }

                DB::table('wallet_transactions')
                    ->where('id', $txId)
                    ->update([
                        'created_at' => $currentTime,
                        'updated_at' => $currentTime,
                    ]);
            }
        }

        // Adjust associated orders timestamps
        foreach ($createdOrders as $order) {
            $orderTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->oldest('id')
                ->first();

            if ($orderTx && $orderTx->created_at) {
                $orderDate = Carbon::parse($orderTx->created_at);
                $paidDate = $order->paid_at ? $orderDate->copy()->addMinutes(rand(5, 30)) : null;
                $completedDate = $order->completed_at ? ($paidDate ?? $orderDate)->copy()->addHours(rand(1, 12)) : null;

                DB::table('orders')->where('id', $order->id)->update([
                    'created_at' => $orderDate,
                    'updated_at' => $completedDate ?? $paidDate ?? $orderDate,
                    'paid_at' => $paidDate,
                    'completed_at' => $completedDate,
                ]);
            }
        }

        $finalC1Tx = WalletTransaction::where('user_id', $customer1->id)->count();
        $finalTotalTx = WalletTransaction::count();

        $this->command?->info("TransactionSeeder завершён! Всего транзакций: {$finalTotalTx} (у пользователя {$customer1->name}: {$finalC1Tx}).");
    }
}
