<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LegalAcceptanceService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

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
        ], [
            'name.min' => __('auth.name.min'),
            'name.max' => __('auth.name.max'),
            'name.regex' => __('auth.name.regex'),
            'name.unique' => __('auth.name.unique'),
            'is_adult.accepted' => 'Необходимо подтвердить, что вам исполнилось 18 лет.',
            'accept_terms.accepted' => 'Необходимо принять Пользовательское соглашение, Оферту и Правила площадки.',
            'accept_pd.accepted' => 'Необходимо дать отдельное согласие на обработку персональных данных.',
        ]);

        $user = User::create([
            'name' => $request->name,
            'gender' => $request->gender,
            'birth_date' => $request->birth_date,
            'email' => $request->email,
            'locale' => app()->getLocale(),
            'password' => Hash::make($request->password),
        ]);

        $legalService->recordAcceptance($user, 'terms', $request, null, ['is_adult_confirmed' => true]);
        $legalService->recordAcceptance($user, 'rules', $request);
        $legalService->recordAcceptance($user, 'pep_agreement', $request);
        $legalService->recordAcceptance($user, 'consent_pd', $request);

        if ($request->boolean('accept_marketing')) {
            $legalService->recordAcceptance($user, 'consent_marketing', $request);
        }

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('profile', absolute: false));
    }
}
