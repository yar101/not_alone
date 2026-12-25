<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureDeviceToken;
use App\Models\User;
use App\Services\BlockedRegistryService;
use App\Services\EmailVerificationOtpService;
use App\Services\LegalAcceptanceService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): RedirectResponse
    {
        return redirect('/');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request, LegalAcceptanceService $legalService): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\p{N}_]+$/u', 'unique:users,name'],
            'gender' => ['required', 'in:male,female'],
            'birth_date' => ['required', 'date', 'before:'.now()->subYears(18)->toDateString()],
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'is_adult' => ['accepted'],
            'accept_terms' => ['accepted'],
            'accept_pd' => ['accepted'],
            'accept_marketing' => ['sometimes', 'boolean'],
            'show_age' => ['sometimes', 'boolean'],
            'is_profile_public' => ['sometimes', 'boolean'],
        ], [
            'name.min' => __('auth.name.min'),
            'name.max' => __('auth.name.max'),
            'name.regex' => __('auth.name.regex'),
            'name.unique' => __('auth.name.unique'),
            'is_adult.accepted' => 'Необходимо подтвердить, что вам исполнилось 18 лет.',
            'accept_terms.accepted' => 'Необходимо принять Пользовательское соглашение, Оферту и Правила площадки.',
            'accept_pd.accepted' => 'Необходимо дать отдельное согласие на обработку персональных данных.',
        ]);

        $isProfilePublic = $request->boolean('is_profile_public');

        if (app(BlockedRegistryService::class)->isBlockedHash($request->email)) {
            throw ValidationException::withMessages([
                'email' => 'Регистрация с этим адресом электронной почты недоступна.',
            ]);
        }

        $user = User::create([
            'name' => $request->name,
            'gender' => $request->gender,
            'birth_date' => $request->birth_date,
            'show_age' => $request->boolean('show_age'),
            'is_profile_public' => $isProfilePublic,
            'email' => $request->email,
            'locale' => app()->getLocale(),
            'password' => Hash::make($request->password),
            'last_ip' => $request->ip(),
            'last_device_fingerprint' => EnsureDeviceToken::hashFromRequest($request) ?: $request->header('X-Device-Id'),
            'pd_spread_notice' => $isProfilePublic ? [
                'categories' => [
                    'profile' => true,
                    'activity' => true,
                    'images' => true,
                    'voice' => true,
                ],
                'prohibit_transfer_to_third_parties' => false,
                'conditions' => null,
                'published_at' => now()->toIso8601String(),
            ] : null,
        ]);

        $legalService->recordAcceptance($user, 'terms', $request, null, ['is_adult_confirmed' => true]);
        $legalService->recordAcceptance($user, 'rules', $request);
        $legalService->recordAcceptance($user, 'pep_agreement', $request);
        $legalService->recordAcceptance($user, 'consent_pd', $request);

        if ($request->boolean('accept_marketing')) {
            $legalService->recordAcceptance($user, 'consent_marketing', $request);
        }

        if ($isProfilePublic) {
            $legalService->recordAcceptance($user, 'consent_pd_spread', $request, null, [
                'context' => 'registration_public_profile',
                'show_age' => $request->boolean('show_age'),
            ]);
        }

        event(new Registered($user));

        app(EmailVerificationOtpService::class)->send($user, false);

        Auth::login($user);

        return redirect()->route('verification.notice');
    }
}
