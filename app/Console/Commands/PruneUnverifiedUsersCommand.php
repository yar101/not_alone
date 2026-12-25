<?php

namespace App\Console\Commands;

use App\Models\ContentPackPurchase;
use App\Models\Donation;
use App\Models\Order;
use App\Models\PayoutBatchItem;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneUnverifiedUsersCommand extends Command
{
    protected $signature = 'users:prune-unverified {--hours=24 : Age threshold in hours}';

    protected $description = 'Удаляет неподтверждённые аккаунты старше 24 часов (без заказов, платежей, банов и статуса айдола).';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours);

        $candidates = User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', $cutoff)
            ->where('is_banned', false)
            ->where('is_idol', false)
            ->get();

        $deleted = 0;

        foreach ($candidates as $user) {
            if ($this->hasProtectedRecords($user)) {
                continue;
            }

            DB::transaction(function () use ($user, &$deleted) {
                $walletIds = Wallet::where('user_id', $user->id)->pluck('id');
                if ($walletIds->isNotEmpty()) {
                    $hasTx = WalletTransaction::whereIn('wallet_id', $walletIds)->exists()
                        || WalletTransaction::where('user_id', $user->id)->exists();
                    if ($hasTx) {
                        return;
                    }
                    Wallet::whereIn('id', $walletIds)->delete();
                }

                DB::table('email_verification_otps')->where('user_id', $user->id)->delete();
                DB::table('legal_acceptances')->where('user_id', $user->id)->delete();
                DB::table('legal_otp_logs')->where('user_id', $user->id)->delete();

                $user->forceDelete();
                $deleted++;
            });
        }

        $this->info("Pruned {$deleted} unverified user(s) older than {$hours}h.");

        return self::SUCCESS;
    }

    private function hasProtectedRecords(User $user): bool
    {
        return Order::where('customer_id', $user->id)->orWhere('idol_id', $user->id)->exists()
            || WalletTransaction::where('user_id', $user->id)->exists()
            || ContentPackPurchase::where('user_id', $user->id)->exists()
            || Donation::where('donor_id', $user->id)->orWhere('idol_id', $user->id)->exists()
            || PayoutBatchItem::where('idol_id', $user->id)->exists();
    }
}
