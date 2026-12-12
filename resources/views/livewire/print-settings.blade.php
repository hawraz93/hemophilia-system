<div class="space-y-6 max-w-3xl">
    <x-flash-messages />

    <div>
        <h1 class="text-2xl font-black text-slate-900 dark:text-white">ڕێکخستنی پرنتی هاوکاری</h1>
        <p class="text-xs text-slate-500 mt-1">هەڵبژێرە کام ستوونانە لە لیستی دابەشکردنی هاوکاری دەربکەون و ڕیزبەندییان چۆن بێت.</p>
    </div>

    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm divide-y divide-slate-100 dark:divide-slate-700">
        @foreach($rows as $i => $row)
            @php $required = in_array($row['key'], \App\Services\AidPrintColumns::REQUIRED, true); @endphp
            <div wire:key="col-{{ $row['key'] }}" class="flex items-center justify-between gap-3 px-4 py-3">
                <label class="flex items-center gap-3 text-sm font-bold text-slate-700 dark:text-slate-200">
                    <input type="checkbox" wire:model.live="rows.{{ $i }}.enabled" @checked($row['enabled'] || $required) @disabled($required) class="rounded border-slate-300 text-rose-600">
                    <span>{{ \App\Services\AidPrintColumns::label($row['key']) }}</span>
                    @if($required)
                        <span class="text-[10px] text-slate-400 font-bold">(پێویستە)</span>
                    @endif
                </label>
                <div class="flex items-center gap-1">
                    <button type="button" wire:click="move({{ $i }}, -1)" @disabled($i === 0) class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-700 text-xs disabled:opacity-30" title="سەرەوە">▲</button>
                    <button type="button" wire:click="move({{ $i }}, 1)" @disabled($i === count($rows) - 1) class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-700 text-xs disabled:opacity-30" title="خوارەوە">▼</button>
                </div>
            </div>
        @endforeach
    </div>

    <div class="bg-slate-50 dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 p-4">
        <p class="text-xs font-extrabold text-slate-500 mb-2">پێشبینین (ڕیزبەندی ستوونەکان):</p>
        <div class="flex flex-wrap gap-1.5">
            <span class="px-2 py-1 rounded bg-slate-200 text-[11px] font-bold">#</span>
            @foreach($visible as $key)
                <span class="px-2 py-1 rounded bg-rose-100 text-rose-700 text-[11px] font-bold">{{ \App\Services\AidPrintColumns::label($key) }}</span>
            @endforeach
        </div>
        @if($visibleCount > 8)
            <p class="text-xs text-amber-600 font-bold mt-3">ئاگادارکردنەوە: {{ $visibleCount }} ستوون هەڵبژێردراوە، نووسینەکە لە پرنتدا زۆر بچووک دەبێت.</p>
        @endif
    </div>

    <div class="flex items-center gap-3">
        <button wire:click="save" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs shadow-md shadow-rose-600/20">پاشەکەوتکردن</button>
        <button wire:click="resetDefaults" class="px-4 py-2 bg-slate-100 dark:bg-slate-700 rounded-xl font-bold text-xs">گەڕاندنەوە بۆ ئاسایی</button>
    </div>
</div>
