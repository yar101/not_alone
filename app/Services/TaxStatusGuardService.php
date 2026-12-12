<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Events\NewNotification;
use App\Exceptions\IdolTaxStatusException;
use App\Models\User;
use App\Notifications\SelfEmployedStatusLostNotification;
use App\Traits\SafeBroadcast;
use Illuminate\Support\Facades\Log;

class TaxStatusGuardService
{
    use SafeBroadcast;

    public const BLOCKED_TAX_STATUSES = ['rejected', 'npd_lost', 'limit_exceeded'];

    /**
     * Проверить, может ли айдол принимать платные заказы, продажи паков и донаты.
     *
     * @throws IdolTaxStatusException
     */
    public function ensureIdolCanEarn(User $idol): void
    {
        $taxStatus = (string) ($idol->tax_status ?? 'none');

        if (in_array($taxStatus, self::BLOCKED_TAX_STATUSES, true)) {
            $reason = $taxStatus === 'limit_exceeded'
                ? 'Приём платежей этим айдолом временно приостановлен из-за превышения годового лимита НПД.'
                : 'Айдол временно лишён статуса самозанятого (НПД). Приём платежей приостановлен.';

            throw new IdolTaxStatusException($reason);
        }

        if (app()->isProduction() && ! $idol->isSelfEmployedVerified()) {
            throw new IdolTaxStatusException(
                'Айдол ещё не подтвердил статус самозанятого (НПД). Приём платежей временно недоступен.'
            );
        }
    }

    /**
     * Проверить актуальный статус НПД и лимит 2.4 млн ₽ в ФНС/шлюзе перед закрытием сделки или выплатой.
     */
    public function verifyAndSyncBeforeOperation(User $idol, PaymentGatewayInterface $gateway): bool
    {
        if (empty($idol->inn)) {
            return ! app()->isProduction();
        }

        try {
            $check = $gateway->checkSelfEmployedStatus($idol->inn);
        } catch (\Throwable $e) {
            Log::channel('payments')->warning("NPD status check failed for idol #{$idol->id}: {$e->getMessage()}");

            return ! in_array((string) $idol->tax_status, self::BLOCKED_TAX_STATUSES, true);
        }

        $isSelfEmployed = ($check['is_self_employed'] ?? false) && ($check['status'] ?? '') === 'active';
        $limitExceeded = (bool) ($check['limit_exceeded'] ?? false);

        if ($limitExceeded || ! $isSelfEmployed) {
            $newStatus = $limitExceeded ? 'limit_exceeded' : 'npd_lost';
            $wasBlocked = in_array((string) $idol->tax_status, self::BLOCKED_TAX_STATUSES, true);

            $idol->forceFill([
                'tax_status' => $newStatus,
                'is_payout_ready' => false,
            ])->save();

            if (! $wasBlocked) {
                try {
                    $idol->notify(new SelfEmployedStatusLostNotification($newStatus));
                    $this->safeBroadcast(new NewNotification('private', $idol->id));
                } catch (\Throwable $e) {
                    Log::warning("Failed to dispatch SelfEmployedStatusLostNotification for idol #{$idol->id}: {$e->getMessage()}");
                }
            }

            return false;
        }

        return true;
    }
}
