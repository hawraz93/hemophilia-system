<?php

namespace App\Services;

use App\Models\AssistanceCampaign;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Editable Word (.docx) version of the aid distribution report.
 *
 * The signature and stamp images are left out on purpose: the file can be
 * edited by anyone, so it only carries an empty space for a hand signature.
 */
class AidCampaignWordReport
{
    private const RED = 'B91C1C';

    private const GREY = '475569';

    /** Usable width of an A4 page between the margins, in twips. */
    private const PAGE_WIDTH = 10550;

    private const INDEX_WIDTH = 450;

    /** Columns whose content must stay on one line keep this width (twips). */
    private const FIXED_WIDTHS = [
        'membership_number' => 1150,
        'phone' => 1250,
        'received_at' => 1150,
        'signature' => 950,
        'patient_code' => 1500,
        'blood_group' => 750,
    ];

    /** Text columns may wrap; they share the remaining width in these proportions. */
    private const TEXT_WEIGHTS = [
        'full_name' => 2450,
        'mother_name' => 2200,
        'district' => 1350,
        'neighborhood' => 1450,
        'address' => 1900,
        'hemophilia_type' => 1400,
    ];

    /** Numbers and dates, written left-to-right. */
    private const LTR_COLUMNS = ['membership_number', 'phone', 'received_at', 'patient_code', 'blood_group'];

