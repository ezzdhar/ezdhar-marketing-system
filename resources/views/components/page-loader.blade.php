{{-- Full-screen "ازدهار" loader: shown while moving to another page (wire:navigate) or tab. Driven by resources/js/app.js. --}}
<div id="ezdhar-loader" class="ezdhar-loader" aria-hidden="true" role="status">
    <div class="flex flex-col items-center gap-5">
        <div class="relative grid size-24 place-items-center">
            <span class="ezdhar-ring absolute inset-0"></span>
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-9 w-auto">
        </div>
        <p class="text-lg font-bold text-brand-dark">ازدهار</p>
        <p class="-mt-4 text-xs text-ink-soft">ثانية واحدة…</p>
    </div>
</div>
