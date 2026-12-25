<?php

use Modules\Landing\App\Http\Controllers\Web as Web;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;

Route::get('/', [Web\WebController::class, 'index'])->name('home');
Route::get('/about-us', [Web\AboutController::class, 'index'])->name('about.index');
Route::get('/terms-conditions', [Web\TermServiceController::class, 'index'])->name('term.index');
Route::get('/privacy-policy', [Web\PolicyController::class, 'index'])->name('policy.index');
Route::get('/contact-us', [Web\ContactController::class, 'index'])->name('contact.index');
Route::post('/contact/store', [Web\ContactController::class, 'store'])->name('contact.store');
Route::resource('blogs', Web\BlogController::class)->only('index', 'show', 'store');
Route::get('/plans', [Web\PlanController::class, 'index'])->name('plan.index');
Route::get('/filter-blogs-by-tag', [Web\BlogController::class, 'filterBlogsByTag'])->name('frontend.tag.filter');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/cache-clear', function () {
        Artisan::call('cache:clear');
        return back()->with('success', __('Cache has been cleared.'));
    })->name('landing.cache-clear');

    Route::get('/publish', function () {
        abort_if(app()->isProduction(), 403, 'Disabled in production.');
        Artisan::call('cache:clear');
        Artisan::call('module:migrate Landing');
        Artisan::call('module:seed Landing');
        Artisan::call('module:publish Landing');
        return 'success';
    })->name('landing.publish');

    Route::get('/reset', function () {
        abort_if(app()->isProduction(), 403, 'Database reset is permanently disabled in production.');
        Artisan::call('cache:clear');
        Artisan::call('migrate:fresh --seed');
        return back()->with('success', __('Restart.'));
    })->name('landing.reset');
});
