<?php

use App\Http\Controllers\AssignRoleController;
use App\Http\Controllers\ChangeMemberStatusController;
use App\Http\Controllers\CreateContributionController;
use App\Http\Controllers\CreateGroupController;
use App\Http\Controllers\CreateLoanController;
use App\Http\Controllers\CreateMemberController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecideLoanController;
use App\Http\Controllers\DisburseLoanController;
use App\Http\Controllers\EditMemberController;
use App\Http\Controllers\LinkMemberLoginController;
use App\Http\Controllers\ListLoansController;
use App\Http\Controllers\ListMembersController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShowLoanController;
use App\Http\Controllers\ShowMemberStatementController;
use App\Http\Controllers\StoreContributionController;
use App\Http\Controllers\StoreGroupController;
use App\Http\Controllers\StoreLoanController;
use App\Http\Controllers\StoreMemberController;
use App\Http\Controllers\StoreRepaymentController;
use App\Http\Controllers\SwitchGroupController;
use App\Http\Controllers\UpdateMemberController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/groups/create', CreateGroupController::class)->name('groups.create');
    Route::post('/groups', StoreGroupController::class)->name('groups.store');
    Route::get('/contributions/create', CreateContributionController::class)->name('contributions.create');
    Route::post('/contributions', StoreContributionController::class)->name('contributions.store');
    Route::get('/loans', ListLoansController::class)->name('loans.index');
    Route::get('/loans/create', CreateLoanController::class)->name('loans.create');
    Route::post('/loans', StoreLoanController::class)->name('loans.store');
    Route::get('/loans/{loan}', ShowLoanController::class)
        ->whereNumber('loan')
        ->name('loans.show');
    Route::post('/loans/{loan}/decision', DecideLoanController::class)
        ->whereNumber('loan')
        ->name('loans.decide');
    Route::post('/loans/{loan}/disbursement', DisburseLoanController::class)
        ->whereNumber('loan')
        ->name('loans.disburse');
    Route::post('/loans/{loan}/repayments', StoreRepaymentController::class)
        ->whereNumber('loan')
        ->name('loans.repay');
    Route::get('/members', ListMembersController::class)->name('members.index');
    Route::get('/members/create', CreateMemberController::class)->name('members.create');
    Route::post('/members', StoreMemberController::class)->name('members.store');
    Route::get('/members/{member}/edit', EditMemberController::class)
        ->whereNumber('member')
        ->name('members.edit');
    Route::put('/members/{member}', UpdateMemberController::class)
        ->whereNumber('member')
        ->name('members.update');
    Route::put('/members/{member}/status', ChangeMemberStatusController::class)
        ->whereNumber('member')
        ->name('members.status');
    Route::put('/members/{member}/login', LinkMemberLoginController::class)
        ->whereNumber('member')
        ->name('members.login');
    Route::put('/members/{member}/role', AssignRoleController::class)
        ->whereNumber('member')
        ->name('members.role');
    Route::get('/members/{member}/statement', ShowMemberStatementController::class)
        ->whereNumber('member')
        ->name('members.statement');
    Route::put('/current-group', SwitchGroupController::class)->name('current-group.update');
});

require __DIR__.'/auth.php';
