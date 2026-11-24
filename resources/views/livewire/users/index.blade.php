<div>
    <x-page-header title="الموظفين" subtitle="أضف الموظفين وأدوارهم، وتحكم في حساباتهم. الموظف ممكن يبقى ليه أكتر من دور.">
        <x-slot:actions>
            <x-button variant="secondary" icon="flask-conical" wire:click="$set('showDemo', true)">حسابات تجريبية</x-button>
            <x-button icon="plus" wire:click="create">موظف جديد</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 flex flex-wrap gap-2" role="tablist">
        @foreach (['' => 'الكل'] + collect(\App\Enums\Role::assignable())->mapWithKeys(fn ($r) => [$r->value => $r->pluralLabel()])->all() as $value => $label)
            <button type="button" wire:click="$set('roleFilter', '{{ $value }}')" role="tab" aria-selected="{{ $roleFilter === $value ? 'true' : 'false' }}"
                @class(['rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $roleFilter === $value, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $roleFilter !== $value])>
                {{ $label }} <span class="opacity-70">({{ $this->counts[$value] }})</span>
            </button>
        @endforeach
    </div>

    @if ($this->employees->isEmpty())
        <x-empty-state icon="user-plus" title="لسه مفيش موظفين" description="ابدأ بإضافة أول أدمن أو مودريتور، وابعتله الإيميل وكلمة المرور المؤقتة.">
            <x-button icon="plus" wire:click="create">موظف جديد</x-button>
        </x-empty-state>
    @else
        <div class="card overflow-hidden">
            {{-- Desktop table --}}
            <table class="hidden w-full text-sm md:table">
                <thead class="bg-ink-light/60 text-right text-xs text-ink-dark">
                    <tr>
                        <th class="px-6 py-3 font-medium">الموظف</th>
                        <th class="px-4 py-3 font-medium">الدور</th>
                        <th class="px-4 py-3 font-medium">الحالة</th>
                        <th class="px-4 py-3 font-medium">آخر دخول</th>
                        <th class="px-6 py-3"><span class="sr-only">إجراءات</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-light">
                    @foreach ($this->employees as $employee)
                        <tr wire:key="u-{{ $employee->id }}" @class(['bg-ink-light/40' => ! $employee->active])>
                            <td @class(['px-6 py-4', 'opacity-60' => ! $employee->active])>
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$employee" />
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">{{ $employee->name }}</p>
                                        <p class="ltr truncate text-xs text-ink-soft">{{ $employee->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4">@include('livewire.users.partials.roles', ['employee' => $employee])</td>
                            <td class="px-4 py-4">@include('livewire.users.partials.status', ['employee' => $employee])</td>
                            <td class="px-4 py-4 text-xs text-ink-dark">{{ $employee->last_login_at?->diffForHumans() ?? 'لم يدخل بعد' }}</td>
                            <td class="px-6 py-4">@include('livewire.users.partials.actions', ['employee' => $employee])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- Mobile cards --}}
            <ul class="divide-y divide-ink-light md:hidden">
                @foreach ($this->employees as $employee)
                    <li wire:key="um-{{ $employee->id }}" @class(['space-y-3 p-4', 'bg-ink-light/40' => ! $employee->active])>
                        <div class="flex items-center gap-3">
                            <x-avatar :user="$employee" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink">{{ $employee->name }}</p>
                                <p class="ltr truncate text-xs text-ink-soft">{{ $employee->email }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @include('livewire.users.partials.roles', ['employee' => $employee])
                            @include('livewire.users.partials.status', ['employee' => $employee])
                        </div>
                        @include('livewire.users.partials.actions', ['employee' => $employee])
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Create / edit --}}
    <x-modal wire:model="showForm" :title="$editingId ? 'تعديل موظف' : 'موظف جديد'">
        <form wire:submit="save" class="space-y-7" novalidate>
            <div class="grid gap-7 sm:grid-cols-2">
                <x-input label="الاسم" wire:model="name" />
                <x-input label="البريد الإلكتروني" type="email" wire:model="email" />
            </div>
            <fieldset>
                <legend class="mb-3 text-sm font-semibold text-ink">الدور <span class="font-normal text-ink-soft">(ممكن أكتر من دور)</span></legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Enums\Role::assignable() as $r)
                        @php($on = in_array($r->value, $roles, true))
                        <button type="button" wire:click="toggleRole('{{ $r->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class(['rounded-full border px-3.5 py-1.5 text-sm transition', 'border-brand bg-brand-light text-brand-dark' => $on, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => ! $on])>
                            @if ($on)<x-lucide-check class="-mr-1 inline size-4" />@endif {{ $r->arabicLabel() }}
                        </button>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-ink-soft">الـ Team Leader بيشوف ويعمل كل حاجة، فبيبقى دور لوحده.</p>
                @if (in_array('lead', $roles, true))
                    <div class="mt-3 flex gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                        <x-lucide-triangle-alert class="size-5 shrink-0" />
                        <p><b>خلي بالك:</b> الشخص ده هيبقى عنده كل الصلاحيات على المنصة، ويتحكم في كل حاجة زيك: العملاء والخطط والموافقات والموظفين والمنصات.</p>
                    </div>
                @endif
                @error('roles')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </fieldset>
            @if (in_array('designer', $roles, true))
                <div>
                    <x-select label="تخصص الديزاينر" wire:model="specialty">
                        @foreach (\App\Enums\Specialty::cases() as $sp)
                            <option value="{{ $sp->value }}">{{ $sp->label() }}</option>
                        @endforeach
                    </x-select>
                    <p class="mt-1.5 text-xs text-ink-soft">مجرد مسمى، ونوع الديزاينات اللي بيرفعها. الصلاحيات واحدة.</p>
                </div>
            @endif
            @if ($handoverNeeded)
                <div class="space-y-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-semibold">قبل ما تشيل الدور ده، شغله المفتوح لازم يروح لحد بنفس الدور:</p>
                    @foreach ($handoverNeeded as $rv => $h)
                        <div wire:key="ho-{{ $rv }}" class="space-y-2">
                            <p class="font-semibold">{{ $h['label'] }}:</p>
                            <ul class="list-inside list-disc">@foreach ($h['lines'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                            @if ($h['candidates'])
                                <x-select label="مين يستلم شغل الـ{{ $h['label'] }}؟" wire:model="handover.{{ $rv }}" surface="bg-amber-50">
                                    <option value="">اختار…</option>
                                    @foreach ($h['candidates'] as $cid => $cname)
                                        <option value="{{ $cid }}">{{ $cname }}</option>
                                    @endforeach
                                </x-select>
                            @else
                                <p>مفيش حد تاني نشط بالدور ده. ضيف حد بالدور ده الأول.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
            @unless ($editingId)
                <div>
                    <div class="flex items-start gap-3">
                        <x-input class="flex-1" label="كلمة المرور المؤقتة" wire:model="password" autocomplete="off" hint="الموظف هيغيّرها أول ما يدخل." />
                        <button type="button" wire:click="regeneratePassword('password')" class="mt-2 rounded-lg p-2.5 text-brand-dark hover:bg-brand-light" title="توليد كلمة مرور جديدة" aria-label="توليد كلمة مرور جديدة">
                            <x-lucide-refresh-cw class="size-5" />
                        </button>
                    </div>
                </div>
            @endunless
            <div class="flex gap-3">
                <x-button type="submit" class="min-w-40" loading="save">{{ $editingId ? 'حفظ' : 'إضافة الموظف' }}</x-button>
                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Reset password --}}
    <x-modal wire:model="showReset" title="إعادة تعيين كلمة المرور" maxWidth="max-w-lg">
        <form wire:submit="resetPassword" class="space-y-6" novalidate>
            <p class="text-sm leading-relaxed text-ink-dark">هيتم تسجيل خروج الموظف من كل الأجهزة، وهيطلب منه يختار كلمة مرور جديدة أول ما يدخل بالمؤقتة دي.</p>
            <div class="flex items-start gap-3">
                <x-input class="flex-1" label="كلمة المرور المؤقتة" wire:model="newPassword" autocomplete="off" />
                <button type="button" wire:click="regeneratePassword('newPassword')" class="mt-2 rounded-lg p-2.5 text-brand-dark hover:bg-brand-light" aria-label="توليد كلمة مرور جديدة">
                    <x-lucide-refresh-cw class="size-5" />
                </button>
            </div>
            <div class="flex gap-3">
                <x-button type="submit" loading="resetPassword">تعيين</x-button>
                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Deactivate --}}
    <x-modal wire:model="showDeactivate" title="إيقاف الحساب" maxWidth="max-w-lg">
        @if ($openWork)
            <div class="space-y-4">
                <div class="rounded-xl bg-danger-light p-4 text-sm text-danger-dark">
                    <p class="mb-2 font-semibold">مينفعش توقف الحساب ده دلوقتي. لسه عنده شغل مفتوح:</p>
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($openWork as $line)<li>{{ $line }}</li>@endforeach
                    </ul>
                </div>
                @foreach ($reassignRoles as $rv => $r)
                    <div wire:key="rr-{{ $rv }}" class="space-y-3 rounded-xl border border-ink-light-active p-4">
                        <p class="text-sm font-semibold text-ink">شغله كـ{{ $r['label'] }}</p>
                        <ul class="list-inside list-disc text-xs text-ink-dark">@foreach ($r['lines'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                        @if ($r['candidates'])
                            <div class="flex flex-wrap items-start gap-3">
                                <x-select class="min-w-48 flex-1" label="مين يستلمه؟" wire:model="reassignTo.{{ $rv }}">
                                    <option value="">اختار…</option>
                                    @foreach ($r['candidates'] as $cid => $cname)
                                        <option value="{{ $cid }}">{{ $cname }}</option>
                                    @endforeach
                                </x-select>
                                <x-button icon="arrow-left-right" wire:click="reassign('{{ $rv }}')" loading="reassign" class="mt-1">نقل</x-button>
                            </div>
                        @else
                            <p class="text-xs text-ink-dark">مفيش حد تاني نشط بالدور ده. ضيف حد بالدور ده الأول.</p>
                        @endif
                    </div>
                @endforeach
                <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
            </div>
        @else
            <div class="space-y-6">
                <p class="text-sm leading-relaxed text-ink-dark">الموظف مش هيقدر يدخل السيستم، وهيتسجل خروجه من كل الأجهزة. تقدر ترجّع الحساب في أي وقت، وكل شغله القديم محفوظ.</p>
                <div class="flex gap-3">
                    <x-button variant="danger" wire:click="deactivate" loading="deactivate">إيقاف الحساب</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            </div>
        @endif
    </x-modal>

    {{-- Delete (deactivated accounts only) --}}
    <x-modal wire:model="showDeleteUser" title="مسح الحساب نهائيًا" maxWidth="max-w-lg">
        @if ($showDeleteUser && ($du = \App\Models\User::find($deleteUserId)))
            <div class="space-y-5">
                <div class="rounded-xl bg-danger-light p-4 text-sm leading-relaxed text-danger-darker">
                    هيتمسح حساب <b>{{ $du->name }}</b> ({{ $du->email }}) نهائيًا. <b>المسح ده مينفعش يرجع.</b>
                </div>
                <p class="text-sm text-ink-dark">شغله اللي اتعمل (الكرييتفس والديزاينات والكونتنت) هيفضل موجود، وفي السجل هيظهر مكان اسمه "حساب اتمسح".</p>
                <div class="flex gap-3">
                    <x-button variant="danger" icon="trash-2" wire:click="deleteUser" loading="deleteUser">مسح نهائي</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            </div>
        @endif
    </x-modal>
    <x-modal wire:model="showDemo" title="حسابات تجريبية" maxWidth="max-w-xl">
        @if ($showDemo)
            @if ($this->demoExists())
                <p class="mb-4 text-sm text-ink-dark">ادخل بأي حساب من دول في متصفح تاني (أو نافذة تصفح خفي) وجرّب الشغل من ناحيته. كلمة المرور لكلهم: <b class="ltr inline-block">{{ \App\Console\Commands\DemoData::PASSWORD }}</b></p>
                <ul class="mb-6 space-y-2 text-sm">
                    @foreach (\App\Models\User::where('email', 'like', '%'.\App\Console\Commands\DemoData::DOMAIN)->get() as $demo)
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-ink-light/60 px-3 py-2">
                            <span class="font-semibold">{{ $demo->name }} <span class="text-xs font-normal text-ink-soft">· {{ $demo->roleTitle() }}</span></span>
                            <span class="ltr text-xs">{{ $demo->email }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mb-4 rounded-xl bg-amber-50 p-3 text-xs text-amber-900">كل حاجة تجريبية اسمها بيبدأ بـ "تجريبي". لما تخلّص، امسحها كلها بزرار واحد.</p>
                <div class="flex flex-wrap gap-3">
                    <x-button variant="danger" icon="trash-2" wire:click="removeDemo" loading="removeDemo" wire:confirm="تمسح كل البيانات التجريبية (العملاء والموظفين والتاسكات التجريبية)؟">امسح البيانات التجريبية</x-button>
                    <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
                </div>
            @else
                <p class="mb-4 text-sm leading-relaxed text-ink-dark">هيتعمل حساب لكل دور (مودريتور، كونتنت كرييتور، ديزاينر جرافيك، ديزاينر فيديو) و3 عملاء تجريبيين فيهم أيام في كل المراحل، وتاسكين منفصلين. كله بيبدأ بـ "تجريبي" وتقدر تمسحه بزرار واحد.</p>
                <div class="flex flex-wrap gap-3">
                    <x-button icon="flask-conical" wire:click="createDemo" loading="createDemo">اعمل الحسابات التجريبية</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            @endif
        @endif
    </x-modal>
</div>
