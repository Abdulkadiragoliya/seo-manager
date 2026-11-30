<?php

declare(strict_types=1);

use abdulkadir\seomanager\controllers\SitemapController;
use Illuminate\Support\Facades\Route;

/**
 * Frontend web routes for SEO Manager.
 */
Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('seo-manager.sitemap.xml');
Route::get('sitemap-{siteHandle}.xml', [SitemapController::class, 'site'])->name('seo-manager.sitemap.site');
