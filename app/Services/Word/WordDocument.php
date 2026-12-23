<?php

namespace App\Services\Word;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Shared layout for the editable Word (.docx) versions of the printed reports and letters:
 * letterhead, addressee, tables, signature space and the address footer.
 *
 * The signature and stamp images are never added: the file can be edited by anyone,
 * so it only carries an empty space for a hand signature.
 */
class WordDocument
{
    public const RED = 'B91C1C';

    public const GREY = '475569';

    private const MARGIN_SIDE = 680;

    /** Width of the "#" column in tables, in twips. */
    private const INDEX_WIDTH = 450;

    public readonly PhpWord $word;

    public readonly Section $section;

    /** Usable width between the side margins, in twips. */
    public readonly int $width;

    public function __construct(string $title, bool $landscape = false)
    {
        // Off by default in PHPWord: without it a "&" in a name produces a file Word cannot open
        Settings::setOutputEscapingEnabled(true);

        $this->word = new PhpWord;
        // Tahoma ships with every Windows version and has all the Kurdish letters
        $this->word->setDefaultFontName('Tahoma');
        $this->word->setDefaultFontSize(9);
        $this->word->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0]);
        $this->word->getSettings()->setThemeFontLang(new Language('en-US', null, 'ar-IQ'));
        $this->word->getDocInfo()->setTitle($title);

        // A4 in whole twips: PHPWord's own "A4" comes out with decimals, which Word's format does not allow.
        // The size must come before orientation, which swaps the sides.
        $this->section = $this->word->addSection([
            'pageSizeW' => 11906,
            'pageSizeH' => 16838,
            'orientation' => $landscape ? 'landscape' : 'portrait',
            'marginTop' => 567,
            'marginBottom' => 567,
            'marginLeft' => self::MARGIN_SIDE,
            'marginRight' => self::MARGIN_SIDE,
        ]);
        $this->width = (int) $this->section->getStyle()->getPageSizeW() - 2 * self::MARGIN_SIDE;

        $this->footer();
    }

    public function download(string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'word');
        IOFactory::createWriter($this->word, 'Word2007')->save($path);

        // Keep the name ASCII so every browser saves it as is
        $filename = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $filename), '-').'.docx';

        return response()
            ->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])
            ->deleteFileAfterSend();
    }

    /** Logo and organisation name, an optional report title, and the reference number and date. */
    public function letterhead(?string $title = null, ?string $number = null, ?string $date = null, ?string $subtitle = null): void
    {
        $logoWidth = 1300;
        $metaWidth = 2300;
        $titleWidth = $title ? intdiv($this->width - $logoWidth - $metaWidth, 2) : 0;
        $orgWidth = $this->width - $logoWidth - $metaWidth - $titleWidth;

        $table = $this->section->addTable(['bidiVisual' => true, 'layout' => 'fixed']);
        $table->addRow();

        $table->addCell($logoWidth, ['valign' => 'center'])
            ->addImage(public_path(config('org.logo')), ['width' => 56, 'height' => 56]);

        $org = $table->addCell($orgWidth, ['valign' => 'center']);
        self::rtl($org, config('org.name'), ['bold' => true, 'size' => 12, 'color' => self::RED]);
        self::rtl($org, config('org.branch'), ['bold' => true]);
        self::ltr($org, config('org.name_en'), ['size' => 7, 'color' => self::GREY]);

        if ($title) {
            $cell = $table->addCell($titleWidth, ['valign' => 'center']);
            self::rtl($cell, $title, ['bold' => true, 'size' => 12, 'color' => self::RED], Jc::CENTER);
            if ($subtitle) {
                $cell->addText($subtitle, ['size' => 8, 'color' => self::GREY], ['alignment' => Jc::CENTER]);
            }
        }

        $meta = $table->addCell($metaWidth, ['valign' => 'center']);
        if ($number) {
            self::labelled($meta, 'ژمارە: ', $number, false);
        }
        self::labelled($meta, 'ڕێکەوت: ', $date ?? now()->format('Y-m-d'), false);

        $this->section->addTextBreak();
    }

    /** Recipient and subject of a letter, each on its own line. */
    public function addressee(string $to, string $subject): void
    {
        foreach (['بۆ بەڕێز : ' => $to, 'بابەت : ' => $subject] as $label => $value) {
            $run = $this->section->addTextRun(['bidi' => true, 'spaceAfter' => 80]);
            $run->addText($label, ['rtl' => true, 'bold' => true, 'size' => 11, 'color' => self::RED]);
            $run->addText($value, ['rtl' => true, 'bold' => true, 'size' => 11]);
        }

        $this->section->addTextBreak();
    }

    /** Body of a letter: one paragraph per line, justified like the printed letter. */
    public function letterText(string $text): void
    {
        foreach (preg_split('/\R/u', $text) as $line) {
            $this->section->addText($line, ['rtl' => true, 'size' => 11], [
                'bidi' => true,
                'alignment' => Jc::BOTH,
                'lineHeight' => 1.5,
                'spaceAfter' => 60,
            ]);
        }
    }

    public function heading(string $text): void
    {
        $this->section->addText($text, ['rtl' => true, 'bold' => true, 'size' => 10, 'color' => self::RED], [
            'bidi' => true,
            'spaceBefore' => 160,
            'spaceAfter' => 80,
            'keepNext' => true,
        ]);
    }

    /**
     * Label and value boxes, several to a row.
     *
     * @param  array<int, array{0: string, 1: string, 2: bool}>  $items  label, value, whether the value is right-to-left text
     */
    public function infoGrid(array $items, int $perRow = 3): void
    {
        $cellWidth = intdiv($this->width, $perRow);
        $table = $this->section->addTable(self::gridStyle());

        foreach (array_chunk($items, $perRow) as $row) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($row as [$label, $value, $isRtl]) {
                self::labelled($table->addCell($cellWidth, ['bgColor' => 'F8FAFC']), $label, $value, $isRtl);
            }
        }

        $this->section->addTextBreak();
    }

    /**
     * A table whose heading row repeats on every page.
     *
     * Each column is ['label' => string] plus, optionally:
     *   'width'  => twips, for content that must stay on one line,
     *   'weight' => share of the remaining width for text that may wrap (default 1000),
     *   'ltr'    => true for numbers, codes and dates, so Word does not flip "2026-08-22",
     *   'bold'   => true.
     *
     * @param  array<int, array<string, mixed>>  $columns
     * @param  iterable<int, array<int, string>>  $rows  cell values in column order
     */
    public function table(array $columns, iterable $rows, string $emptyText, bool $numbered = true, int $fontSize = 8): void
    {
        $widths = $this->columnWidths($columns, $numbered);
        $table = $this->section->addTable(self::gridStyle());

        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        $heading = ['bgColor' => 'F1F5F9', 'valign' => 'center'];
        if ($numbered) {
            self::rtl($table->addCell(self::INDEX_WIDTH, $heading), '#', ['bold' => true, 'size' => $fontSize]);
        }
        foreach ($columns as $i => $column) {
            self::rtl($table->addCell($widths[$i], $heading), $column['label'], ['bold' => true, 'size' => $fontSize]);
        }

        $count = 0;
        foreach ($rows as $row) {
            $count++;
            $table->addRow(360, ['cantSplit' => true]);
            if ($numbered) {
                self::ltr($table->addCell(self::INDEX_WIDTH, ['valign' => 'center']), (string) $count, ['size' => $fontSize]);
            }

            foreach ($columns as $i => $column) {
                $cell = $table->addCell($widths[$i], ['valign' => 'center']);
                $font = ['size' => $fontSize, 'bold' => $column['bold'] ?? false];
                $value = (string) ($row[$i] ?? '');

                // A left-to-right column can still hold a Kurdish word, like "never received"
                if (($column['ltr'] ?? false) && ! preg_match('/\p{Arabic}/u', $value)) {
                    self::ltr($cell, $value, $font);
                } else {
                    self::rtl($cell, $value, $font);
                }
            }
        }

        if ($count === 0) {
            $table->addRow();
            $span = count($columns) + ($numbered ? 1 : 0);
            self::rtl($table->addCell($this->width, ['gridSpan' => $span]), $emptyText, ['color' => self::GREY], Jc::CENTER);
        }
    }

    /** Free text under a red label, one paragraph per line. */
    public function notes(string $label, ?string $text): void
    {
        if (blank($text)) {
            return;
        }

        $this->section->addTextBreak();
        self::rtl($this->section, $label, ['bold' => true, 'color' => self::RED]);
        foreach (preg_split('/\R/u', $text) as $line) {
            self::rtl($this->section, $line);
        }
    }

    /**
     * President's name and title with empty lines above for a hand signature.
     * Paragraphs rather than a table: Word needs an empty line after a closing table,
     * which can spill over into a blank last page.
     */
    public function signature(): void
    {
        // In right-to-left paragraphs "left" is the starting (right-hand) side, so this puts the block on the left
        $block = ['bidi' => true, 'alignment' => Jc::CENTER, 'indentation' => ['left' => $this->width - 4750], 'keepNext' => true];

        for ($i = 0; $i < 5; $i++) {
            $this->section->addText('', [], $block); // room for the hand signature
        }
        $this->section->addText(config('org.president_name'), ['rtl' => true, 'bold' => true, 'size' => 10], $block);
        $this->section->addText(config('org.president_title'), ['rtl' => true, 'size' => 8, 'color' => self::GREY], ['keepNext' => false] + $block);
    }

    public static function rtl(AbstractContainer $container, string $text, array $font = [], ?string $alignment = null): void
    {
        $container->addText($text, ['rtl' => true] + $font, array_filter(['bidi' => true, 'alignment' => $alignment]));
    }

    /** Numbers and dates: kept left-to-right so Word does not flip "2026-08-22" around. */
    public static function ltr(AbstractContainer $container, string $text, array $font = []): void
    {
        $container->addText($text, $font, ['bidi' => true]);
    }

    public static function labelled(AbstractContainer $container, string $label, string $value, bool $isRtl): void
    {
        $run = $container->addTextRun(['bidi' => true]);
        $run->addText($label, ['rtl' => true, 'color' => self::GREY]);
        $run->addText($value, ['bold' => true] + ($isRtl ? ['rtl' => true] : []));
    }

    private function footer(): void
    {
        $footer = $this->section->addFooter();
        self::rtl($footer, 'ناونیشان : '.config('org.address'), ['size' => 8, 'color' => self::GREY], Jc::CENTER);
        $phones = $footer->addTextRun(['bidi' => true, 'alignment' => Jc::CENTER]);
        $phones->addText('پەیوەندی : ', ['rtl' => true, 'size' => 8, 'color' => self::GREY]);
        $phones->addText(config('org.phones'), ['size' => 8, 'color' => self::GREY]);
    }

    /**
     * Fixed columns keep their width; the others share what is left by weight.
     *
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<int, int>
     */
    private function columnWidths(array $columns, bool $numbered): array
    {
        $available = $this->width - ($numbered ? self::INDEX_WIDTH : 0);
        $fixed = array_filter(array_map(fn ($column) => $column['width'] ?? null, $columns));
        $weights = array_map(fn ($column) => $column['weight'] ?? 1000, array_diff_key($columns, $fixed));

        $remaining = $available - array_sum($fixed);
        $total = max(1, array_sum($weights));

        $widths = $fixed + array_map(fn ($weight) => intdiv($remaining * $weight, $total), $weights);
        ksort($widths);

        return $widths;
    }

    private static function gridStyle(): array
    {
        return [
            'bidiVisual' => true,
            'layout' => 'fixed',
            'borderSize' => 4,
            'borderColor' => 'CBD5E1',
            'cellMarginTop' => 30,
            'cellMarginBottom' => 30,
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
        ];
    }
}
