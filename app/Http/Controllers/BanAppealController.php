<?php

namespace App\Http\Controllers;

use App\Models\BanAppeal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BanAppealController extends Controller
{
    public function create(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        $appeal = $token !== ''
            ? BanAppeal::where('token_hash', BanAppeal::hashToken($token))->with('user:id,name')->first()
            : null;

        $state = 'invalid';
        if ($appeal) {
            if ($appeal->status !== 'awaiting_submission') {
                $state = 'submitted';
            } elseif ($appeal->expires_at->isPast()) {
                $state = 'expired';
            } else {
                $state = 'ready';
            }
        }

        return Inertia::render('Appeals/Create', [
            'state' => $state,
            'token' => $token,
            'appeal' => $appeal ? [
                'id' => $appeal->id,
                'rule_reference' => $appeal->rule_reference,
                'status' => $appeal->status,
                'expires_at' => $appeal->expires_at?->format('d.m.Y H:i'),
                'sla_due_at' => $appeal->sla_due_at?->format('d.m.Y'),
                'user_name' => $appeal->user?->name,
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20'],
            'reason_text' => ['required', 'string', 'min:20', 'max:3000'],
        ], [
            'reason_text.min' => 'Опишите вашу позицию подробнее (минимум 20 символов).',
        ]);

        $appeal = BanAppeal::where('token_hash', BanAppeal::hashToken($data['token']))->first();

        if (! $appeal || $appeal->expires_at->isPast()) {
            return back()->withErrors(['token' => 'Ссылка для подачи апелляции недействительна или истекла.']);
        }

        if ($appeal->status !== 'awaiting_submission') {
            return back()->withErrors(['token' => 'Апелляция по этой блокировке уже подана.']);
        }

        $appeal->update([
            'reason_text' => trim($data['reason_text']),
            'status' => 'pending',
            'submitted_at' => now(),
            'sla_due_at' => now()->addWeekdays(BanAppeal::REVIEW_SLA_BUSINESS_DAYS),
        ]);

        return redirect()->route('appeals.create', ['token' => $data['token']])
            ->with('success', 'Апелляция принята к рассмотрению (до 10 рабочих дней).')
            ->with('moderation_submitted', [
                'title' => 'Апелляция отправлена на модерацию',
                'message' => 'Мы рассмотрим обращение в течение 10 рабочих дней и свяжемся с вами по указанным контактам.',
                'show_chat_note' => false,
            ]);
    }
}
