<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AvatarFrameController;
use App\Http\Controllers\ContentPackController;
use App\Http\Controllers\ContentPackPurchaseController;
use App\Http\Controllers\ConversationController;
// use App\Http\Controllers\CustomizationController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\Idol\ApplicationController as IdolApplicationController;
use App\Http\Controllers\Idol\IdolOnboardingController;
use App\Http\Controllers\Idol\QuizController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewDisputeController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\StubPaymentController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\UserSearchController;
use App\Http\Controllers\WalletController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ── Public Routes ─────────────────────────────────────────────────────────────
Route::post('/locale', [LocaleController::class, 'switch'])->name('locale.switch');
Route::post('/impersonate/leave', [\App\Http\Controllers\Admin\ImpersonationController::class, 'leave'])->name('impersonate.leave');

Route::get('/about', AboutController::class)->name('about');
Route::get('/contacts', function () {
    return Inertia::render('Contacts/Index');
})->name('contacts');

// Public legal documents (152-ФЗ, 422-ФЗ, 63-ФЗ, 149-ФЗ)
Route::get('/terms', [LegalController::class, 'show'])->defaults('type', 'terms')->name('legal.terms');
Route::get('/agent-offer', [LegalController::class, 'show'])->defaults('type', 'agent_offer')->name('legal.agent-offer');
Route::get('/tariffs', [LegalController::class, 'show'])->defaults('type', 'tariffs')->name('legal.tariffs');
Route::get('/pep-agreement', [LegalController::class, 'show'])->defaults('type', 'pep_agreement')->name('legal.pep');
Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('legal.privacy');
Route::get('/rules', [LegalController::class, 'show'])->defaults('type', 'rules')->name('legal.rules');
Route::get('/payment-info', function () {
    return Inertia::render('Legal/PaymentInfo');
})->name('legal.payment-info');
Route::get('/sitemap.xml', function () {
    $paths = [
        '/',
        '/about',
        '/catalog',
        '/contacts',
        '/help',
        '/payment-info',
        '/terms',
        '/agent-offer',
        '/tariffs',
        '/pep-agreement',
        '/privacy',
        '/rules',
        '/consents/pd',
        '/consents/pd-idol',
        '/consents/pd-spread',
        '/consents/marketing',
    ];
    $urls = collect($paths)->map(fn (string $p) => '  <url><loc>'.htmlspecialchars(url($p), ENT_XML1).'</loc></url>')->implode("\n");
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$urls}\n</urlset>\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');
Route::get('/robots.txt', function () {
    $sitemapUrl = url('/sitemap.xml');
    $txt = implode("\n", [
        'User-agent: *',
        'Disallow: /admin',
        'Disallow: /settings',
        'Disallow: /wallet',
        'Disallow: /orders',
        'Disallow: /conversations',
        'Disallow: /notifications',
        'Disallow: /profile/idol-onboarding',
        'Disallow: /marketing/unsubscribe',
        'Disallow: /stub-payments',
        'Allow: /',
        '',
        "Sitemap: {$sitemapUrl}",
        '',
    ]);

    return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');
Route::get('/catalog', [UserSearchController::class, 'index'])->name('users.catalog');
Route::redirect('/search', '/catalog', 301)->name('users.search');
Route::get('/consents/{consent}', [LegalController::class, 'consent'])->name('legal.consents');
Route::get('/marketing/unsubscribe/{user}', [\App\Http\Controllers\MarketingUnsubscribeController::class, 'confirm'])
    ->middleware('signed')
    ->name('marketing.unsubscribe.confirm');
Route::post('/marketing/unsubscribe/{user}', [\App\Http\Controllers\MarketingUnsubscribeController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('marketing.unsubscribe.submit');

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

// Public profile & feeds
Route::get('/users/{user}', [UserProfileController::class, 'show'])->name('profile.show');
Route::get('/users/{user}/posts', [UserProfileController::class, 'getPosts'])->name('profile.posts.feed');
Route::get('/users/{user}/category/{category}/idols', [UserProfileController::class, 'categoryIdols'])->name('profile.category-idols');
Route::get('/posts/{post}/comments', [UserProfileController::class, 'getComments'])->name('posts.comments.index');
Route::get('/comments/{comment}/replies', [UserProfileController::class, 'getReplies'])->name('comments.replies');
Route::get('/users/{user}/content-packs', [ContentPackController::class, 'indexForProfile'])->name('profile.content-packs.index');
Route::get('/users/{user}/services', [ServiceController::class, 'indexForProfile'])->name('profile.services.index-for-profile');
Route::get('/reviews/epithets', [ReviewController::class, 'epithets'])->name('reviews.epithets');
Route::get('/users/{user}/reviews', [ReviewController::class, 'index'])->name('users.reviews');
Route::get('/help', [HelpController::class, 'page'])->name('help.index');
Route::get('/api/help-center', [HelpController::class, 'index'])->name('help.data');

// Public ban appeal form (signed by opaque token in UserBannedNotification, no login required)
Route::get('/appeals/create', [\App\Http\Controllers\BanAppealController::class, 'create'])->name('appeals.create');
Route::post('/appeals', [\App\Http\Controllers\BanAppealController::class, 'store'])->middleware('throttle:10,1')->name('appeals.store');

// ── Authenticated & Active User Routes ─────────────────────────────────────────
Route::middleware(['auth', 'not_banned'])->group(function () {

    Route::get('/profile', function () {
        return redirect()->route('profile.show', ['user' => auth()->id()]);
    })->name('profile');

    // Verified users
    Route::middleware('verified')->group(function () {
        // Profile editing
        Route::patch('/profile/about', [UserProfileController::class, 'updateAbout'])->name('profile.update.about');
        Route::patch('/profile/traits', [UserProfileController::class, 'updateTraits'])->name('profile.update.traits');
        Route::patch('/profile/interests', [UserProfileController::class, 'updateInterests'])->name('profile.update.interests');
        Route::patch('/profile/languages', [UserProfileController::class, 'updateLanguages'])->name('profile.update.languages');
        Route::patch('/profile/timezone', [UserProfileController::class, 'updateTimezone'])->name('profile.update.timezone');
        Route::patch('/profile/gender', [UserProfileController::class, 'updateGender'])->name('profile.update.gender');
        Route::patch('/profile/birth-date', [UserProfileController::class, 'updateBirthDate'])->name('profile.update.birth-date');
        Route::patch('/profile/header', [UserProfileController::class, 'updateHeader'])->name('profile.update.header');
        Route::post('/profile/voice', [UserProfileController::class, 'updateVoice'])->name('profile.update.voice');
        Route::delete('/profile/voice', [UserProfileController::class, 'deleteVoice'])->name('profile.delete.voice');
        Route::patch('/profile/checklist', [UserProfileController::class, 'updateChecklist'])->name('profile.update.checklist');
        Route::post('/profile/avatar', [UserProfileController::class, 'updateAvatar'])->name('profile.update.avatar');
        Route::delete('/profile/avatar', [UserProfileController::class, 'deleteAvatar'])->name('profile.delete.avatar');
        Route::post('/profile/avatars/{avatar}/activate', [UserProfileController::class, 'activateAvatar'])->name('profile.avatars.activate');
        Route::delete('/profile/avatars/{avatar}', [UserProfileController::class, 'destroyAvatar'])->name('profile.avatars.destroy');
        Route::post('/profile/posts', [UserProfileController::class, 'storePost'])->name('profile.posts.store');
        Route::delete('/profile/posts/{post}', [UserProfileController::class, 'destroyPost'])->name('profile.posts.destroy');
        Route::post('/posts/{post}/like', [UserProfileController::class, 'toggleLike'])->name('posts.like');
        Route::post('/posts/{post}/comments', [UserProfileController::class, 'storeComment'])->name('posts.comments.store');
        Route::delete('/comments/{comment}', [UserProfileController::class, 'destroyComment'])->name('posts.comments.destroy');
        Route::post('/profile/trait-suggestions', [UserProfileController::class, 'storeTraitSuggestion'])->middleware('throttle:10,1')->name('profile.trait-suggestions.store');
        Route::post('/profile/interest-suggestions', [UserProfileController::class, 'storeInterestSuggestion'])->middleware('throttle:10,1')->name('profile.interest-suggestions.store');

        // Following
        Route::get('/tracked', [FollowController::class, 'index'])->name('tracked.index');
        Route::post('/users/{user}/follow', [FollowController::class, 'toggle'])->name('users.follow');
        Route::middleware('feature:donations')->group(function () {
            Route::post('/users/{user}/donate', [DonationController::class, 'store'])->name('users.donate');
            Route::get('/users/{user}/donations', [DonationController::class, 'index'])->name('users.donations');
        });

        // Account settings
        Route::get('/settings', [ProfileController::class, 'edit'])->name('settings.edit');
        Route::patch('/settings', [ProfileController::class, 'update'])->name('settings.update');
        Route::patch('/profile/settings/disallow-idol-messages', [UserProfileController::class, 'toggleDisallowIdolMessages'])->name('profile.settings.disallow-idol-messages');
        Route::delete('/settings', [ProfileController::class, 'destroy'])->name('settings.destroy');
        // Route::get('/profile/customization', [CustomizationController::class, 'index'])->name('profile.customization');

        // Idol application & quiz
        Route::get('/idol/apply', [IdolApplicationController::class, 'show'])->name('idol.apply');
        Route::post('/idol/apply', [IdolApplicationController::class, 'store'])->name('idol.apply.store');
        Route::post('/idol/quiz/start', [QuizController::class, 'start'])->name('idol.quiz.start');
        Route::post('/idol/quiz/answer', [QuizController::class, 'answer'])->name('idol.quiz.answer');

        // Platform FAQ / Guide (client sections for all verified users; idol sections unlocked when is_idol = true)
        Route::get('/guide', [\App\Http\Controllers\Idol\GuideController::class, 'show'])->name('guide');
        Route::redirect('/idol/guide', '/guide', 301)->name('idol.guide');
        Route::post('/idol/guide/welcome-seen', [\App\Http\Controllers\Idol\GuideController::class, 'markWelcomeSeen'])->name('idol.guide.welcome-seen');

        // Idol Self-Employed Onboarding & SBP Requisites (422-ФЗ & Payment Gateway)
        Route::get('/profile/idol-onboarding', [IdolOnboardingController::class, 'show'])->name('profile.idol_onboarding');
        Route::post('/profile/idol-onboarding/inn', [IdolOnboardingController::class, 'submitInn'])->name('profile.idol_onboarding.inn');
        Route::post('/profile/idol-onboarding/payout-requisites', [IdolOnboardingController::class, 'savePayoutRequisites'])->name('profile.idol_onboarding.payout_requisites');
        Route::post('/profile/idol-onboarding/sync', [IdolOnboardingController::class, 'syncTaxStatus'])->name('profile.idol_onboarding.sync');
        Route::post('/profile/idol-onboarding/legal/send-otp', [IdolOnboardingController::class, 'sendLegalOtp'])->middleware('throttle:5,1')->name('profile.idol_onboarding.legal.send_otp');
        Route::post('/profile/idol-onboarding/legal/accept', [IdolOnboardingController::class, 'acceptLegalDocuments'])->middleware('throttle:10,1')->name('profile.idol_onboarding.legal.accept');
        Route::post('/profile/idol-onboarding/legal/revoke-spread', [IdolOnboardingController::class, 'revokeSpreadConsent'])->middleware('throttle:10,1')->name('profile.idol_onboarding.legal.revoke_spread');

        // Services management
        Route::get('/profile/services/for-offer', [ServiceController::class, 'forOffer'])->name('profile.services.for-offer');
        Route::post('/profile/services', [ServiceController::class, 'store'])->name('profile.services.store');
        Route::patch('/profile/services/categories/{category}/description', [UserProfileController::class, 'updateCategoryDescription'])->name('profile.services.category.description');
        Route::patch('/profile/services/{service}', [ServiceController::class, 'update'])->name('profile.services.update');
        Route::post('/profile/services/{service}/toggle-trial', [ServiceController::class, 'toggleTrial'])->name('profile.services.toggle-trial');
        Route::post('/profile/services/{service}/fix-change-request', [ServiceController::class, 'fixChangeRequest'])->name('profile.services.fix-change-request');
        Route::delete('/profile/services/{service}/dismiss-change-request', [ServiceController::class, 'dismissChangeRequest'])->name('profile.services.dismiss-change-request');
        Route::delete('/profile/services/{service}', [ServiceController::class, 'destroy'])->name('profile.services.destroy');

        // Content packs
        Route::post('/content-packs', [ContentPackController::class, 'store'])->name('content-packs.store');
        Route::post('/content-packs/purchase', [ContentPackPurchaseController::class, 'store'])->middleware('throttle:30,1')->name('content-packs.purchase');
        Route::post('/content-packs/{pack}/view', [ContentPackPurchaseController::class, 'markAsViewed'])->name('content-packs.view');
        Route::patch('/content-packs/{pack}', [ContentPackController::class, 'update'])->name('content-packs.update');
        Route::post('/content-packs/{pack}/publish', [ContentPackController::class, 'publish'])->name('content-packs.publish');
        Route::post('/content-packs/{pack}/toggle-visibility', [ContentPackController::class, 'toggleVisibility'])->name('content-packs.toggle-visibility');
        Route::post('/content-packs/{pack}/fix-change-request', [ContentPackController::class, 'fixChangeRequest'])->name('content-packs.fix-change-request');
        Route::patch('/content-packs/{pack}/cover', [ContentPackController::class, 'updateCover'])->name('content-packs.cover');
        Route::patch('/content-packs/{pack}/title', [ContentPackController::class, 'updateTitle'])->name('content-packs.title');
        Route::patch('/content-packs/{pack}/description', [ContentPackController::class, 'updateDescription'])->name('content-packs.description');
        Route::patch('/content-packs/{pack}/price', [ContentPackController::class, 'updatePrice'])->name('content-packs.price');
        Route::delete('/content-packs/{pack}', [ContentPackController::class, 'destroy'])->name('content-packs.destroy');
        Route::delete('/content-packs/{pack}/dismiss-change-request', [ContentPackController::class, 'dismissChangeRequest'])->name('content-packs.dismiss-change-request');

        // Gallery
        Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
        Route::get('/gallery/photos', [GalleryController::class, 'photos'])->name('gallery.photos');
        Route::get('/gallery/packs', [GalleryController::class, 'packs'])->name('gallery.packs');
    });

    // Reports (throttled)
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('reports.store');

    // Push subscriptions
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Avatar Frames
    Route::get('/api/avatar-frames', [AvatarFrameController::class, 'index'])->name('avatar-frames.index');
    Route::post('/api/avatar-frames/{avatarFrame}/purchase', [AvatarFrameController::class, 'purchase'])->middleware('throttle:30,1')->name('avatar-frames.purchase');
    Route::post('/api/avatar-frames/{avatarFrame}/equip', [AvatarFrameController::class, 'equip'])->name('avatar-frames.equip');
    Route::post('/api/avatar-frames/unequip', [AvatarFrameController::class, 'unequip'])->name('avatar-frames.unequip');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/notifications/service', [NotificationController::class, 'service'])->name('notifications.service');
    Route::patch('/notifications/service/read-all', [NotificationController::class, 'markAllServiceRead'])->name('notifications.service.read-all');
    Route::get('/notifications/orders', [NotificationController::class, 'orders'])->name('notifications.orders');
    Route::patch('/notifications/orders/read-all', [NotificationController::class, 'markAllOrdersRead'])->name('notifications.orders.read-all');
    Route::patch('/notifications/messages/read-all', [NotificationController::class, 'markAllMessagesRead'])->name('notifications.messages.read-all');
    Route::patch('/notifications/follows/read-all', [NotificationController::class, 'markAllFollowsRead'])->name('notifications.follows.read-all');
    Route::get('/notifications/combined', [NotificationController::class, 'combined'])->name('notifications.combined');
    Route::patch('/broadcasts/{id}/read', [NotificationController::class, 'markBroadcastRead'])->name('broadcasts.read');

    // Conversations / Chat
    Route::get('/conversations', [ConversationController::class, 'index'])->name('conversations.index');
    Route::get('/conversations/check/{user}', [ConversationController::class, 'check'])->name('conversations.check');
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::patch('/conversations/{conversation}/read', [ConversationController::class, 'read'])->name('conversations.read');
    Route::post('/conversations', [ConversationController::class, 'store'])->name('conversations.store');
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'message'])->middleware('throttle:120,1')->name('conversations.message');
    Route::post('/conversations/{conversation}/upload', [ConversationController::class, 'upload'])->middleware('throttle:30,1')->name('conversations.upload');
    Route::post('/conversations/{conversation}/offer-services', [ConversationController::class, 'offerServices'])->name('conversations.offer-services');
    Route::post('/conversations/{conversation}/telemost-invite', [ConversationController::class, 'sendTelemostInvite'])->middleware('throttle:20,1')->name('conversations.telemost-invite');
    Route::post('/conversations/{conversation}/block', [ConversationController::class, 'block'])->name('conversations.block');
    Route::delete('/conversations/{conversation}/block', [ConversationController::class, 'unblock'])->name('conversations.unblock');

    // Orders & Wallet (verified users only)
    Route::middleware('verified')->group(function () {
        // Orders
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/disputable', [OrderController::class, 'disputable'])->name('orders.disputable');
        Route::patch('/orders/{order}/accept', [OrderController::class, 'accept'])->middleware('throttle:30,1')->name('orders.accept');
        Route::patch('/orders/{order}/pay', [OrderController::class, 'pay'])->middleware('throttle:30,1')->name('orders.pay');
        Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:30,1')->name('orders.cancel');
        Route::patch('/orders/{order}/confirm-completion', [OrderController::class, 'confirmCompletion'])->middleware('throttle:30,1')->name('orders.confirm-completion');
        Route::post('/orders/{order}/dispute', [OrderController::class, 'dispute'])->middleware('throttle:30,1')->name('orders.dispute');
        Route::post('/orders/{order}/items', [OrderController::class, 'addItem'])->middleware('throttle:30,1')->name('orders.items.add');
        Route::post('/reviews/{review}/dispute', [ReviewDisputeController::class, 'store'])->middleware('throttle:30,1')->name('reviews.dispute.store');
        Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:30,1')->name('orders.store');
        Route::post('/orders/{order}/review', [ReviewController::class, 'store'])->middleware('throttle:20,1')->name('orders.review.store');

        // News: [DORMANT] News module is currently inactive/dormant by design. Will be resumed when needed.

        // Wallet / Finances / Payments
        Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
        Route::redirect('/wallet/index', '/wallet')->name('wallet.index');
        Route::get('/api/wallet', [WalletController::class, 'showJson'])->name('wallet.data');
        Route::get('/api/wallet/holds', [WalletController::class, 'holds'])->name('wallet.holds');
        Route::post('/api/wallet/withdraw', [WalletController::class, 'withdraw'])->middleware('throttle:30,1')->name('wallet.withdraw');
        Route::get('/api/wallet/reports', [WalletController::class, 'reports'])->name('wallet.reports');
        Route::get('/wallet/reports/csv', [WalletController::class, 'exportReportsCsv'])->name('wallet.reports.csv');
        Route::get('/wallet/reports/pdf', [WalletController::class, 'exportReportsPdf'])->name('wallet.reports.pdf');
        Route::get('/api/wallet/annual-summary/{year}', [WalletController::class, 'annualSummary'])->whereNumber('year')->name('wallet.annual-summary');
        Route::get('/wallet/annual-summary/{year}/csv', [WalletController::class, 'exportAnnualSummaryCsv'])->whereNumber('year')->name('wallet.annual-summary.csv');
        Route::get('/wallet/annual-summary/{year}/pdf', [WalletController::class, 'exportAnnualSummaryPdf'])->whereNumber('year')->name('wallet.annual-summary.pdf');
    });

    if (app()->environment(['local', 'testing'])) {
        Route::get('/stub-payments/pay/{operationId}', [StubPaymentController::class, 'show'])->name('stub-payments.show');
        Route::post('/stub-payments/pay/{operationId}', [StubPaymentController::class, 'process'])->name('stub-payments.process');
    }
});

require __DIR__.'/auth.php';
