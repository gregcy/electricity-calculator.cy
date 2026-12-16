<?php

use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\LlmsTxtController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/llms.txt', [LlmsTxtController::class, 'show']);
Route::get('/{lang?}', [CalculatorController::class, 'index']);
Route::post('/{lang?}', [CalculatorController::class, 'calculate'])->name('calculator.calculate');
