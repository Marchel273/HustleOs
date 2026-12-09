<?php

use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/whatsapp/status', [WhatsAppWebhookController::class, 'status'])->name('api.whatsapp.status');
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'handle'])->name('api.whatsapp.webhook');
