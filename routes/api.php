<?php

use App\Http\Controllers\RagChatController;
use Illuminate\Support\Facades\Route;

Route::post('/tanya-rag', RagChatController::class)
    ->middleware('throttle:10,1');
