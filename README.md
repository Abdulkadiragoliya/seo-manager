# SEO Manager for Craft CMS 6

All-in-one SEO, high-performance redirect management, 404 monitoring, and JSON-LD structured data toolkit designed natively for Craft CMS 6.

## Features

- **Dashboard**: High-level overview of search health, redirect traffic, and 404 status.
- **SEO Metadata**: Manage meta titles, descriptions, canonical URLs, robots directives, and social share previews.
- **Redirects Engine**: Performant 301, 302, 307, and 308 redirects with exact and regex pattern matching.
- **404 Monitor**: Capture missing URL requests and easily convert 404 errors into 301 redirects.
- **Short Links**: Branded vanity links with real-time hit tracking.
- **SEO Content Analysis**: On-page analysis covering keyword frequency, headings hierarchy, and readability.
- **XML Sitemap**: Automated multi-site sitemap generator with search engine pings.
- **Schema Markup**: Automated JSON-LD structured data generation (Article, Organization, WebSite) and manual JSON-LD overrides.
- **Redirect Chains**: Detect and flatten multi-hop redirect sequences.
- **Redirect Loops**: Automatic detection and prevention of circular redirect loops.
- **Destination Checks**: Live SSRF-protected health checks verifying redirect target responses.
- **Import / Export**: CSV import and export tool with preview validation.
- **Audit History**: Activity tracking for changes across SEO configurations and redirects.
- **Settings**: Centralized control for title formats, default social images, crawler detection, and security rules.

## Requirements

- Craft CMS 6.0.0 or later
- PHP 8.2 or later

## Installation

Install via Composer from your Craft CMS project root:

```bash
composer require abdulkadir/seo-manager
php craft plugin/install seo-manager
```

## Template Usage

Include SEO metadata and structured data in your main Twig layout `<head>`:

```twig
{{ craft.seoManager.render() }}
```

Or using the global helper:

```twig
{{ seoManager.render() }}
```

## License

This software is released under the MIT License.
Developed by Abdulkadir Agoliya.
