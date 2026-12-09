<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\WhatsAppBotController;
use App\Http\Middleware\EnsureWorkspaceUnlocked;
use Illuminate\Support\Facades\Route;

Route::get('/lock', [SecurityController::class, 'showLock'])->name('lock.show');
Route::post('/lock/unlock', [SecurityController::class, 'unlock'])
    ->middleware('throttle:10,1')
    ->name('lock.unlock');

Route::middleware([EnsureWorkspaceUnlocked::class])->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('/keuangan', [DashboardController::class, 'index'])->defaults('section', 'keuangan')->name('dashboard.keuangan');
    Route::get('/whatsapp', [DashboardController::class, 'index'])->defaults('section', 'whatsapp')->name('dashboard.whatsapp');
    Route::get('/freelance', [DashboardController::class, 'index'])->defaults('section', 'freelance')->name('dashboard.freelance');

    Route::post('/security/lock', [SecurityController::class, 'lock'])->name('security.lock');
    Route::post('/security/pin', [SecurityController::class, 'updatePin'])->name('security.pin.update');
    Route::delete('/security/pin', [SecurityController::class, 'disablePin'])->name('security.pin.disable');

    Route::post('/transactions', [DashboardController::class, 'storeTransaction'])->name('transactions.store');
    Route::post('/transactions/{transaction}/purchase', [DashboardController::class, 'purchaseWishlist'])->name('transactions.purchase');
    Route::delete('/transactions/{transaction}', [DashboardController::class, 'destroyTransaction'])->name('transactions.destroy');
    Route::post('/budget-cycles', [DashboardController::class, 'storeBudgetCycle'])->name('budget-cycles.store');
    Route::post('/budget-cycles/mbanking', [DashboardController::class, 'updateMbankingBalance'])->name('budget-cycles.mbanking');

    Route::post('/locked-bills', [DashboardController::class, 'storeLockedBill'])->name('locked-bills.store');
    Route::post('/locked-bills/{lockedBill}/pay', [DashboardController::class, 'payLockedBill'])->name('locked-bills.pay');
    Route::post('/locked-bills/{lockedBill}/reopen', [DashboardController::class, 'reopenLockedBill'])->name('locked-bills.reopen');
    Route::delete('/locked-bills/{lockedBill}', [DashboardController::class, 'destroyLockedBill'])->name('locked-bills.destroy');

    Route::post('/routines/{routineAnchor}/toggle', [DashboardController::class, 'toggleRoutine'])->name('routines.toggle');
    Route::get('/activities/spin', [DashboardController::class, 'spinActivity'])->name('activities.spin');

    Route::get('/reply-queues', [DashboardController::class, 'listReplyQueues'])->name('reply-queues.index');
    Route::post('/reply-queues', [DashboardController::class, 'storeReplyQueue'])->name('reply-queues.store');
    Route::post('/reply-queues/{replyQueue}/reply', [DashboardController::class, 'markAsReplied'])->name('reply-queues.reply');
    Route::post('/reply-queues/{replyQueue}/send-whatsapp', [WhatsAppBotController::class, 'sendReply'])->name('reply-queues.send-whatsapp');

    Route::get('/whatsapp/session', [WhatsAppBotController::class, 'sessionStatus'])->name('whatsapp.session');
    Route::post('/whatsapp/session/start', [WhatsAppBotController::class, 'startSession'])->name('whatsapp.session.start');
    Route::get('/whatsapp/qr', [WhatsAppBotController::class, 'qrImage'])->name('whatsapp.qr');
    Route::post('/whatsapp/pairing-code', [WhatsAppBotController::class, 'requestPairingCode'])->name('whatsapp.pairing-code');

    Route::post('/chatbot/settings', [WhatsAppBotController::class, 'updateSettings'])->name('chatbot.settings');
    Route::post('/chatbot/rules', [WhatsAppBotController::class, 'storeRule'])->name('chatbot.rules.store');
    Route::post('/chatbot/rules/{chatbotRule}/toggle', [WhatsAppBotController::class, 'toggleRule'])->name('chatbot.rules.toggle');
    Route::delete('/chatbot/rules/{chatbotRule}', [WhatsAppBotController::class, 'destroyRule'])->name('chatbot.rules.destroy');

    Route::get('/jobs/live', [DashboardController::class, 'liveMonitorJobs'])->name('jobs.live');
    Route::post('/jobs/fetch', [DashboardController::class, 'fetchJobs'])->name('jobs.fetch');
    Route::patch('/jobs/{freelanceJob}/status', [DashboardController::class, 'updateJobStatus'])->name('jobs.status');
    Route::patch('/jobs/{freelanceJob}/follow-up', [DashboardController::class, 'snoozeFollowUp'])->name('jobs.follow-up');
    Route::post('/freelance-radar/settings', [DashboardController::class, 'updateRadarSettings'])->name('freelance-radar.settings');
    Route::post('/freelance-radar/test-alert', [DashboardController::class, 'testRadarAlert'])->name('freelance-radar.test-alert');
});
