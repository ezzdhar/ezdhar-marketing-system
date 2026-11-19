<?php

namespace App\Livewire\Clients;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Platform;
use App\Models\User;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/** Lead-only modal to add or edit a client. The plan itself is changed from the client page. */
class ClientForm extends Component
{
    public bool $show = false;

    public ?int $clientId = null;

    public string $name = '';

    public string $field = '';

    public string $brief_link = '';

    public string $strategy_link = '';

    public string $branding_link = '';

    public string $agreement_link = '';

    public string $default_tov = '';

    public int|string $monthly_count = '';

    public string $start_date = '';

    /** @var list<int> */
    public array $platformIds = [];

    /** @var list<int> */
    public array $adminIds = [];

    /** @var list<int> */
    public array $moderatorIds = [];

    /** @var list<int> */
    public array $designerIds = [];

    /** @var list<int> */
    public array $contentCreatorIds = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    #[On('open-client-form')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $this->reset();

        if ($id) {
            $client = Client::with(['platforms', 'members'])->findOrFail($id);
            $this->clientId = $client->id;
            foreach (['name', 'field', 'default_tov', ...array_keys(Client::LINKS)] as $key) {
                $this->{$key} = (string) $client->{$key};
            }
            $this->platformIds = $client->platforms->pluck('id')->all();
            $as = fn (Role $r) => $client->members->filter(fn ($m) => $m->pivot->role === $r->value)->pluck('id')->values()->all();
            $this->adminIds = $as(Role::Admin);
            $this->moderatorIds = $as(Role::Moderator);
            $this->designerIds = $as(Role::Designer);
            $this->contentCreatorIds = $as(Role::ContentCreator);
        } else {
            $this->start_date = PlanScheduler::currentMonth()->addMonth()->toDateString();
        }

        $this->show = true;
    }

    #[Computed]
    public function platforms()
    {
        return Platform::ordered()
            ->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $this->platformIds))
            ->get();
    }

    #[Computed]
    public function admins()
    {
        return User::withRole(Role::Admin)->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $this->adminIds))->orderBy('name')->get();
    }

    #[Computed]
    public function moderators()
    {
        return User::withRole(Role::Moderator)->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $this->moderatorIds))->orderBy('name')->get();
    }

    #[Computed]
    public function designers()
    {
        return User::withRole(Role::Designer)->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $this->designerIds))->orderBy('name')->get();
    }

    #[Computed]
    public function contentCreators()
    {
        return User::withRole(Role::ContentCreator)->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $this->contentCreatorIds))->orderBy('name')->get();
    }

    public function toggle(string $list, int $id): void
    {
        abort_unless(in_array($list, ['platformIds', 'adminIds', 'moderatorIds', 'designerIds', 'contentCreatorIds'], true), 400);
        $this->{$list} = in_array($id, $this->{$list}, true)
            ? array_values(array_diff($this->{$list}, [$id]))
            : [...$this->{$list}, $id];
    }

    protected function rules(): array
    {
        $link = ['nullable', 'url:https,http', 'max:500'];
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'field' => ['nullable', 'string', 'max:120'],
            'brief_link' => $link,
            'strategy_link' => $link,
            'branding_link' => $link,
            'agreement_link' => $link,
            'default_tov' => ['nullable', 'string', 'max:2000'],
            'platformIds' => ['required', 'array', 'min:1'],
            'platformIds.*' => ['integer', Rule::exists('platforms', 'id')],
            'adminIds' => ['array'],
            'adminIds.*' => ['integer', Rule::exists('user_roles', 'user_id')->where('role', Role::Admin->value)],
            'moderatorIds' => ['array'],
            'moderatorIds.*' => ['integer', Rule::exists('user_roles', 'user_id')->where('role', Role::Moderator->value)],
            'contentCreatorIds' => ['array'],
            'contentCreatorIds.*' => ['integer', Rule::exists('user_roles', 'user_id')->where('role', Role::ContentCreator->value)],
            'designerIds' => ['array'],
            'designerIds.*' => ['integer', Rule::exists('user_roles', 'user_id')->where('role', Role::Designer->value)],
        ];

        if (! $this->clientId) {
            $rules['monthly_count'] = ['required', 'integer', 'between:1,31'];
            $rules['start_date'] = ['required', 'date', 'after_or_equal:'.PlanScheduler::currentMonth()->toDateString()];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'start_date.after_or_equal' => 'تاريخ البدء لازم يكون في الشهر الحالي أو بعده.',
            'platformIds.required' => 'اختار منصة واحدة على الأقل.',
            'platformIds.min' => 'اختار منصة واحدة على الأقل.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'اسم العميل', 'field' => 'المجال', 'brief_link' => 'البريف', 'strategy_link' => 'الاستراتيجي',
            'branding_link' => 'البراندينج', 'agreement_link' => 'الاتفاقية', 'default_tov' => 'الـ TOV',
            'platformIds' => 'المنصات', 'monthly_count' => 'عدد الكرييتفز', 'start_date' => 'تاريخ البدء',
        ];
    }

    public function save(PlanScheduler $scheduler): void
    {
        $this->validate();

        $details = ['name' => trim($this->name)];
        foreach (['field', 'default_tov', ...array_keys(Client::LINKS)] as $key) {
            $details[$key] = trim($this->{$key}) ?: null;
        }

        if (! $this->clientId) {
            $start = CarbonImmutable::parse($this->start_date)->startOfDay();
            $available = PlanScheduler::availableDays($start->startOfMonth(), $start->day);
            if ((int) $this->monthly_count > $available) {
                $this->addError('monthly_count', "الأيام الباقية في الشهر من تاريخ البدء {$available} يوم بس، ومينفعش أكتر من بوست واحد من الخطة في اليوم.");

                return;
            }
        }

        $isNew = ! $this->clientId;

        $client = DB::transaction(function () use ($details, $scheduler, $isNew) {
            $client = $isNew
                ? Client::create($details + ['created_by' => auth()->id()])
                : tap(Client::findOrFail($this->clientId))->update($details);

            $client->platforms()->sync($this->platformIds);
            $client->syncTeam([
                Role::Admin->value => $this->adminIds,
                Role::Moderator->value => $this->moderatorIds,
                Role::Designer->value => $this->designerIds,
                Role::ContentCreator->value => $this->contentCreatorIds,
            ]);

            if ($isNew) {
                $scheduler->createInitialPlan($client, (int) $this->monthly_count, CarbonImmutable::parse($this->start_date), auth()->user());
            }

            return $client;
        });

        $this->show = false;
        $this->dispatch('client-saved', id: $client->id);
        $this->dispatch('toast', message: $isNew ? 'تم إضافة العميل وتوزيع خطته' : 'تم حفظ بيانات العميل');
    }

    public function render()
    {
        return view('livewire.clients.client-form');
    }
}
