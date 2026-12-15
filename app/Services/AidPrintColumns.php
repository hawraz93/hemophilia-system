<?php

namespace App\Services;

use App\Models\Patient;
use App\Models\Setting;

/**
 * Which columns the aid-distribution report (print and Word) shows, and in what order.
 * The admin edits this on the print settings page; it is stored in the settings table.
 */
class AidPrintColumns
{
    public const SETTING_KEY = 'aid_report_columns';

    /** Columns that can never be hidden: without them the list is worthless. */
    public const REQUIRED = ['full_name', 'signature'];

    /** key => [label, default visible] — array order is the default order. */
    public static function definitions(): array
    {
        return [
            'full_name' => ['ناوی سیانی', true],
            'membership_number' => ['ژ.ئەندامێتی', true],
            'district' => ['قەزا', true],
            'neighborhood' => ['گەڕەک', true],
            'address' => ['ناونیشان', true],
            'phone' => ['ژمارەی مۆبایل', true],
            'received_at' => ['بەرواری وەرگرتن', true],
            'signature' => ['واژۆی وەرگر', true],
            'mother_name' => ['ناوی سیانی دایک', false],
            'patient_code' => ['کۆدی نەخۆش', false],
            'hemophilia_type' => ['جۆری نەخۆشی', false],
            'blood_group' => ['گروپی خوێن', false],
        ];
    }

    /** Full ordered list of [key, enabled] rows for the settings page. */
    public static function rows(): array
    {
        $defs = self::definitions();
        $saved = Setting::where('key', self::SETTING_KEY)->value('value');

        if (! is_array($saved)) {
            return collect($defs)->map(fn ($d, $k) => ['key' => $k, 'enabled' => $d[1]])->values()->all();
        }

        $rows = [];
        foreach ($saved as $row) {
            if (isset($defs[$row['key'] ?? ''])) {
                $rows[$row['key']] = ['key' => $row['key'], 'enabled' => (bool) $row['enabled']];
            }
        }
        // Columns added to the code after the setting was saved appear at the end, hidden
        foreach ($defs as $k => $d) {
            $rows[$k] ??= ['key' => $k, 'enabled' => false];
        }

        return array_values($rows);
    }

    /** Keys of the visible columns, in print order. Required columns are always included. */
    public static function enabled(): array
    {
        $keys = collect(self::rows())
            ->filter(fn ($r) => $r['enabled'] || in_array($r['key'], self::REQUIRED, true))
            ->pluck('key')
            ->all();

        return $keys;
    }

    public static function save(array $rows): void
    {
        $defs = self::definitions();
        $clean = [];
        foreach ($rows as $row) {
            if (isset($defs[$row['key'] ?? ''])) {
                $clean[] = [
                    'key' => $row['key'],
                    'enabled' => (bool) $row['enabled'] || in_array($row['key'], self::REQUIRED, true),
                ];
            }
        }

        $setting = Setting::firstOrNew(['key' => self::SETTING_KEY]);
        $old = $setting->exists ? $setting->toArray() : null;
        $setting->value = $clean;
        $setting->save();

        AuditLoggerService::log($old ? 'updated' : 'created', $setting, $old, $setting->toArray());
    }

    public static function label(string $key): string
    {
        return self::definitions()[$key][0] ?? $key;
    }

    /** Cell content for a patient (plain text; the view escapes it). */
    public static function value(string $key, Patient $p): string
    {
        return match ($key) {
            'full_name' => (string) $p->full_name,
            'membership_number' => $p->membership_number ?: '—',
            'district' => $p->district ?: '—',
            'neighborhood' => $p->neighborhood ?: '—',
            'address' => $p->address ?: '—',
            'phone' => $p->phone ?: '—',
            'received_at' => $p->pivot?->received_at ? \Carbon\Carbon::parse($p->pivot->received_at)->format('Y-m-d') : '—',
            'mother_name' => $p->mother_name ?: '—',
            'patient_code' => (string) $p->patient_code,
            'hemophilia_type' => (string) $p->hemophilia_type?->label(),
            'blood_group' => $p->blood_group?->value ?? '—',
            default => '',
        };
    }
}
