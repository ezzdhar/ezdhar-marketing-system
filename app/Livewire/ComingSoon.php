<?php

namespace App\Livewire;

use Livewire\Component;

/** Placeholder for screens delivered in later phases, so the navigation is already complete. */
class ComingSoon extends Component
{
    private const PAGES = [
        'dashboard' => ['الرئيسية', 'الداشبورد والمهام والطلبات المنتظرة', 4],
        'clients.index' => ['العملاء', 'العملاء وخطط الشهر والتقويم', 2],
        'approvals.index' => ['الموافقات', 'صندوق الموافقات والرفض بالسبب', 4],
        'publishing.index' => ['المنشورات', 'شغل النهاردة والمتأخر وتم النشر', 5],
    ];

    public string $title = '';

    public string $description = '';

    public int $phase = 0;

    public function mount(): void
    {
        [$this->title, $this->description, $this->phase] = self::PAGES[request()->route()->getName()];
    }

    public function render()
    {
        return view('livewire.coming-soon')
            ->layout('layouts.app')
            ->title($this->title);
    }
}
