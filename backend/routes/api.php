<?php

use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\VoiceTestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);
    Route::get('/sessions', [VoiceTestController::class, 'sessions']);
    Route::get('/tts-audio/{filename}', [VoiceTestController::class, 'ttsAudio']);

    Route::get('/agents', [AgentController::class, 'index']);
    Route::get('/agents/{id}', [AgentController::class, 'show']);
    Route::patch('/agents/{id}', [AgentController::class, 'update']);

    Route::post('/agents/{id}/test/start', [VoiceTestController::class, 'start']);
    Route::post('/agents/{id}/test/turn', [VoiceTestController::class, 'turn'])
        ->middleware('throttle:voice-turn');
    Route::post('/agents/{id}/test/end', [VoiceTestController::class, 'end']);
});
