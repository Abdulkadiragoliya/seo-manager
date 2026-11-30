<?php

declare(strict_types=1);

use abdulkadir\seomanager\controllers\CpController;
use Illuminate\Support\Facades\Route;

/**
 * Control Panel routes for SEO Manager on Craft CMS 6.
 * Prefix '{cpTrigger}' is already provided by Craft's HasRoutes trait.
 */
Route::prefix('seo-manager')->group(function () {
    Route::get('/', [CpController::class, 'dashboard'])->name('seo-manager.dashboard');
    Route::get('dashboard', [CpController::class, 'dashboard']);
    Route::get('metadata', [CpController::class, 'metadata'])->name('seo-manager.metadata');
    Route::get('redirects', [CpController::class, 'redirects'])->name('seo-manager.redirects');
    Route::get('redirects/new', [CpController::class, 'redirectEdit']);
    Route::get('redirects/{id}', [CpController::class, 'redirectEdit'])->whereNumber('id');
    Route::get('not-found', [CpController::class, 'notFound'])->name('seo-manager.notFound');
    Route::get('analysis', [CpController::class, 'analysis'])->name('seo-manager.analysis');
    Route::get('sitemap', [CpController::class, 'sitemap'])->name('seo-manager.sitemap');
    Route::get('schema', [CpController::class, 'schema'])->name('seo-manager.schema');
    Route::get('short-links', [CpController::class, 'shortLinks'])->name('seo-manager.shortLinks');
    Route::get('short-links/new', [CpController::class, 'shortLinkEdit']);
    Route::get('short-links/{id}', [CpController::class, 'shortLinkEdit'])->whereNumber('id');
    Route::get('reports/chains', [CpController::class, 'chains'])->name('seo-manager.chains');
    Route::get('reports/loops', [CpController::class, 'loops'])->name('seo-manager.loops');
    Route::get('reports/destinations', [CpController::class, 'destinations'])->name('seo-manager.destinations');
    Route::get('import-export', [CpController::class, 'importExport'])->name('seo-manager.importExport');
    Route::get('audit', [CpController::class, 'audit'])->name('seo-manager.audit');
    Route::get('settings', [CpController::class, 'settings'])->name('seo-manager.settings');
});
