<?php

namespace App\Services\Word;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Word (.docx) version of a report page table: the same headings and rows as its Excel export,
 * under the letterhead. Landscape once there are too many columns for a portrait page.
 */
class TableWordReport
{
    private const PORTRAIT_MAX_COLUMNS = 6;

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $ltrHeaders  headings of columns holding numbers, codes or dates
     */
    public static function download(string $title, string $filename, array $headers, array $rows, array $ltrHeaders = []): BinaryFileResponse
    {
        $doc = new WordDocument($title, landscape: count($headers) > self::PORTRAIT_MAX_COLUMNS);
        $doc->letterhead($title);

        $columns = array_map(fn ($header) => [
            'label' => $header,
            'ltr' => in_array($header, $ltrHeaders, true),
        ], $headers);

        $doc->table($columns, $rows, 'هیچ تۆمارێک نییە.');

        $doc->section->addTextBreak();
        WordDocument::rtl($doc->section, 'کۆی گشتی: '.count($rows), ['bold' => true]);

        return $doc->download($filename.'-'.now()->format('Y-m-d'));
    }
}
