<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installation migration for SEO Manager on Craft CMS 6.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. SEO Metadata Table
        if (!Schema::hasTable('seomanager_metadata')) {
            Schema::create('seomanager_metadata', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('elementId')->index();
                $table->unsignedBigInteger('siteId')->index();
                $table->string('title', 255)->nullable();
                $table->text('description')->nullable();
                $table->string('keywords', 255)->nullable();
                $table->text('canonicalUrl')->nullable();
                $table->string('robots', 100)->default('index, follow');
                $table->string('ogTitle', 255)->nullable();
                $table->text('ogDescription')->nullable();
                $table->unsignedBigInteger('ogImageId')->nullable()->index();
                $table->string('ogType', 50)->default('website');
                $table->string('twitterCard', 50)->default('summary_large_image');
                $table->string('twitterTitle', 255)->nullable();
                $table->text('twitterDescription')->nullable();
                $table->unsignedBigInteger('twitterImageId')->nullable()->index();
                $table->text('customMeta')->nullable();
                $table->string('schemaType', 50)->nullable();
                $table->text('customSchema')->nullable();
                $table->boolean('sitemapExclude')->default(false);
                $table->decimal('sitemapPriority', 2, 1)->nullable();
                $table->string('sitemapChangeFreq', 20)->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->nullable();

                $table->unique(['elementId', 'siteId']);
                $table->index(['sitemapExclude', 'siteId']);
            });
        }

        // 2. Redirect Rules Table
        if (!Schema::hasTable('seomanager_redirects')) {
            Schema::create('seomanager_redirects', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('siteId')->nullable()->index();
                $table->string('source', 500);
                $table->string('sourceNormalized', 255)->index();
                $table->text('destination');
                $table->smallInteger('statusCode')->default(301);
                $table->string('matchType', 20)->default('exact'); // 'exact', 'regex'
                $table->string('queryPolicy', 20)->default('preserve'); // 'preserve', 'ignore', 'exact'
                $table->boolean('caseSensitive')->default(false);
                $table->boolean('stripTrailingSlash')->default(true);
                $table->boolean('enabled')->default(true);
                $table->integer('priority')->default(0);
                $table->integer('hitCount')->default(0);
                $table->dateTime('lastHitDate')->nullable();
                $table->string('description', 255)->nullable();
                $table->boolean('isAuto')->default(false);
                $table->unsignedBigInteger('elementId')->nullable()->index();
                $table->unsignedBigInteger('creatorId')->nullable()->index();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->nullable();

                $table->index(['sourceNormalized', 'siteId']);
                $table->index(['matchType', 'enabled', 'priority']);
            });
        }

        // 3. 404 Missing Requests Table
        if (!Schema::hasTable('seomanager_not_found')) {
            Schema::create('seomanager_not_found', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('siteId')->nullable()->index();
                $table->string('path', 500);
                $table->string('pathNormalized', 255)->index();
                $table->integer('hitCount')->default(1);
                $table->dateTime('firstSeen');
                $table->dateTime('lastSeen');
                $table->string('referrer', 500)->nullable();
                $table->string('userAgent', 255)->nullable();
                $table->string('ipAddress', 45)->nullable();
                $table->string('status', 20)->default('unresolved'); // 'unresolved', 'resolved', 'ignored'
                $table->unsignedBigInteger('redirectId')->nullable()->index();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->nullable();

                $table->index(['pathNormalized', 'siteId']);
                $table->index(['status', 'lastSeen']);
            });
        }

        // 4. Short Links Table
        if (!Schema::hasTable('seomanager_short_links')) {
            Schema::create('seomanager_short_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('siteId')->nullable()->index();
                $table->string('slug', 255);
                $table->text('destination');
                $table->smallInteger('statusCode')->default(301);
                $table->boolean('enabled')->default(true);
                $table->integer('hitCount')->default(0);
                $table->dateTime('lastHitDate')->nullable();
                $table->string('description', 255)->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->nullable();

                $table->index(['slug', 'siteId']);
            });
        }

        // 5. Audit Trail Table
        if (!Schema::hasTable('seomanager_audit')) {
            Schema::create('seomanager_audit', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('userId')->nullable()->index();
                $table->string('action', 50);
                $table->string('recordType', 50);
                $table->unsignedBigInteger('recordId')->nullable();
                $table->text('summary');
                $table->text('changes')->nullable();
                $table->string('ipAddress', 45)->nullable();
                $table->dateTime('dateCreated')->index();
                $table->char('uid', 36)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seomanager_audit');
        Schema::dropIfExists('seomanager_short_links');
        Schema::dropIfExists('seomanager_not_found');
        Schema::dropIfExists('seomanager_redirects');
        Schema::dropIfExists('seomanager_metadata');
    }
};
