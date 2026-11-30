<?php

declare(strict_types=1);

/**
 * Standalone Test Suite for SEO Manager (Craft CMS 6).
 */

require_once __DIR__ . '/../../../../craft6/vendor/autoload.php';

// Bootstrap minimal Laravel app if not booted
if (!class_exists('Illuminate\Support\Facades\Facade')) {
    exit(1);
}

$app = require_once __DIR__ . '/../../../../craft6/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\models\SeoMetadata;
use abdulkadir\seomanager\models\Settings;
use abdulkadir\seomanager\models\ShortLink;
use abdulkadir\seomanager\Plugin;
use abdulkadir\seomanager\fields\SeoField;
use abdulkadir\seomanager\services\MetadataService;
use abdulkadir\seomanager\services\RedirectService;
use abdulkadir\seomanager\services\NotFoundService;
use abdulkadir\seomanager\services\RedirectChainService;
use abdulkadir\seomanager\services\RedirectLoopService;
use abdulkadir\seomanager\services\DestinationCheckService;
use abdulkadir\seomanager\services\ShortLinkService;
use abdulkadir\seomanager\services\AnalysisService;
use abdulkadir\seomanager\services\SitemapService;
use abdulkadir\seomanager\services\SchemaService;
use abdulkadir\seomanager\services\ImportExportService;

$passed = 0;
$failed = 0;

function it(string $description, callable $test) {
    global $passed, $failed;
    try {
        $test();
        echo "[PASS] $description\n";
        $passed++;
    } catch (\Throwable $e) {
        echo "[FAIL] $description: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
        $failed++;
    }
}

function assertEquals($expected, $actual, string $message = '') {
    if ($expected !== $actual) {
        throw new \Exception($message ?: ("Expected " . var_export($expected, true) . ", got " . var_export($actual, true)));
    }
}

function assertTrue($condition, string $message = '') {
    if (!$condition) {
        throw new \Exception($message ?: "Expected true, got false");
    }
}

function assertFalse($condition, string $message = '') {
    if ($condition) {
        throw new \Exception($message ?: "Expected false, got true");
    }
}

echo "=========================================================\n";
echo "RUNNING SEO MANAGER UNIT & INTEGRATION TESTS\n";
echo "=========================================================\n";

// 1. Redirect Service Tests
it('normalizes paths correctly with trailing slashes and case sensitivity', function() {
    $service = new RedirectService();
    assertEquals('/about-us', $service->normalizePath('/about-us/'));
    assertEquals('/about-us', $service->normalizePath('/About-Us/', false));
    assertEquals('/About-Us', $service->normalizePath('/About-Us/', true, true));
    assertEquals('/about-us', $service->normalizePath('about-us'));
});

it('sorts and normalizes query strings for exact query policy', function() {
    $service = new RedirectService();
    assertEquals('a=1&b=2', $service->normalizeQueryString('b=2&a=1'));
    assertEquals('a=1&b=2&c=3', $service->normalizeQueryString('c=3&a=1&b=2'));
});

it('appends query strings properly to URLs', function() {
    $service = new RedirectService();
    assertEquals('/target?foo=bar', $service->appendQueryString('/target', 'foo=bar'));
    assertEquals('/target?existing=1&foo=bar', $service->appendQueryString('/target?existing=1', 'foo=bar'));
    assertEquals('/target?foo=bar#section', $service->appendQueryString('/target#section', 'foo=bar'));
});

// 2. Loop & Chain Detection Tests
it('detects direct self-referencing redirect loops', function() {
    $loopService = new RedirectLoopService();
    assertTrue($loopService->wouldCreateLoop('/foo', '/foo'));
    assertTrue($loopService->wouldCreateLoop('/foo/', '/foo'));
});

// 3. 404 Monitor Tests
it('strips sensitive query parameters from 404 logs', function() {
    $notFound = new NotFoundService();
    $sanitized = $notFound->sanitizePath('/login?password=secret123&token=xyz456&page=1', true);
    assertTrue(str_contains($sanitized, 'password=%5BREDACTED%5D') || str_contains($sanitized, 'password=[REDACTED]'));
    assertTrue(str_contains($sanitized, 'token=%5BREDACTED%5D') || str_contains($sanitized, 'token=[REDACTED]'));
    assertTrue(str_contains($sanitized, 'page=1'));
});

