<?php

namespace App\Http\Controllers;

use App\Services\LegalAcceptanceService;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function __construct(
        protected LegalAcceptanceService $legalService
    ) {}

    public function show(string $type): Response
    {
        $requestedVersion = request()->query('version');
        $currentMeta = $this->legalService->getDocumentVersionMeta($type);
        $archive = $this->legalService->getArchiveEntries($type);

        $doc = ($requestedVersion && $requestedVersion !== $currentMeta['version'])
            ? $this->legalService->getArchivedDocumentContent($type, (string) $requestedVersion)
            : $this->legalService->getDocumentContent($type);

        if (! $doc) {
            abort(404);
        }

        $html = Str::markdown($doc['markdown'], [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        // Add stable anchor IDs to <h2> headings and extract SSR-safe Table of Contents
        $toc = [];
        $headingIndex = 0;
        $html = preg_replace_callback('/<h2>(.*?)<\/h2>/su', function (array $matches) use (&$toc, &$headingIndex): string {
            $headingIndex++;
            $id = 'section-'.$headingIndex;
            $label = html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $toc[] = ['id' => $id, 'label' => $label];

            return '<h2 id="'.$id.'">'.$matches[1].'</h2>';
        }, $html) ?? $html;

        return Inertia::render('Legal/Document', [
            'document' => [
                'type' => $doc['type'],
                'title' => $doc['title'],
                'version' => $doc['version'],
                'sha256' => $doc['sha256'],
                'html' => $html,
                'toc' => $toc,
                'isArchived' => (bool) ($doc['is_archived'] ?? false),
                'effectiveFrom' => $doc['effective_from'] ?? $currentMeta['effective_from'],
                'effectiveTo' => $doc['effective_to'] ?? null,
                'currentVersion' => $currentMeta['version'],
                'archive' => $archive,
            ],
            'allDocuments' => collect([
                ['type' => 'terms', 'href' => route('legal.terms'), 'label' => 'Оферта и ПС'],
                ['type' => 'agent_offer', 'href' => route('legal.agent-offer'), 'label' => 'Агентский договор'],
                ['type' => 'tariffs', 'href' => route('legal.tariffs'), 'label' => 'Тарифы и выплаты'],
                ['type' => 'pep_agreement', 'href' => route('legal.pep'), 'label' => 'Соглашение ПЭП'],
                ['type' => 'privacy', 'href' => route('legal.privacy'), 'label' => 'Политика ПДн'],
                ['type' => 'rules', 'href' => route('legal.rules'), 'label' => 'Правила и арбитраж'],
                ['type' => 'consent_pd', 'href' => route('legal.consents', 'pd'), 'label' => 'Согласие на обработку ПДн'],
                ['type' => 'consent_pd_idol', 'href' => route('legal.consents', 'pd-idol'), 'label' => 'Согласие кандидата и Айдола'],
                ['type' => 'consent_pd_spread', 'href' => route('legal.consents', 'pd-spread'), 'label' => 'Согласие на распространение ПДн'],
                ['type' => 'consent_marketing', 'href' => route('legal.consents', 'marketing'), 'label' => 'Согласие на рассылки'],
            ])->all(),
        ]);
    }

    public function consent(string $consent): Response
    {
        $map = [
            'pd' => 'consent_pd',
            'pd-idol' => 'consent_pd_idol',
            'pd-spread' => 'consent_pd_spread',
            'marketing' => 'consent_marketing',
        ];

        $type = $map[$consent] ?? null;
        if (! $type) {
            abort(404);
        }

        return $this->show($type);
    }
}
