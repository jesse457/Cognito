<?php

declare(strict_types=1);

use App\Http\Controllers\GroupController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Community routes (prefix: /community)
|--------------------------------------------------------------------------
| Learner-made groups. The course library and lessons live under /student so
| enrollment and sequential access are enforced in one place.
|
*/

Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
Route::post('groups', [GroupController::class, 'store'])->name('groups.store');
Route::get('groups/{group}', [GroupController::class, 'show'])->whereNumber('group')->name('groups.show');
Route::post('groups/{group}/join', [GroupController::class, 'join'])->whereNumber('group')->name('groups.join');
Route::delete('groups/{group}/leave', [GroupController::class, 'leave'])->whereNumber('group')->name('groups.leave');
