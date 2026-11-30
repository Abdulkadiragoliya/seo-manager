<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for on-page SEO analysis and content recommendations.
 */
class AnalysisService
{
    /**
     * Analyze a single element's SEO configuration and content.
     *
     * @return array{score: int, checks: list<array{type: string, status: string, message: string, recommendation: string}>, issuesCount: int}
     */
    public function analyzeElement(ElementInterface $element, ?int $siteId = null): array
    {
        $siteId = $siteId ?? ($element->siteId ?: 1);
        $metadata = Plugin::getInstance()->metadata->resolveForElement($element, $siteId);

        $checks = [];

        // 1. Title Length
        $title = trim($metadata['title'] ?? '');
        $rawTitle = trim($metadata['rawTitle'] ?? '');
        $titleLen = mb_strlen($title, 'UTF-8');

        if (empty($title)) {
            $checks[] = [
                'type' => 'title',
                'status' => 'error',
                'message' => 'SEO Title is missing.',
                'recommendation' => 'Provide a concise, descriptive title between 50-60 characters for search engines.',
            ];
        } elseif ($titleLen < 30) {
            $checks[] = [
                'type' => 'title',
                'status' => 'warning',
                'message' => "SEO Title is too short ({$titleLen} characters).",
                'recommendation' => 'Titles under 30 characters often underutilize search real estate. Aim for 50-60 characters.',
            ];
        } elseif ($titleLen > 65) {
            $checks[] = [
                'type' => 'title',
                'status' => 'warning',
                'message' => "SEO Title is too long ({$titleLen} characters).",
                'recommendation' => 'Titles over 60-65 characters may be truncated on Google search engine result pages.',
            ];
        } else {
            $checks[] = [
                'type' => 'title',
                'status' => 'good',
                'message' => "SEO Title length is optimal ({$titleLen} characters).",
                'recommendation' => 'Great job! Your title fits nicely within search engine display limits.',
            ];
        }

        // 2. Meta Description Length
        $desc = trim($metadata['description'] ?? '');
        $descLen = mb_strlen($desc, 'UTF-8');

        if (empty($desc)) {
            $checks[] = [
                'type' => 'description',
                'status' => 'error',
                'message' => 'Meta Description is missing.',
                'recommendation' => 'Add an engaging 120-160 character meta description summarizing the page.',
            ];
        } elseif ($descLen < 70) {
            $checks[] = [
                'type' => 'description',
                'status' => 'warning',
                'message' => "Meta Description is short ({$descLen} characters).",
                'recommendation' => 'Consider expanding your description to 120-160 characters to encourage search clicks.',
            ];
        } elseif ($descLen > 165) {
            $checks[] = [
                'type' => 'description',
                'status' => 'warning',
                'message' => "Meta Description exceeds standard snippet length ({$descLen} characters).",
                'recommendation' => 'Descriptions over 160 characters may be truncated in search snippets.',
            ];
        } else {
            $checks[] = [
                'type' => 'description',
                'status' => 'good',
                'message' => "Meta Description length is optimal ({$descLen} characters).",
                'recommendation' => 'Your meta description length is right in the sweet spot.',
            ];
        }

        // 3. Canonical URL
        $canonical = $metadata['canonicalUrl'] ?? '';
        if (empty($canonical)) {
            $checks[] = [
                'type' => 'canonical',
                'status' => 'warning',
                'message' => 'Canonical URL is not specified.',
                'recommendation' => 'Ensure a canonical URL is set to prevent duplicate content penalties.',
            ];
        } else {
            $checks[] = [
                'type' => 'canonical',
                'status' => 'good',
                'message' => 'Canonical URL is properly configured.',
                'recommendation' => $canonical,
            ];
        }

        // 4. Content Inspection (Images Alt Text & H1 count)
        $htmlContent = $this->extractElementHtml($element);
        if (!empty($htmlContent)) {
            // H1 checks
            preg_match_all('#<h1\b[^>]*>(.*?)</h1>#is', $htmlContent, $h1Matches);
            $h1Count = count($h1Matches[0] ?? []);

            if ($h1Count > 1) {
                $checks[] = [
                    'type' => 'headings',
                    'status' => 'warning',
                    'message' => "Multiple H1 tags detected in content ({$h1Count} found).",
                    'recommendation' => 'Use only a single main H1 heading per page for clean structural hierarchy.',
                ];
            }

            // Image Alt Text checks
            preg_match_all('#<img\b([^>]*)>#is', $htmlContent, $imgMatches);
            $missingAltCount = 0;
            foreach ($imgMatches[1] ?? [] as $imgAttrs) {
                if (!preg_match('#alt=["\']([^"\']+)["\']#i', $imgAttrs)) {
                    $missingAltCount++;
                }
            }

            if ($missingAltCount > 0) {
                $checks[] = [
                    'type' => 'images',
                    'status' => 'warning',
                    'message' => "{$missingAltCount} image(s) missing descriptive alt text.",
                    'recommendation' => 'Always provide descriptive alt attributes for accessibility and image search SEO.',
                ];
            } else if (count($imgMatches[0] ?? []) > 0) {
                $checks[] = [
                    'type' => 'images',
                    'status' => 'good',
                    'message' => 'All images have alt attributes.',
                    'recommendation' => 'Images are accessible and optimized.',
                ];
            }
        }

        // 5. Duplicate Metadata Detection
        if (!empty($rawTitle) && $element->id) {
            $duplicateCount = DB::table('seomanager_metadata')
                ->where('siteId', $siteId)
                ->where('elementId', '!=', $element->id)
                ->where('title', $rawTitle)
                ->count();

            if ($duplicateCount > 0) {
                $checks[] = [
                    'type' => 'duplicates',
                    'status' => 'warning',
                    'message' => "Duplicate SEO Title detected: {$duplicateCount} other element(s) share this title.",
                    'recommendation' => 'Make titles unique across every page to avoid search cannibalization.',
                ];
            }
        }

        // Calculate issues count
        $issuesCount = count(array_filter($checks, fn($c) => $c['status'] !== 'good'));

        return [
            'checks' => $checks,
            'issuesCount' => $issuesCount,
        ];
    }

    /**
     * Scan site entries and return audit summary.
     *
     * @return array<int, array{id: int, title: string, url: string, issuesCount: int, checks: list<array>}>
     */
    public function scanSite(?int $siteId = null, int $limit = 50): array
    {
        $currentSite = Sites::getCurrentSite();
        $siteId = $siteId ?? ($currentSite ? (int)$currentSite->id : 1);

        $entries = Entry::find()
            ->siteId($siteId)
            ->status('live')
            ->limit($limit)
            ->all();

        $results = [];
        foreach ($entries as $entry) {
            $analysis = $this->analyzeElement($entry, $siteId);
            $results[] = [
                'id' => (int)$entry->id,
                'title' => (string)$entry->title,
                'url' => method_exists($entry, 'getUrl') ? (string)$entry->getUrl() : '',
                'issuesCount' => $analysis['issuesCount'],
                'checks' => $analysis['checks'],
            ];
        }

        return $results;
    }

    /**
     * Extract HTML content from element fields.
     */
    protected function extractElementHtml(ElementInterface $element): string
    {
        $html = '';
        foreach (['bodyContent', 'body', 'text', 'content', 'description'] as $field) {
            try {
                if (isset($element->$field) && is_string($element->$field)) {
                    $html .= ' ' . $element->$field;
                }
            } catch (Throwable) {
                // ignore
            }
        }
        return $html;
    }
}
