<?php

namespace App\Services\Word;

use App\Models\AssistanceCampaign;
use App\Services\AidPrintColumns;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editable Word (.docx) version of the aid distribution report. */
class AidCampaignWordReport
{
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
        $doc = new WordDocument('ڕاپۆرتی دابەشکردنی هاوکاری - '.$campaign->title);
        $doc->letterhead('ڕاپۆرتی دابەشکردنی هاوکاری', $campaign->report_number);

        $distributed = $campaign->patients->count();
        $doc->infoGrid([
            ['ناوی هاوکاری: ', $campaign->title, true],
            ['سەرچاوە / بەخشەر: ', $campaign->source_funder ?: '—', true],
            ['جۆری هاوکاری: ', $campaign->category?->label() ?? '—', true],
            ['بەرواری گەیشتن بۆ کۆمەڵە: ', $campaign->campaign_date->format('Y-m-d'), false],
            ['بەرواری دەستپێکی دابەشکردن: ', $campaign->distribution_date?->format('Y-m-d') ?? '—', false],
            ['بڕ بۆ هەر کەسێک: ', number_format($campaign->amount_per_patient).' IQD', false],
            ['بڕی هاتوو: ', (string) $campaign->max_recipients, false],
            ['دابەشکراو: ', (string) $distributed, false],
            ['ماوە لە کۆگا: ', (string) max(0, $campaign->max_recipients - $distributed), false],
        ]);

        // Same columns and order as the printed report (chosen by the admin on the print settings page)
        $keys = AidPrintColumns::enabled();
        $columns = array_map(fn ($key) => [
            'label' => AidPrintColumns::label($key),
            'width' => self::FIXED_WIDTHS[$key] ?? null,
            'weight' => self::TEXT_WEIGHTS[$key] ?? 1400,
            'ltr' => in_array($key, self::LTR_COLUMNS, true),
            'bold' => $key === 'full_name',
        ], $keys);
        $rows = $campaign->patients->map(fn ($patient) => array_map(fn ($key) => AidPrintColumns::value($key, $patient), $keys));

        $doc->table($columns, $rows, 'هیچ نەخۆشێک تۆمار نەکراوە.');
        $doc->notes('تێبینی:', $campaign->notes);
        $doc->signature();

        return $doc->download('aid-distribution-'.$campaign->report_number);
    }
}
