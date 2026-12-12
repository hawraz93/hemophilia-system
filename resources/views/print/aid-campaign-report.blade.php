@extends('layouts.print', [
    'title' => 'ڕاپۆرتی دابەشکردنی هاوکاری - ' . $campaign->title,
    'printLabel' => 'چاپکردنی ڕاپۆرت (Print)',
])

@push('styles')
    /* Portrait matches what phones/Letter printers use, so page breaks are predictable. */
    @page { size: A4 portrait; margin: 8mm 10mm; }
    /* Compact so ~25 rows + signature + footer fit one page even on Letter. */
    @media print { .page { min-height: 0; } }
    table.print-table { font-size: 9.5px; }
    table.print-table th, table.print-table td { padding: 2px 5px; }
    .meta-grid { margin: 6px 0; padding: 4px 8px; font-size: 10px; }
    .signature-row { margin-top: 8px; }
    .signature-img { height: 18mm; }
    .print-footer { margin-top: 5mm; }
    .campaign-notes { margin-top: 10px; border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 10px; font-size: 11px; line-height: 1.8; break-inside: avoid; page-break-inside: avoid; }
    .campaign-notes strong { color: #b91c1c; }
@endpush

@section('content')
    <x-print.letterhead
        title="ڕاپۆرتی دابەشکردنی هاوکاری"
        subtitle="Official Aid Distribution List"
        :number="'CAM-' . $campaign->campaign_date->format('Y') . '-' . str_pad($campaign->id, 4, '0', STR_PAD_LEFT)"
    />

    @php
        $distributed = $campaign->patients->count();
    @endphp

    <div class="meta-grid">
        <div>ناوی هاوکاری: <strong>{{ $campaign->title }}</strong></div>
        <div>سەرچاوە / بەخشەر: <strong>{{ $campaign->source_funder ?: '—' }}</strong></div>
        <div>جۆری هاوکاری: <strong>{{ $campaign->category?->label() }}</strong></div>
        <div>بەرواری گەیشتن بۆ کۆمەڵە: <strong>{{ $campaign->campaign_date->format('Y-m-d') }}</strong></div>
        <div>بەرواری دەستپێکی دابەشکردن: <strong>{{ $campaign->distribution_date?->format('Y-m-d') ?? '—' }}</strong></div>
        <div>بڕ بۆ هەر کەسێک: <strong>{{ number_format($campaign->amount_per_patient) }} IQD</strong></div>
        <div>بڕی هاتوو: <strong>{{ $campaign->max_recipients }}</strong></div>
        <div>دابەشکراو: <strong>{{ $distributed }}</strong></div>
        <div>ماوە لە کۆگا: <strong>{{ max(0, $campaign->max_recipients - $distributed) }}</strong></div>
    </div>

    @php
        $columns = \App\Services\AidPrintColumns::enabled();
        $mono = ['membership_number', 'phone', 'received_at', 'patient_code'];
    @endphp

    <table class="print-table">
        <thead>
            <tr>
                <th style="width: 28px; text-align: center;">#</th>
                @foreach($columns as $col)
                    <th @if($col === 'signature') style="width: 100px; text-align: center;" @endif>{{ \App\Services\AidPrintColumns::label($col) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($campaign->patients as $p)
                <tr>
                    <td style="text-align: center; font-weight: bold;">{{ $loop->iteration }}</td>
                    @foreach($columns as $col)
                        @if($col === 'signature')
                            <td></td>
                        @elseif($col === 'full_name')
                            <td><strong>{{ \App\Services\AidPrintColumns::value($col, $p) }}</strong></td>
                        @elseif($col === 'phone')
                            <td style="font-family: monospace; direction: ltr; text-align: right;">{{ \App\Services\AidPrintColumns::value($col, $p) }}</td>
                        @else
                            <td @if(in_array($col, $mono, true)) style="font-family: monospace;" @endif>{{ \App\Services\AidPrintColumns::value($col, $p) }}</td>
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) + 1 }}" style="text-align: center; padding: 10px; color: #94a3b8;">هیچ نەخۆشێک تۆمار نەکراوە.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if(filled($campaign->notes))
        <div class="campaign-notes"><strong>تێبینی:</strong> {{ $campaign->notes }}</div>
    @endif

    <x-print.signature />
@endsection
