{{-- Lead: new / edit standalone task. --}}
<x-modal wire:model="showTaskForm" :title="$editingTaskId ? 'تعديل التاسك' : 'تاسك جديد'" maxWidth="max-w-xl">
    @if ($showTaskForm)
        <form wire:submit="saveTask" class="space-y-6" novalidate>
            <div>
                <x-select label="الموظف" wire:model="taskUserId">
                    <option value="">اختار…</option>
                    @foreach ($this->taskPeople() as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} — {{ $p->roleTitle() }}</option>
                    @endforeach
                </x-select>
                @error('user_id')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </div>
            <div>
                <x-input label="العنوان" wire:model="taskTitle" maxlength="150" placeholder="مثلًا: براندينج لعميل جديد" />
                @error('title')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </div>
            <div>
                <x-textarea label="المطلوب" wire:model="taskDescription" rows="5" />
                @error('description')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-6 sm:grid-cols-2">
                <x-select label="العميل (اختياري)" wire:model="taskClientId">
                    <option value="">من غير عميل</option>
                    @foreach ($this->taskClients() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-select>
                <div>
                    <x-input label="ميعاد التسليم (اختياري)" type="date" wire:model="taskDue" />
                    @error('due_date')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="text-xs text-ink-soft">التاسك بيدخل في ترتيب تاسكات الموظف، وتقدر تطلّعه أول القايمة من صفحة تاسكاته.</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-button type="submit" icon="send" loading="saveTask">{{ $editingTaskId ? 'حفظ' : 'إرسال' }}</x-button>
                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                @if ($editingTaskId)
                    <button type="button" wire:click="deleteTask" wire:confirm="تمسح التاسك ده؟" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                        <x-lucide-trash-2 class="size-4" /> مسح
                    </button>
                @endif
            </div>
        </form>
    @endif
</x-modal>
