<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\Plugin;
use DateTime;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Service to handle streaming CSV export and batch CSV import of redirect rules.
 */
class ImportExportService
{
    /**
     * Stream all redirect rules as CSV file download.
     */
    public function streamExport(?int $siteId = null): StreamedResponse
    {
        $filename = 'seo-redirects-' . (new DateTime())->format('Y-m-d-His') . '.csv';

        return new StreamedResponse(function () use ($siteId) {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // Headers
            fputcsv($handle, [
                'source',
                'destination',
                'statusCode',
                'matchType',
                'queryPolicy',
                'caseSensitive',
                'stripTrailingSlash',
                'enabled',
                'priority',
                'description',
            ]);

            $criteria = [];
            if ($siteId !== null) {
                $criteria['siteId'] = $siteId;
            }

            $offset = 0;
            $batchSize = 200;

            while (true) {
                $redirects = Plugin::getInstance()->redirects->getRedirects($criteria, $batchSize, $offset);
                if (empty($redirects)) {
                    break;
                }

                foreach ($redirects as $r) {
                    fputcsv($handle, [
                        $r->source,
                        $r->destination,
                        $r->statusCode,
                        $r->matchType,
                        $r->queryPolicy,
                        $r->caseSensitive ? '1' : '0',
                        $r->stripTrailingSlash ? '1' : '0',
                        $r->enabled ? '1' : '0',
                        $r->priority,
                        $r->description ?? '',
                    ]);
                }

                $offset += $batchSize;
                flush();
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * Parse and preview CSV content before executing import.
     *
     * @return array{rows: list<array>, total: int, validCount: int, errorCount: int}
     */
    public function previewCsv(string $filePath): array
    {
        if (!file_exists($filePath)) {
            return ['rows' => [], 'total' => 0, 'validCount' => 0, 'errorCount' => 0];
        }

        $handle = @fopen($filePath, 'r');
        if ($handle === false) {
            return ['rows' => [], 'total' => 0, 'validCount' => 0, 'errorCount' => 0];
        }

        $header = fgetcsv($handle, null, ',', '"', '');
        if (!$header) {
            fclose($handle);
            return ['rows' => [], 'total' => 0, 'validCount' => 0, 'errorCount' => 0];
        }

        $headerMap = array_flip(array_map('strtolower', array_map('trim', $header)));

        $rows = [];
        $validCount = 0;
        $errorCount = 0;
        $rowNum = 1;

        while (($data = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rowNum++;
            $source = isset($headerMap['source']) ? ($data[$headerMap['source']] ?? '') : ($data[0] ?? '');
            $destination = isset($headerMap['destination']) ? ($data[$headerMap['destination']] ?? '') : ($data[1] ?? '');
            $statusCode = isset($headerMap['statuscode']) ? (int)($data[$headerMap['statuscode']] ?? 301) : 301;

            $errors = [];
            if (empty(trim($source))) {
                $errors[] = 'Source is required';
            }
            if (empty(trim($destination))) {
                $errors[] = 'Destination is required';
            }
            if (!in_array($statusCode, [301, 302, 307, 308], true)) {
                $statusCode = 301;
            }

            $isValid = empty($errors);
            if ($isValid) {
                $validCount++;
            } else {
                $errorCount++;
            }

            $rows[] = [
                'rowNum' => $rowNum,
                'source' => trim($source),
                'destination' => trim($destination),
                'statusCode' => $statusCode,
                'valid' => $isValid,
                'errors' => $errors,
            ];

            if (count($rows) >= 500) {
                break; // limit preview
            }
        }

        fclose($handle);

        return [
            'rows' => $rows,
            'total' => count($rows),
            'validCount' => $validCount,
            'errorCount' => $errorCount,
        ];
    }

    /**
     * Execute CSV import.
     *
     * @return array{imported: int, skipped: int, errors: int}
     */
    public function importCsv(string $filePath, string $strategy = 'skip', ?int $siteId = null): array
    {
        if (!file_exists($filePath)) {
            return ['imported' => 0, 'skipped' => 0, 'errors' => 1];
        }

        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return ['imported' => 0, 'skipped' => 0, 'errors' => 1];
        }

        $header = fgetcsv($handle, null, ',', '"', '');
        if (!$header) {
            fclose($handle);
            return ['imported' => 0, 'skipped' => 0, 'errors' => 1];
        }

        $headerMap = array_flip(array_map('strtolower', array_map('trim', $header)));

        $imported = 0;
        $skipped = 0;
        $errors = 0;

        while (($data = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $source = trim(isset($headerMap['source']) ? ($data[$headerMap['source']] ?? '') : ($data[0] ?? ''));
            $destination = trim(isset($headerMap['destination']) ? ($data[$headerMap['destination']] ?? '') : ($data[1] ?? ''));

            if (empty($source) || empty($destination)) {
                $errors++;
                continue;
            }

            $statusCode = isset($headerMap['statuscode']) ? (int)($data[$headerMap['statuscode']] ?? 301) : 301;
            $matchType = isset($headerMap['matchtype']) ? trim($data[$headerMap['matchtype']]) : 'exact';
            $queryPolicy = isset($headerMap['querypolicy']) ? trim($data[$headerMap['querypolicy']]) : 'preserve';
            $caseSensitive = isset($headerMap['casesensitive']) ? (bool)$data[$headerMap['casesensitive']] : false;
            $stripTrailing = isset($headerMap['striptrailingslash']) ? (bool)$data[$headerMap['striptrailingslash']] : true;
            $enabled = isset($headerMap['enabled']) ? (bool)$data[$headerMap['enabled']] : true;
            $priority = isset($headerMap['priority']) ? (int)$data[$headerMap['priority']] : 0;
            $description = isset($headerMap['description']) ? trim($data[$headerMap['description']]) : 'Imported via CSV';

            // Loop check
            if ($matchType === 'exact' && Plugin::getInstance()->loops->wouldCreateLoop($source, $destination, $siteId)) {
                $errors++;
                continue;
            }

            $redirect = new Redirect();
            $redirect->siteId = $siteId;
            $redirect->source = $source;
            $redirect->destination = $destination;
            $redirect->statusCode = in_array($statusCode, [301, 302, 307, 308], true) ? $statusCode : 301;
            $redirect->matchType = in_array($matchType, ['exact', 'regex'], true) ? $matchType : 'exact';
            $redirect->queryPolicy = in_array($queryPolicy, ['preserve', 'ignore', 'exact'], true) ? $queryPolicy : 'preserve';
            $redirect->caseSensitive = $caseSensitive;
            $redirect->stripTrailingSlash = $stripTrailing;
            $redirect->enabled = $enabled;
            $redirect->priority = $priority;
            $redirect->description = $description;

            if (Plugin::getInstance()->redirects->saveRedirect($redirect)) {
                $imported++;
            } else {
                $errors++;
            }
        }

        fclose($handle);

        Plugin::getInstance()->audit->log('import', 'redirect', null, "CSV Import completed: {$imported} imported, {$errors} errors");

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }
}
