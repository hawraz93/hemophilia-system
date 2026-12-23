<?php

namespace App\Services\Word;

use App\Models\Patient;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editable Word (.docx) version of a patient's medical and assistance summary. */
class PatientSummaryWordReport
{
    /** Expects medicalLogs and assistances to be loaded. */
    public static function download(Patient $patient): BinaryFileResponse
    {
        $doc = new WordDocument('ڕاپۆرتی گشتی نەخۆش - '.$patient->full_name);
        $doc->letterhead('ڕاپۆرتی پزیشکی و کۆمەکی نەخۆش', $patient->patient_code, subtitle: 'Patient Medical & Assistance Summary');

        $doc->heading('زانیاری کەسی و ناسنامەی نەخۆش');
        $doc->infoGrid([
            ['ناوی تەواو: ', $patient->full_name, true],
            ['کۆدی هیوا: ', $patient->hiwa_code ?? '—', false],
            ['ژمارەی ئەندامێتی: ', $patient->membership_number ?? '—', false],
            ['ڕەگەز: ', $patient->gender?->label() ?? '—', true],
            ['بەرواری لەدایکبوون: ', ($patient->dob ? $patient->dob->format('Y-m-d') : '—')." ({$patient->age} ساڵ)", true],
            ['ژمارەی مۆبایل: ', $patient->phone ?? '—', false],
            ['پارێزگا / قەزا: ', ($patient->governorate ?? '—').' / '.($patient->district ?? '—'), true],
            ['دۆخی هاوسەرگیری: ', $patient->marital_status?->label() ?? '—', true],
            ['لیستی دۆخی نەخۆش: ', $patient->list_status->label(), true],
        ]);

        $doc->heading('پرۆفایلی پزیشکی و تاقیکردنەوەکان');
        $doc->infoGrid([
            ['جۆری هیمۆفیلیا: ', $patient->hemophilia_type?->label() ?? '—', true],
            ['ئاستی سەختی (Severity): ', $patient->severity?->label() ?? '—', true],
            ['گرووپی خوێن: ', $patient->blood_group?->value ?? '—', false],
            ['Hepatitis B: ', $patient->hepatitis_b?->label() ?? '—', true],
            ['Hepatitis C: ', $patient->hepatitis_c?->label() ?? '—', true],
            ['HIV: ', $patient->hiv?->label() ?? '—', true],
        ]);

        if ($patient->medicalLogs->isNotEmpty()) {
            $doc->heading('تۆماری سەردانی پزیشکی و فاکتەرەکان');
            $doc->table([
                ['label' => 'بەروار', 'width' => 1150, 'ltr' => true],
                ['label' => 'جۆری سەردان / ڕووداو', 'weight' => 1500, 'bold' => true],
                ['label' => 'نەخۆشخانە', 'weight' => 1600],
                ['label' => 'Factor & Dose', 'weight' => 1600],
                ['label' => 'وردەکاری', 'weight' => 2600],
            ], $patient->medicalLogs->sortByDesc('log_date')->map(fn ($log) => [
                $log->log_date->format('Y-m-d'),
                $log->log_type->label(),
                $log->hospital_name ?? '—',
                $log->factor_name_dose ?? '—',
                $log->details ?? '—',
            ]), '', numbered: false);
        }

        if ($patient->assistances->isNotEmpty()) {
            $doc->heading('مێژووی هاوکاری و یارمەتییەکان');
            $doc->table([
                ['label' => 'کۆد', 'width' => 1500, 'ltr' => true, 'bold' => true],
                ['label' => 'بەروار', 'width' => 1150, 'ltr' => true],
                ['label' => 'جۆری هاوکاری', 'weight' => 1400],
                ['label' => 'سەرچاوە / دابینکەر', 'weight' => 1800],
                ['label' => 'سەرچاوەی پارە', 'weight' => 1400],
                ['label' => 'بڕی پارە (IQD)', 'width' => 1400, 'ltr' => true, 'bold' => true],
            ], $patient->assistances->sortByDesc('assistance_date')->map(fn ($aid) => [
                $aid->assistance_number,
                $aid->assistance_date->format('Y-m-d'),
                $aid->category->label(),
                $aid->source_funder ?: '—',
                $aid->funding_source?->shortLabel() ?? '—',
                number_format($aid->amount),
            ]), '', numbered: false);
        }

        $doc->signature();

        return $doc->download('patient-summary-'.$patient->patient_code);
    }
}
