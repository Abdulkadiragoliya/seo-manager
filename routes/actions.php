<?php

declare(strict_types=1);

use abdulkadir\seomanager\controllers\ActionController;
use Illuminate\Support\Facades\Route;

/**
 * Action routes for SEO Manager.
 * Prefix '{cpActionTrigger}/seo-manager' and '{actionTrigger}/seo-manager' are handled by HasRoutes.
 */

// Redirects
Route::match(['get', 'post'], 'redirects/save', [ActionController::class, 'saveRedirect']);
Route::match(['get', 'post'], 'redirects/toggle', [ActionController::class, 'toggleRedirect']);
Route::match(['get', 'post'], 'redirects/delete', [ActionController::class, 'deleteRedirect']);
Route::match(['get', 'post'], 'redirects/bulk', [ActionController::class, 'bulkRedirects']);

// 404 Not Found
Route::match(['get', 'post'], 'not-found/mark-resolved', [ActionController::class, 'markResolvedNotFound']);
Route::match(['get', 'post'], 'not-found/mark-ignored', [ActionController::class, 'markIgnoredNotFound']);
Route::match(['get', 'post'], 'not-found/clear', [ActionController::class, 'clearNotFound']);
Route::match(['get', 'post'], 'not-found/bulk', [ActionController::class, 'bulkNotFound']);

// Short Links
Route::match(['get', 'post'], 'short-links/save', [ActionController::class, 'saveShortLink']);
Route::match(['get', 'post'], 'short-links/delete', [ActionController::class, 'deleteShortLink']);

// Reports & Tools
Route::match(['get', 'post'], 'reports/optimize-chain', [ActionController::class, 'optimizeChain']);
Route::match(['get', 'post'], 'reports/run-destination-check', [ActionController::class, 'runDestinationCheck']);
Route::match(['get', 'post'], 'reports/scan-all-destinations', [ActionController::class, 'scanAllDestinations']);

// Import & Export
Route::match(['get', 'post'], 'import-export/preview', [ActionController::class, 'previewImportCsv']);
Route::match(['get', 'post'], 'import-export/import', [ActionController::class, 'importCsv']);
Route::match(['get', 'post'], 'import-export/export', [ActionController::class, 'exportCsv']);

// Settings & Metadata
Route::match(['get', 'post'], 'settings/save', [ActionController::class, 'saveSettings']);
Route::match(['get', 'post'], 'metadata/save', [ActionController::class, 'saveMetadata']);
