<?php

namespace App\Services\Word;

use App\Models\AssistanceCampaign;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editable Word (.docx) version of the list of patients who were not given this aid. */
class AidNonRecipientsWordReport
{
    /**
     * @param  Collection<int, Patient>  $patients  as AidDistributionService::nonRecipientsQuery() returns them
     */
    public static function download(AssistanceCampaign $campaign, Collection $patients, int $distributed): BinaryFileResponse
    {
        $doc = new WordDocument('لیستی ئەوانەی بەشیان نەدرا - '.$campaign->title);
        $doc->letterhead('لیستی ئەو نەخۆشانەی بەشیان نەدرا', $campaign->report_number, subtitle: 'Patients Not Covered by This Aid');

        $doc->infoGrid([
            ['ناوی هاوکاری: ', $campaign->title, true],
            ['سەرچاوە / بەخشەر: ', $campaign->source_funder ?: '—', true],
            ['جۆری هاوکاری: ', $campaign->category?->label() ?? '—', true],
            ['بەرواری گەیشتن بۆ کۆمەڵە: ', $campaign->campaign_date->format('Y-m-d'), false],
            ['بڕی هاتوو: ', (string) $campaign->max_recipients, false],
            ['دابەشکراو: ', (string) $distributed, false],
            ['بەشیان نەدرا: ', (string) $patients->count(), false],
        ]);

        WordDocument::rtl(
            $doc->section,
            'ڕیزبەندی بەپێی پێشینە: سەرەتا ئەوانەی هەرگیز ئەم جۆرە هاوکارییەیان وەرنەگرتووە، پاشان ئەوانەی ماوەیەکی زیاتر بەسەر دوایین وەرگرتنیاندا تێپەڕیوە.',
            ['size' => 8, 'color' => WordDocument::GREY],
        );
        $doc->section->addTextBreak();

        $doc->table([
            ['label' => 'ژمارەی ئەندامێتی', 'width' => 1150, 'ltr' => true],
            ['label' => 'ناوی تەواوی نەخۆش', 'weight' => 2600, 'bold' => true],
            ['label' => 'قەزا', 'weight' => 1300],
            ['label' => 'گەڕەک', 'weight' => 1400],
            ['label' => 'مۆبایل', 'width' => 1250, 'ltr' => true],
            ['label' => 'دوایین وەرگرتنی ئەم جۆرە هاوکارییە', 'width' => 1500, 'ltr' => true],
            ['label' => 'تێبینی', 'width' => 1300],
        ], $patients->map(fn ($p) => [
            $p->membership_number ?: '—',
            $p->full_name,
            $p->district ?: '—',
            $p->neighborhood ?: '—',
            $p->phone ?: '—',
            $p->last_same_category_aid ? Carbon::parse($p->last_same_category_aid)->format('Y-m-d') : 'هەرگیز وەرینەگرتووە',
            '',
        ]), 'هەموو نەخۆشەکان بەشیان وەرگرتووە.');

        $doc->signature();

        return $doc->download('aid-non-recipients-'.$campaign->report_number);
    }
}
