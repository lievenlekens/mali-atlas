<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\ExactController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PlanItemsController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:5,1');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/forgot-password', [\App\Http\Controllers\PasswordController::class, 'showForgot'])->name('password.request');
Route::post('/forgot-password', [\App\Http\Controllers\PasswordController::class, 'sendReset'])->middleware('throttle:5,10')->name('password.email');
Route::get('/reset-password/{token}', [\App\Http\Controllers\PasswordController::class, 'showReset'])->name('password.reset');
Route::post('/reset-password', [\App\Http\Controllers\PasswordController::class, 'reset'])->middleware('throttle:10,10')->name('password.update');

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => auth()->user()->isInternal() ? redirect()->route('cockpit') : redirect()->route('portal.home'))->name('home');
    Route::get('/cockpit', [\App\Http\Controllers\CockpitController::class, 'index'])->name('cockpit');
    Route::get('/wachtwoord', [AuthController::class, 'showPassword'])->name('password');
    Route::put('/wachtwoord', [AuthController::class, 'updatePassword']);

    // Omgeving voor klanten en partners: alleen wat gedeeld is.
    Route::get('/mijn', [PortalController::class, 'index'])->name('portal.home');
    Route::get('/mijn/plannen/{plan}', [PortalController::class, 'plan'])->name('portal.plan');
    Route::get('/mijn/plannen/{plan}/afdruk', [PortalController::class, 'print'])->name('portal.print');
    Route::get('/rapporten/{report}/download', [ResultController::class, 'download'])->name('reports.download');
    Route::get('/advertenties/{creative}', [ResultController::class, 'creative'])->name('creatives.show');
    Route::post('/mijn/advertenties/{creative}/reactie', [PortalController::class, 'react'])->name('creatives.react');
    Route::get('/logo/{client}', [ClientController::class, 'showLogo'])->name('clients.logo.show');

    // Mali Media intern
    Route::middleware('intern')->group(function () {
        Route::get('/klanten', [ClientController::class, 'index'])->name('clients.index');
        Route::post('/klanten', [ClientController::class, 'store'])->name('clients.store');
        Route::get('/klanten/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::put('/klanten/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('/klanten/{client}/toegang', [ClientController::class, 'attach'])->name('clients.attach');
        Route::delete('/klanten/{client}/toegang/{user}', [ClientController::class, 'detach'])->name('clients.detach');

        Route::post('/klanten/{client}/plannen', [PlanController::class, 'store'])->name('plans.store');
        Route::get('/plannen/{plan}', [PlanController::class, 'show'])->name('plans.show');
        Route::put('/plannen/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::post('/plannen/{plan}/delen', [PlanController::class, 'share'])->name('plans.share');
        Route::post('/plannen/{plan}/niet-delen', [PlanController::class, 'unshare'])->name('plans.unshare');
        Route::post('/plannen/{plan}/kopie', [PlanController::class, 'duplicate'])->name('plans.duplicate');
        Route::get('/plannen/{plan}/afdruk', [PlanController::class, 'print'])->name('plans.print');
        Route::get('/plannen/{plan}/logboek', [PlanController::class, 'log'])->name('plans.log');

        Route::post('/plannen/{plan}/markten', [PlanItemsController::class, 'storeMarket'])->name('markets.store');
        Route::put('/markten/{market}', [PlanItemsController::class, 'updateMarket'])->name('markets.update');
        Route::put('/plannen/{plan}/markten-en-kanalen', [PlanItemsController::class, 'updateAll'])->name('markets.bulk');
        Route::delete('/markten/{market}', [PlanItemsController::class, 'destroyMarket'])->name('markets.destroy');
        Route::post('/markten/{market}/kanalen', [PlanItemsController::class, 'storePlacement'])->name('placements.store');
        Route::put('/kanalen/{placement}', [PlanItemsController::class, 'updatePlacement'])->name('placements.update');
        Route::put('/kanalen/{placement}/opvolging', [PlanItemsController::class, 'trackPlacement'])->name('placements.track');
        Route::delete('/kanalen/{placement}', [PlanItemsController::class, 'destroyPlacement'])->name('placements.destroy');
        Route::post('/plannen/{plan}/beslissingen', [PlanItemsController::class, 'storeDecision'])->name('decisions.store');
        Route::post('/plannen/{plan}/taken', [PlanItemsController::class, 'storeTask'])->name('tasks.store');
        Route::put('/taken/{task}', [PlanItemsController::class, 'updateTask'])->name('tasks.update');

        Route::post('/klanten/{client}/logo', [ClientController::class, 'logo'])->name('clients.logo');

        // Maandrapporten en resultaten (nooit automatisch: opladen, voorstel, bevestigen)
        Route::post('/plannen/{plan}/rapporten', [ResultController::class, 'upload'])->name('results.upload');
        Route::get('/plannen/{plan}/rapporten/{report}/verwerken', [ResultController::class, 'process'])->name('results.process');
        Route::post('/plannen/{plan}/rapporten/{report}/verwerken', [ResultController::class, 'confirm'])->name('results.confirm');
        Route::post('/plannen/{plan}/rapporten/{report}/delen', [ResultController::class, 'toggle'])->name('results.toggle');
        Route::delete('/plannen/{plan}/rapporten/{report}', [ResultController::class, 'destroy'])->name('results.destroy');
        Route::put('/plannen/{plan}/hoogtepunten/{month}', [ResultController::class, 'saveHighlight'])->whereNumber('month')->name('highlights.save');
        Route::post('/plannen/{plan}/advertenties/{creative}/zichtbaar', [ResultController::class, 'toggleCreative'])->name('creatives.toggle');
        Route::put('/plannen/{plan}/resultaten/{month}', [ResultController::class, 'manual'])->whereNumber('month')->name('results.manual');

        // Commissie-afrekening per maand en zoeken in Exact Online
        Route::put('/plannen/{plan}/commissie/{month}', [CommissionController::class, 'update'])->whereNumber('month')->name('commission.update');
        Route::get('/plannen/{plan}/commissie/exact', [CommissionController::class, 'exact'])->name('commission.exact');
        Route::post('/plannen/{plan}/commissie/exact', [CommissionController::class, 'link'])->name('commission.link');
        Route::post('/plannen/{plan}/commissie/exact/verversen', [CommissionController::class, 'refresh'])->name('commission.refresh');

        Route::middleware('beheerder')->group(function () {
            Route::get('/gebruikers', [UserController::class, 'index'])->name('users.index');
            Route::post('/gebruikers', [UserController::class, 'store'])->name('users.store');
            Route::put('/gebruikers/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/gebruikers/{user}/uitnodigen', [UserController::class, 'invite'])->name('users.invite');
            Route::get('/exact', [ExactController::class, 'index'])->name('exact.index');
            Route::post('/exact/app', [ExactController::class, 'credentials'])->name('exact.credentials');
            Route::get('/exact/koppelen', [ExactController::class, 'connect'])->name('exact.connect');
            Route::get('/exact/callback', [ExactController::class, 'callback'])->name('exact.callback');
            Route::post('/exact/ontkoppelen', [ExactController::class, 'disconnect'])->name('exact.disconnect');
        });
    });
});
