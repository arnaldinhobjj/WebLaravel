<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\AiSkillController;
use App\Http\Controllers\AiTaskController;
use Illuminate\Support\Facades\Route;

// AI: chat with your own local AI, saved per person; tokens for your AI to use Fort Vale (MCP).
Route::prefix('ai')->name('ai.')->controller(AiController::class)->group(function () {
    Route::middleware('can:ai.chat')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/images', 'storeImage')->middleware('throttle:60,1')->name('images.store');
        Route::get('/images/{image}', 'showImage')->where('image', '[0-9a-f-]{36}\\.(png|jpg|gif|webp)')->name('images.show');
        Route::put('/settings', 'saveSettings')->name('settings');
        Route::post('/connections', 'storeConnection')->name('connections.store');
        Route::put('/connections/{connection}', 'updateConnection')->name('connections.update');
        Route::delete('/connections/{connection}', 'destroyConnection')->name('connections.destroy');
        Route::post('/conversations', 'storeConversation')->name('conversations.store');
        Route::post('/conversations/{conversation}/messages', 'storeMessages')->name('messages.store');
        Route::patch('/conversations/{conversation}', 'renameConversation')->name('conversations.rename');
        Route::delete('/conversations/{conversation}', 'destroyConversation')->name('conversations.destroy');
    });
    Route::middleware('can:ai.chat')->controller(AiTaskController::class)->prefix('tasks')->name('tasks.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{task}', 'show')->name('show');
        Route::post('/{task}/seen', 'seen')->name('seen');
        Route::post('/{task}/cancel', 'cancel')->name('cancel');
        Route::delete('/{task}', 'dismiss')->name('dismiss');
    });
    Route::middleware('can:ai.chat')->controller(AiSkillController::class)->group(function () {
        Route::get('/skills', 'index')->name('skills');
        Route::put('/skills/{name}/switch', 'toggle')->where('name', '[A-Za-z0-9_.-]+')->name('skills.toggle');
        Route::post('/skills/{name}/run', 'run')->where('name', '[A-Za-z0-9_.-]+')->middleware('throttle:ai-chat-skills')->name('skills.run');
        Route::post('/recipes/{name}', 'recipe')->where('name', '[A-Za-z0-9_.-]+')->name('recipes.show');
    });
    Route::middleware('can:ai.connect')->group(function () {
        Route::post('/tokens', 'storeToken')->name('tokens.store');
        Route::delete('/tokens/{token}', 'destroyToken')->name('tokens.destroy');
    });
});
