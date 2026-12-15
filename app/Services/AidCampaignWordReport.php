<?php

namespace App\Services;

use App\Models\AssistanceCampaign;
use Carbon\Carbon;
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

    /** Column headings and widths in twips; together they fill an A4 page between its margins. */
    private const COLUMNS = [
        '#' => 450,
        'ژمارەی ئەندامێتی' => 1100,
        'ناوی تەواوی نەخۆش' => 2450,
        'قەزا' => 1350,
        'گەڕەک' => 1450,
        'جۆری نەخۆشی / گروپی خوێن' => 1650,
        'بەرواری وەرگرتن' => 1150,
        'واژۆی وەرگر' => 950,
    ];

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

    private static function recipients(AbstractContainer $section, AssistanceCampaign $campaign): void
    {
        $widths = array_values(self::COLUMNS);
        $table = $section->addTable(self::gridStyle());

        // Heading row repeats on every page
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach (self::COLUMNS as $heading => $width) {
            self::rtl($table->addCell($width, ['bgColor' => 'F1F5F9', 'valign' => 'center']), $heading, ['bold' => true]);
        }

        if ($campaign->patients->isEmpty()) {
            $table->addRow();
            self::rtl($table->addCell(array_sum($widths), ['gridSpan' => count($widths)]), 'هیچ نەخۆشێک تۆمار نەکراوە.', [], Jc::CENTER);

            return;
        }

        foreach ($campaign->patients as $i => $patient) {
            $table->addRow(420, ['cantSplit' => true]);
            $cells = array_map(fn ($width) => $table->addCell($width, ['valign' => 'center']), $widths);

            self::ltr($cells[0], (string) ($i + 1));
            self::ltr($cells[1], $patient->membership_number ?: '—');
            self::rtl($cells[2], $patient->full_name, ['bold' => true]);
            self::rtl($cells[3], $patient->district ?: '—');
            self::rtl($cells[4], $patient->neighborhood ?: '—');

            $type = $cells[5]->addTextRun(['bidi' => true]);
            $type->addText(($patient->hemophilia_type?->label() ?? '—').' / ', ['rtl' => true]);
            $type->addText($patient->blood_group?->value ?? '—');

            self::ltr($cells[6], $patient->pivot->received_at ? Carbon::parse($patient->pivot->received_at)->format('Y-m-d') : '—');
            self::rtl($cells[7], '');
        }
    }

    private static function signature(AbstractContainer $section): void
    {
        $section->addTextBreak(2);

        // Second cell of a right-to-left table, so the block sits on the left like the printed report
        $table = $section->addTable(['bidiVisual' => true, 'layout' => 'fixed']);
        $table->addRow(1500, ['cantSplit' => true]);
        $table->addCell(5800);
        $cell = $table->addCell(4750, ['valign' => 'bottom']);
        self::rtl($cell, config('org.president_name'), ['bold' => true, 'size' => 10], Jc::CENTER);
        self::rtl($cell, config('org.president_title'), ['size' => 8, 'color' => self::GREY], Jc::CENTER);
    }

    private static function gridStyle(): array
    {
        return [
            'bidiVisual' => true,
            'layout' => 'fixed',
            'borderSize' => 4,
            'borderColor' => 'CBD5E1',
            'cellMarginTop' => 50,
            'cellMarginBottom' => 50,
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
        ];
    }

    private static function rtl(AbstractContainer $container, string $text, array $font = [], ?string $alignment = null): void
    {
        $container->addText($text, ['rtl' => true] + $font, array_filter(['bidi' => true, 'alignment' => $alignment]));
    }

    /** Numbers and dates: kept left-to-right so Word does not flip "2026-08-22" around. */
    private static function ltr(AbstractContainer $container, string $text): void
    {
        $container->addText($text, [], ['bidi' => true]);
    }

    private static function labelled(AbstractContainer $container, string $label, string $value, bool $isRtl): void
    {
        $run = $container->addTextRun(['bidi' => true]);
        $run->addText($label, ['rtl' => true, 'color' => self::GREY]);
        $run->addText($value, ['bold' => true] + ($isRtl ? ['rtl' => true] : []));
    }
}