    public static function download(AssistanceCampaign $campaign): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'aid');
        IOFactory::createWriter(self::build($campaign), 'Word2007')->save($path);

        return response()
            ->download($path, 'aid-distribution-'.$campaign->report_number.'.docx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])
            ->deleteFileAfterSend();
    }

    private static function build(AssistanceCampaign $campaign): PhpWord
    {
        // Off by default in PHPWord: without it a "&" in a name produces a file Word cannot open
        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord;
        // Tahoma ships with every Windows version and has all the Kurdish letters
        $word->setDefaultFontName('Tahoma');
        $word->setDefaultFontSize(9);
        $word->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0]);
        $word->getSettings()->setThemeFontLang(new Language('en-US', null, 'ar-IQ'));
        $word->getDocInfo()->setTitle('ڕاپۆرتی دابەشکردنی هاوکاری - '.$campaign->title);

        $section = $word->addSection([
            'paperSize' => 'A4',
            'marginTop' => 567,
            'marginBottom' => 567,
            'marginLeft' => 680,
            'marginRight' => 680,
        ]);

        self::letterhead($section, $campaign);
        self::summary($section, $campaign);
        self::recipients($section, $campaign);
        self::notes($section, $campaign);
        self::signature($section);

        $footer = $section->addFooter();
        self::rtl($footer, 'ناونیشان : '.config('org.address'), ['size' => 8, 'color' => self::GREY], Jc::CENTER);
        $phones = $footer->addTextRun(['bidi' => true, 'alignment' => Jc::CENTER]);
        $phones->addText('پەیوەندی : ', ['rtl' => true, 'size' => 8, 'color' => self::GREY]);
        $phones->addText(config('org.phones'), ['size' => 8, 'color' => self::GREY]);

        return $word;
    }

    private static function letterhead(AbstractContainer $section, AssistanceCampaign $campaign): void
    {
        $table = $section->addTable(['bidiVisual' => true, 'layout' => 'fixed']);
        $table->addRow();

        $table->addCell(1300, ['valign' => 'center'])
            ->addImage(public_path(config('org.logo')), ['width' => 56, 'height' => 56]);

        $org = $table->addCell(3700, ['valign' => 'center']);
        self::rtl($org, config('org.name'), ['bold' => true, 'size' => 12, 'color' => self::RED]);
        self::rtl($org, config('org.branch'), ['bold' => true]);

        $title = $table->addCell(3250, ['valign' => 'center']);
        self::rtl($title, 'ڕاپۆرتی دابەشکردنی هاوکاری', ['bold' => true, 'size' => 12, 'color' => self::RED], Jc::CENTER);

        $meta = $table->addCell(2300, ['valign' => 'center']);
        self::labelled($meta, 'ژمارە: ', $campaign->report_number, false);
        self::labelled($meta, 'ڕێکەوت: ', now()->format('Y-m-d'), false);

        $section->addTextBreak();
    }

    private static function summary(AbstractContainer $section, AssistanceCampaign $campaign): void
    {
        $distributed = $campaign->patients->count();

        // label, value, whether the value is right-to-left text
        $items = [
            ['ناوی هاوکاری: ', $campaign->title, true],
            ['سەرچاوە / بەخشەر: ', $campaign->source_funder ?: '—', true],
            ['جۆری هاوکاری: ', $campaign->category?->label() ?? '—', true],
            ['بەرواری گەیشتن بۆ کۆمەڵە: ', $campaign->campaign_date->format('Y-m-d'), false],
            ['بەرواری دەستپێکی دابەشکردن: ', $campaign->distribution_date?->format('Y-m-d') ?? '—', false],
            ['بڕ بۆ هەر کەسێک: ', number_format($campaign->amount_per_patient).' IQD', false],
            ['بڕی هاتوو: ', (string) $campaign->max_recipients, false],
            ['دابەشکراو: ', (string) $distributed, false],
            ['ماوە لە کۆگا: ', (string) max(0, $campaign->max_recipients - $distributed), false],
        ];

        $table = $section->addTable(self::gridStyle());
        foreach (array_chunk($items, 3) as $row) {
            $table->addRow(null, ['cantSplit' => true]);
            foreach ($row as $i => [$label, $value, $isRtl]) {
                self::labelled($table->addCell([3400, 4000, 3150][$i], ['bgColor' => 'F8FAFC']), $label, $value, $isRtl);
            }
        }

        $section->addTextBreak();
    }

    /** Same columns and order as the printed report (chosen by the admin on the print settings page). */
    private static function recipients(AbstractContainer $section, AssistanceCampaign $campaign): void
    {
        $columns = AidPrintColumns::enabled();
        $widths = self::columnWidths($columns);
        $table = $section->addTable(self::gridStyle());

        // Heading row repeats on every page
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        $heading = ['bgColor' => 'F1F5F9', 'valign' => 'center'];
        self::rtl($table->addCell(self::INDEX_WIDTH, $heading), '#', ['bold' => true, 'size' => 8]);
        foreach ($columns as $column) {
            self::rtl($table->addCell($widths[$column], $heading), AidPrintColumns::label($column), ['bold' => true, 'size' => 8]);
        }

        if ($campaign->patients->isEmpty()) {
            $table->addRow();
            self::rtl($table->addCell(self::PAGE_WIDTH, ['gridSpan' => count($columns) + 1]), 'هیچ نەخۆشێک تۆمار نەکراوە.', [], Jc::CENTER);

            return;
        }

        foreach ($campaign->patients as $i => $patient) {
            $table->addRow(360, ['cantSplit' => true]);
            self::ltr($table->addCell(self::INDEX_WIDTH, ['valign' => 'center']), (string) ($i + 1), ['size' => 8]);

            foreach ($columns as $column) {
                $cell = $table->addCell($widths[$column], ['valign' => 'center']);
                $value = AidPrintColumns::value($column, $patient);

                if (in_array($column, self::LTR_COLUMNS, true)) {
                    self::ltr($cell, $value, ['size' => 8]);
                } else {
                    self::rtl($cell, $value, ['size' => 8, 'bold' => $column === 'full_name']);
                }
            }
        }
    }

    /**
     * @param  array<int, string>  $columns
     * @return array<string, int>
     */
    private static function columnWidths(array $columns): array
    {
        $fixed = array_intersect_key(self::FIXED_WIDTHS, array_flip($columns));
        $text = array_diff($columns, array_keys($fixed));

        $weights = [];
        foreach ($text as $column) {
            $weights[$column] = self::TEXT_WEIGHTS[$column] ?? 1400;
        }

        $available = self::PAGE_WIDTH - self::INDEX_WIDTH - array_sum($fixed);
        $total = array_sum($weights);

        return $fixed + array_map(fn ($weight) => intdiv($available * $weight, $total), $weights);
    }

    private static function notes(AbstractContainer $section, AssistanceCampaign $campaign): void
    {
        if (blank($campaign->notes)) {
            return;
        }

        $section->addTextBreak();
        self::rtl($section, 'تێبینی:', ['bold' => true, 'color' => self::RED]);
        foreach (preg_split('/\R/u', $campaign->notes) as $line) {
            self::rtl($section, $line);
        }
    }

    /**
     * Paragraphs rather than a table: Word needs an empty line after a closing table,
     * which can spill over into a blank last page.
     */
    private static function signature(AbstractContainer $section): void
    {
        // In right-to-left paragraphs "left" is the starting (right-hand) side, so this puts the block on the left
        $block = ['bidi' => true, 'alignment' => Jc::CENTER, 'indentation' => ['left' => 5800], 'keepNext' => true];

        for ($i = 0; $i < 5; $i++) {
            $section->addText('', [], $block); // room for the hand signature
        }
        $section->addText(config('org.president_name'), ['rtl' => true, 'bold' => true, 'size' => 10], $block);
        $section->addText(config('org.president_title'), ['rtl' => true, 'size' => 8, 'color' => self::GREY], ['keepNext' => false] + $block);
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

    private static function rtl(AbstractContainer $container, string $text, array $font = [], ?string $alignment = null): void
    {
        $container->addText($text, ['rtl' => true] + $font, array_filter(['bidi' => true, 'alignment' => $alignment]));
    }

    /** Numbers and dates: kept left-to-right so Word does not flip "2026-08-22" around. */
    private static function ltr(AbstractContainer $container, string $text, array $font = []): void
    {
        $container->addText($text, $font, ['bidi' => true]);
    }

    private static function labelled(AbstractContainer $container, string $label, string $value, bool $isRtl): void
    {
        $run = $container->addTextRun(['bidi' => true]);
        $run->addText($label, ['rtl' => true, 'color' => self::GREY]);
        $run->addText($value, ['bold' => true] + ($isRtl ? ['rtl' => true] : []));
    }
}
