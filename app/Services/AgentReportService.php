<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\AgentReport;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AgentReportService
{
    public function __construct(
        protected ?WalletService $walletService = null
    ) {
        $this->walletService = $this->walletService ?? app(WalletService::class);
    }

    /**
     * Generate monthly agent report for an idol for a specific month.
     * Pursuant to Art. 1008 of the Civil Code of the Russian Federation (ст. 1008 ГК РФ).
     */
    public function generateMonthlyReport(User $idol, Carbon $month): ?AgentReport
    {
        $periodStart = $month->copy()->startOfMonth();
        $periodEnd = $month->copy()->endOfMonth();

        // Idempotency: check if report already exists for this idol and month
        $existing = AgentReport::where('idol_id', $idol->id)
            ->where('period_start', $periodStart->toDateString())
            ->where('period_end', $periodEnd->toDateString())
            ->first();

        if ($existing) {
            return $existing;
        }

        // Fetch all closed (settled) orders for this idol in the specified period
        $orders = Order::where('idol_id', $idol->id)
            ->where('status', OrderStatus::Closed)
            ->whereBetween(DB::raw('COALESCE(payout_released_at, updated_at)'), [$periodStart, $periodEnd])
            ->with(['items.service', 'customer'])
            ->get();

        // Fetch all content pack sales for this idol in the specified period
        $packPurchases = ContentPackPurchase::query()
            ->whereHas('contentPack', fn ($q) => $q->withTrashed()->where('user_id', $idol->id))
            ->whereBetween('purchased_at', [$periodStart, $periodEnd])
            ->with(['contentPack', 'user'])
            ->get();

        if ($orders->isEmpty() && $packPurchases->isEmpty()) {
            return null;
        }

        $reportNumber = sprintf('АР-%s-%04d', $periodStart->format('Ym'), $idol->id);

        $grossSales = 0.00;
        $platformFeeAmount = 0.00;
        $customerServiceFeeAmount = 0.00;
        $netPayoutAmount = 0.00;
        $breakdown = [];

        $defaultPlatformFeePercent = (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        $defaultCustomerFeePercent = (float) PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0));

        foreach ($orders as $order) {
            $orderBaseTotal = (float) $order->total_price;
            $orderTotal = (float) bcadd((string) $orderBaseTotal, (string) ($order->idol_fee_covered ?? 0), 2);

            // Берём фактическую комиссию из завершённой/проведённой транзакции заказа, чтобы отчёт агента
            // на 100% совпадал с леджером; иначе считаем через roundFee() (PHP_ROUND_HALF_UP).
            $feeTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('type', WalletTransactionType::PlatformFee)
                ->where('status', '!=', WalletTransactionStatus::Cancelled)
                ->latest('id')
                ->first();

            $platformFee = $feeTx
                ? abs((float) $feeTx->amount)
                : $this->walletService->roundFee($orderTotal, $defaultPlatformFeePercent);

            $custFee = $order->customer_service_fee !== null
                ? (float) $order->customer_service_fee
                : $this->walletService->roundFee($orderBaseTotal, $defaultCustomerFeePercent);

            $net = (float) bcsub((string) $orderTotal, (string) $platformFee, 2);

            $grossSales = (float) bcadd((string) $grossSales, (string) $orderTotal, 2);
            $platformFeeAmount = (float) bcadd((string) $platformFeeAmount, (string) $platformFee, 2);
            $customerServiceFeeAmount = (float) bcadd((string) $customerServiceFeeAmount, (string) $custFee, 2);
            $netPayoutAmount = (float) bcadd((string) $netPayoutAmount, (string) $net, 2);

            $serviceNames = $order->items->map(fn ($i) => $i->service?->name ?? 'Услуга')->join(', ');

            $breakdown[] = [
                'item_type' => 'order',
                'order_id' => $order->id,
                'created_at' => $order->created_at->toISOString(),
                'completed_at' => ($order->payout_released_at ?? $order->completed_at ?? $order->updated_at)?->toISOString(),
                'customer_id' => $order->customer_id,
                'services' => $serviceNames,
                'gross_amount' => $orderTotal,
                'platform_fee' => $platformFee,
                'customer_fee' => $custFee,
                'net_payout' => $net,
                'status' => $order->status->value,
            ];
        }

        foreach ($packPurchases as $purchase) {
            $grossPack = (float) ($purchase->amount_charged ?: $purchase->price_paid);
            $feeTx = WalletTransaction::where('reference_type', ContentPackPurchase::class)
                ->where('reference_id', $purchase->id)
                ->where('type', WalletTransactionType::PlatformFee)
                ->where('status', '!=', WalletTransactionStatus::Cancelled)
                ->latest('id')
                ->first();

            $platformFee = $feeTx
                ? abs((float) $feeTx->amount)
                : $this->walletService->roundFee($grossPack, $defaultPlatformFeePercent);
            $net = (float) bcsub((string) $grossPack, (string) $platformFee, 2);

            $grossSales = (float) bcadd((string) $grossSales, (string) $grossPack, 2);
            $platformFeeAmount = (float) bcadd((string) $platformFeeAmount, (string) $platformFee, 2);
            $netPayoutAmount = (float) bcadd((string) $netPayoutAmount, (string) $net, 2);

            $breakdown[] = [
                'item_type' => 'content_pack',
                'content_pack_purchase_id' => $purchase->id,
                'content_pack_id' => $purchase->content_pack_id,
                'created_at' => $purchase->purchased_at?->toISOString(),
                'completed_at' => $purchase->purchased_at?->toISOString(),
                'customer_id' => $purchase->user_id,
                'services' => 'Контент-пак: '.($purchase->contentPack?->title ?? "#{$purchase->content_pack_id}"),
                'gross_amount' => $grossPack,
                'platform_fee' => $platformFee,
                'customer_fee' => 0.00,
                'net_payout' => $net,
                'status' => 'closed',
            ];
        }

        // Acceptance deadline: 10 business days (п. 3 ст. 1008 ГК РФ)
        $deadline = now()->addWeekdays(10);

        return AgentReport::create([
            'idol_id' => $idol->id,
            'report_number' => $reportNumber,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'orders_count' => $orders->count() + $packPurchases->count(),
            'gross_sales' => $grossSales,
            'platform_fee_amount' => $platformFeeAmount,
            'customer_service_fee_amount' => $customerServiceFeeAmount,
            'net_payout_amount' => $netPayoutAmount,
            'status' => 'pending_acceptance',
            'acceptance_deadline' => $deadline,
            'items_breakdown' => $breakdown,
        ]);
    }

    /**
     * Generate reports for all eligible idols for the given month.
     */
    public function generateAllReportsForMonth(Carbon $month): Collection
    {
        $idols = User::where('is_idol', true)->get();
        $generated = collect();

        foreach ($idols as $idol) {
            try {
                $report = $this->generateMonthlyReport($idol, $month);
                if ($report) {
                    $generated->push($report);
                }
            } catch (\Throwable $e) {
                Log::error("Failed to generate agent report for idol #{$idol->id}: ".$e->getMessage());
            }
        }

        return $generated;
    }

    /**
     * Auto-accept agent reports whose acceptance deadline has passed.
     */
    public function autoAcceptExpiredReports(): int
    {
        return AgentReport::where('status', 'pending_acceptance')
            ->where('acceptance_deadline', '<=', now())
            ->update([
                'status' => 'accepted',
                'accepted_at' => now(),
            ]);
    }
}