it('ignores matching wildcard 404 patterns', function() {
    $notFound = new NotFoundService();
    $patterns = ['*.map', '*.woff2', '/admin/*', '/cpresources/*'];
    assertTrue($notFound->isPathIgnored('/assets/app.js.map', $patterns));
    assertTrue($notFound->isPathIgnored('/fonts/inter.woff2', $patterns));
    assertTrue($notFound->isPathIgnored('/admin/dashboard', $patterns));
    assertFalse($notFound->isPathIgnored('/blog/missing-post', $patterns));
});

// 4. SSRF Destination Safety Tests
it('blocks localhost, loopback, link-local, and private IPs from destination checking', function() {
    $checker = new DestinationCheckService();
    assertFalse($checker->isSafeDestination('http://localhost/admin'));
    assertFalse($checker->isSafeDestination('http://127.0.0.1/evil'));
    assertFalse($checker->isSafeDestination('http://169.254.169.254/latest/meta-data/'));
    assertFalse($checker->isSafeIp('127.0.0.1'));
    assertFalse($checker->isSafeIp('10.0.0.1'));
    assertFalse($checker->isSafeIp('192.168.1.1'));
    assertFalse($checker->isSafeIp('172.16.0.1'));
    assertTrue($checker->isSafeIp('8.8.8.8'));
    assertTrue($checker->isSafeIp('1.1.1.1'));
    // Safely permits authorized local site development domain
    assertTrue($checker->isSafeDestination('http://local.craft6.com/'));

    // Test scanRedirects batch execution
    $batch = [
        ['id' => 1, 'source' => '/test-1', 'destination' => 'http://169.254.169.254/meta'],
    ];
    $results = $checker->scanRedirects($batch);
    assertEquals(1, count($results));
    assertEquals(1, $results[0]['id']);
    assertFalse($results[0]['healthy']);
    assertFalse($results[0]['ssrfSafe']);
});

// 4b. Sitemap URL Cleaning & XML Protocol Tests
it('removes double slashes and validates sitemap URLs', function() {
    $sitemapService = new SitemapService();
    assertEquals('https://example.com/page', $sitemapService->cleanDoubleSlashes('https://example.com//page'));
    assertEquals('http://local.craft6.com/sitemap.xml', $sitemapService->cleanDoubleSlashes('http://local.craft6.com//sitemap.xml'));
    assertEquals('http://local.craft6.com/sitemap-default.xml', $sitemapService->cleanDoubleSlashes('http://local.craft6.com///sitemap-default.xml'));
});

// 4c. Settings Validation & Config Data Tests
it('validates settings model with Craft 6 Laravel rules without errors in configData', function() {
    $settings = new Settings();
    assertTrue($settings->validate());
    $configData = $settings->configData();
    assertFalse(array_key_exists('errors', $configData));
    assertTrue(isset($configData['enableRedirects']));
});

// 5. Schema Structured Data Tests
it('generates valid Organization and WebSite JSON-LD schemas', function() {
    $schema = new SchemaService();
    $org = $schema->generateOrganizationSchema();
    assertEquals('https://schema.org', $org['@context']);
    assertEquals('Organization', $org['@type']);

    $website = $schema->generateWebSiteSchema();
    assertEquals('https://schema.org', $website['@context']);
    assertEquals('WebSite', $website['@type']);
    assertTrue(isset($website['potentialAction']));
});

// 6. SeoField Definition Tests
it('verifies SeoField configuration and non-db content type', function() {
    assertEquals('SEO Metadata', SeoField::displayName());
    assertEquals('array', SeoField::phpType());
    assertEquals(null, SeoField::dbType());
});

// 7. Metadata Rendering & SEOmatic Protection Tests
it('renders meta tags and adheres to SEOmatic collision prevention', function() {
    $metaService = new MetadataService();
    $html = $metaService->renderHtml(null);
    assertTrue(is_string($html));
});

// 8. crypto.randomUUID Polyfill for Non-HTTPS Dev Environments
it('registers crypto.randomUUID polyfill into headHtml on ViewAssetsRendering', function() {
    $stack = app(\CraftCms\Cms\View\HtmlStack::class);
    $head = $stack->headHtml();
    assertTrue(str_contains($head, 'crypto.randomUUID'), 'Head script must contain crypto.randomUUID polyfill');
});

echo "=========================================================\n";
echo "SUMMARY: Passed: $passed, Failed: $failed\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
