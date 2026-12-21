<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Order;
use App\Models\UserReport;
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
        return Inertia::render('Settings/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->safe()->only(['email']));

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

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

        if ($user->wallet && (float) $user->wallet->pink_balance > 0) {
            return back()->withErrors(['password' => 'Невозможно удалить аккаунт при наличии невыведенного остатка на балансе. Сначала завершите расчёт и вывод средств.']);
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

        Auth::logout();

        $user->wallet?->update(['is_active' => false]);
        $user->anonymize();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
