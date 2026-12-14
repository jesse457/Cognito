<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AssistantController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin routes (prefix: /admin, middleware: auth + role:admin)
|--------------------------------------------------------------------------
| These routes manage user accounts and list courses and classes in a
| read-only inventory.
|
*/

Route::get('/', DashboardController::class)->name('dashboard');

// This assistant gives read-only answers based on current platform totals.
Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
Route::post('assistant/chat', [AssistantController::class, 'store'])->middleware('throttle:20,1')->name('assistant.chat');

Route::get('users', [UserController::class, 'index'])->name('users.index');
Route::post('users/invite', [UserController::class, 'invite'])->middleware('throttle:10,1')->name('users.invite');
Route::post('users/{user}/resend-invitation', [UserController::class, 'resendInvitation'])->whereNumber('user')->middleware('throttle:10,1')->name('users.resendInvitation');
Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->whereNumber('user')->name('users.role');
Route::delete('users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');

Route::get('courses', [InventoryController::class, 'courses'])->name('courses.index');
Route::get('classrooms', [InventoryController::class, 'classrooms'])->name('classrooms.index');
