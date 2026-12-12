<?php

namespace App\Livewire;

use App\Services\AidPrintColumns;
use Livewire\Component;

class PrintSettings extends Component
{
    /** @var array<int, array{key: string, enabled: bool}> */
    public array $rows = [];

    public function mount(): void
    {
        $this->authorize('manage-users');
        $this->rows = AidPrintColumns::rows();
    }

    public function move(int $index, int $direction): void
    {
        $this->authorize('manage-users');
        $target = $index + $direction;

        if (! isset($this->rows[$index], $this->rows[$target])) {
            return;
        }

        [$this->rows[$index], $this->rows[$target]] = [$this->rows[$target], $this->rows[$index]];
    }

    public function save(): void
    {
        $this->authorize('manage-users');
        AidPrintColumns::save($this->rows);
        $this->rows = AidPrintColumns::rows();
        session()->flash('message', 'ڕێکخستنی ستوونەکانی پرنت پاشەکەوت کرا.');
    }

    public function resetDefaults(): void
    {
        $this->authorize('manage-users');
        $this->rows = collect(AidPrintColumns::definitions())
            ->map(fn ($d, $k) => ['key' => $k, 'enabled' => $d[1]])->values()->all();
    }

    public function render()
    {
        $visible = collect($this->rows)
            ->filter(fn ($r) => $r['enabled'] || in_array($r['key'], AidPrintColumns::REQUIRED, true))
            ->pluck('key');

        return view('livewire.print-settings', ['visibleCount' => $visible->count(), 'visible' => $visible]);
    }
}
