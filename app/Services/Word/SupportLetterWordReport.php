<?php

namespace App\Services\Word;

use App\Models\Patient;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editable Word (.docx) version of the support letter for a patient. */
class SupportLetterWordReport
{
    /**
     * Recipient, subject and reference number typed in the support letter form, with the
     * defaults the printed letter uses; shared by the print and Word routes.
     *
     * @return array{recipient: string, subject: string, ref_no: string}
     */
    public static function fields(Patient $patient, Request $request): array
    {
        return [
            'recipient' => (string) $request->query('recipient', 'لایەنی پەیوەندیدار'),
            'subject' => (string) $request->query('subject', 'نوسراوی پشتگیری'),
            'ref_no' => (string) $request->query('ref_no', 'SUP-'.date('Y').'-'.str_pad($patient->id, 4, '0', STR_PAD_LEFT)),
        ];
    }

    public static function download(Patient $patient, string $recipient, string $subject, string $refNo): BinaryFileResponse
    {
        $doc = new WordDocument('نوسراوی پشتگیری - '.$patient->full_name);
        $doc->letterhead(number: $refNo);
        $doc->addressee($recipient, $subject);

        $doc->letterText('سڵاو و ڕێز ...');
        $doc->letterText('ئاماژە بە تۆمارە فەرمییەکانی ('.config('org.name').' / '.config('org.branch').')، پشتگیری دەکەین کە هاووڵاتی ئاماژەپێکراوی خوارەوە ئەندامی بەردەوام و تۆمارکراوی کۆمەڵەکەمانە و نەخۆشی خوێنبەربوونی بۆماوەیی هەیە و ئەم زانیاریانەی خوارەوە لە تۆمارەکانی کۆمەڵەدا هەیە:');

        $severity = $patient->severity ? ' (پلەی '.$patient->severity->label().')' : '';
        $details = [
            'ناوی تەواو' => $patient->full_name,
            'کۆدی نەخۆش' => $patient->patient_code,
            'ژمارەی ئەندامێتی' => $patient->membership_number ?: '—',
            'پلەی ئەندام' => $patient->membership_type?->label() ?? 'ئەندامی ئاسایی',
            'جۆری نەخۆشی' => ($patient->hemophilia_type?->label() ?? '—').$severity,
            'گروپی خوێن' => $patient->blood_group?->value ?? '—',
            'کۆدی نەخۆشخانەی هیوا' => $patient->hiwa_code ?: '—',
            'ژمارەی ناسنامە' => $patient->national_id ?: '—',
            'ژمارەی مۆبایل' => $patient->phone ?: '—',
            'تێبینی پزیشک' => $patient->medical_notes ?: '—',
            'کێشەی جەستە یان خاوەنپێداویستی تایبەت' => $patient->disability_special_needs ?: '—',
            'نەخۆشییە هاوشێوەکان' => $patient->comorbidities ?: '—',
        ];

        // A bordered box, as on the printed letter
        $box = $doc->section->addTable([
            'bidiVisual' => true,
            'layout' => 'fixed',
            'borderSize' => 6,
            'borderColor' => 'CBD5E1',
            'cellMarginTop' => 80,
            'cellMarginBottom' => 80,
            'cellMarginLeft' => 200,
            'cellMarginRight' => 200,
        ]);
        $box->addRow();
        $cell = $box->addCell($doc->width);
        foreach ($details as $label => $value) {
            $run = $cell->addTextRun(['bidi' => true, 'lineHeight' => 1.4]);
            $run->addText('• '.$label.': ', ['rtl' => true, 'bold' => true, 'size' => 10]);
            $run->addText($value, ['rtl' => true, 'size' => 10]);
        }
        $doc->section->addTextBreak();

        $doc->letterText('بەپێی یاسا و ڕێنماییە کارپێکراوەکانی حکومەتی هەرێمی کوردستان ئەم کەسە خاوەنپێداویستی تایبەتە، تکایە هاوکاری و ئاسانکاری پێویستی بۆ بکەن بۆ ڕاییکردنی مامەڵەکانی، ئەم پشتگیرییەی لەسەر داوای خۆی بۆکراوە.');
        $doc->letterText('لەگەڵ ڕێزدا ...');
        $doc->signature();

        return $doc->download('support-letter-'.$patient->patient_code);
    }
}
