<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Courses\Http\Controllers\Api\CourseController;
use App\Modules\Identity\Http\Controllers\Api\MeController;
use App\Modules\Identity\Http\Controllers\Api\MemberController;
use App\Modules\Identity\Http\Controllers\Api\RoleController;
use App\Modules\Organization\Http\Controllers\Api\BranchController;
use Illuminate\Support\Facades\Route;

/*
| Academy API, /api/v1 on the academy's own host only. Tokens are issued
| per academy and are refused on any other host.
*/
Route::middleware(['zone:tenant', 'auth:sanctum', 'api.user', 'member', 'mfa', 'throttle:120,1'])
    ->name('api.')
    ->group(function () {
        Route::get('me', MeController::class)->name('me');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/{membership}', [MemberController::class, 'show'])->name('members.show');
        Route::post('members/{membership}/roles', [MemberController::class, 'assignRole'])->name('members.roles.store');
        Route::delete('members/{membership}/roles/{assignment}', [MemberController::class, 'removeRole'])->name('members.roles.destroy');

        Route::apiResource('branches', BranchController::class);

        Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
        Route::get('courses/{course}', [CourseController::class, 'show'])->whereUuid('course')->name('courses.show');
        Route::get('courses/{course}/enrollments', [CourseController::class, 'enrollments'])->whereUuid('course')->name('courses.enrollments.index');
        Route::post('courses/{course}/enrollments', [CourseController::class, 'enroll'])->whereUuid('course')->name('courses.enrollments.store');

        Route::get('audit-logs', [AuditLogController::class, 'api'])->name('audit-logs.index');
    });
