<?php

use App\Http\Controllers\Panel\AdminController;
use App\Http\Controllers\Panel\CompanyController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\DepartmentController;
use App\Http\Controllers\Panel\MembershipController;
use App\Http\Controllers\Panel\RoleController;
use App\Http\Controllers\Panel\SlaController;
use App\Http\Controllers\Panel\TicketCategoryController;
use App\Http\Controllers\Panel\TicketController as AdminTicketController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'level:creator,admin'])
    ->prefix('panel')
    ->as('panel.')
    ->group(function () {
        Route::get('/menu', [DashboardController::class, 'index'])->name('menu');
        Route::get('/reports', [DashboardController::class, 'reports'])->name('reports.index');


        Route::resource('roles', RoleController::class)->except(['show']);
        Route::resource('companies', CompanyController::class);
        Route::resource('departments', DepartmentController::class);
        Route::resource('categories', TicketCategoryController::class);


        Route::get('/users', [AdminController::class, 'index'])->name('users.index');
        Route::get('/users/{user}/edit', [AdminController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [AdminController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminController::class, 'destroy'])->name('users.destroy');


        Route::get('/tickets', [AdminTicketController::class, 'index'])->name('tickets.index');
        Route::put('/tickets/{ticket}/close', [AdminTicketController::class, 'close'])->name('tickets.close');
        Route::post('/tickets/{ticket}/assign', [AdminTicketController::class, 'assign'])->name('tickets.assign');
        Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->name('tickets.show');
        Route::put('/tickets/{ticket}/status', [AdminTicketController::class, 'status'])->name('tickets.status');
        Route::post('/tickets/{ticket}/reply', [AdminTicketController::class, 'reply'])->name('tickets.reply');


        Route::get('/membership', [MembershipController::class, 'index'])->name('membership.index');
        Route::get('/membership/{user}/edit', [MembershipController::class, 'edit'])->name('membership.edit');
        Route::put('/membership/{user}', [MembershipController::class, 'update'])->name('membership.update');


        Route::get('/slas', [SlaController::class, 'index'])->name('slas.index');
        Route::put('/slas', [SlaController::class, 'update'])->name('slas.update');
    });