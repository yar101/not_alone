<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\TaxIdCooldown;
use App\Models\UserReport;
use App\Services\PayoutManagementService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $wallet = $user->wallet;
        $balance = $wallet ? (float) $wallet->pink_balance : 0.0;
        $closingEligible = (bool) (
            $user->is_idol
            && $user->tax_status === 'self_employed'
            && ! empty($user->payout_phone)
            && ! empty($user->sbp_bank_id)
            && bccomp((string) $balance, '0.00', 2) > 0
        );

        return Inertia::render('Settings/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'closingPayoutEligible' => $closingEligible,
            'closingPayoutAmount' => $closingEligible ? $balance : 0.0,
            'hasBoundInn' => ! empty($user->inn),
            'taxIdCooldownDays' => (int) PlatformSetting::get('tax_id_cooldown_days', 365),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->safe()->only(['email']));

        $emailChanged = false;
        if ($request->user()->isDirty('email')) {
            if (app(\App\Services\BlockedRegistryService::class)->isBlockedHash($request->user()->email)) {
                return Redirect::route('settings.edit')->withErrors([
                    'email' => 'Использование этого адреса электронной почты недоступно.',
                ]);
            }

            $request->user()->email_verified_at = null;
            $emailChanged = true;
        }

        $request->user()->save();

        if ($emailChanged) {
            app(\App\Services\EmailVerificationOtpService::class)->send($request->user(), false);

            return Redirect::route('verification.notice');
        }

        return Redirect::route('settings.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->isActiveBanned()) {
            return back()->withErrors(['password' => 'Удаление и анонимизация заблокированного аккаунта недоступны. Аккаунт деактивирован; вы можете подать апелляцию в течение 30 календарных дней (п. 10.2 Оферты).']);
        }

        $hasPendingReports = UserReport::where('reported_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPendingReports) {
            return back()->withErrors(['password' => 'Невозможно удалить аккаунт во время проверки обращения о нарушении.']);
        }

        if ($user->chargeback_debt > 0) {
            return back()->withErrors(['password' => 'Невозможно удалить аккаунт при наличии задолженности. Пожалуйста, погасите задолженность.']);
        }

        if ($user->wallet && (float) $user->wallet->pink_held_balance > 0) {
            return back()->withErrors(['password' => 'Невозможно удалить аккаунт при наличии средств в удержании.']);
        }

        $hasActiveOrders = Order::where(function ($q) use ($user) {
            $q->where('customer_id', $user->id)->orWhere('idol_id', $user->id);
        })->whereIn('status', [OrderStatus::Pending, OrderStatus::Accepted, OrderStatus::Paid, OrderStatus::Completed, OrderStatus::Disputed])->exists();

        if ($hasActiveOrders) {
            return back()->withErrors(['password' => 'Невозможно удалить аккаунт при наличии активных заказов.']);
        }

        if ($user->wallet && (float) $user->wallet->pink_balance > 0) {
            $canClosingPayout = $user->is_idol
                && $user->tax_status === 'self_employed'
                && ! empty($user->payout_phone)
                && ! empty($user->sbp_bank_id);

            if (! $canClosingPayout) {
                return back()->withErrors(['password' => 'Невозможно удалить аккаунт при наличии невыведенного остатка на балансе. Сначала подтвердите статус самозанятого и реквизиты СБП или завершите вывод средств.']);
            }

            if (! $request->boolean('confirm_closing_payout')) {
                return back()->withErrors(['password' => 'Подтвердите принудительный финальный вывод всего остатка на ваши реквизиты СБП без порога 2 300 ₽.']);
            }

            try {
                app(PayoutManagementService::class)->dispatchClosingPayout($user);
            } catch (\Throwable $e) {
                return back()->withErrors(['password' => 'Не удалось выполнить финальный вывод: '.$e->getMessage()]);
            }

            $user->wallet->refresh();
            if (bccomp((string) $user->wallet->pink_balance, '0.00', 2) > 0) {
                return back()->withErrors(['password' => 'Остаток на балансе не обнулён. Повторите попытку позже или обратитесь в поддержку.']);
            }
        }

        if (! empty($user->inn)) {
            $cooldownDays = (int) PlatformSetting::get('tax_id_cooldown_days', 365);
            TaxIdCooldown::updateOrCreate(
                ['inn' => $user->inn],
                [
                    'user_id' => $user->id,
                    'revoked_at' => now(),
                    'cooldown_until' => now()->addDays($cooldownDays),
                    'reason' => 'profile_closed',
                ]
            );
        }

        Auth::logout();

        $user->wallet?->update(['is_active' => false]);
        $user->anonymize();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
