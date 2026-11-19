<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use HasFactory;

    public const LINKS = [
        'brief_link' => 'البريف',
        'strategy_link' => 'الاستراتيجي',
        'branding_link' => 'البراندينج',
        'agreement_link' => 'الاتفاقية',
    ];

    protected $fillable = [
        'name', 'field', 'brief_link', 'strategy_link', 'branding_link', 'agreement_link',
        'default_tov', 'created_by', 'archived_at',
    ];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /**
     * Everyone assigned to the client, one row per (person, role): someone who is Admin and
     * Moderator here appears twice, with `pivot->role` telling which.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(ClientMember::class)->withPivot('role');
    }

    /** People assigned to this client in the given role. */
    public function membersAs(Role $role): BelongsToMany
    {
        return $this->members()->wherePivot('role', $role->value);
    }

    public function admins(): BelongsToMany
    {
        return $this->membersAs(Role::Admin);
    }

    public function moderators(): BelongsToMany
    {
        return $this->membersAs(Role::Moderator);
    }

    public function designers(): BelongsToMany
    {
        return $this->membersAs(Role::Designer);
    }

    /** Is the user assigned here in this role (and still holds it)? */
    public function hasMember(User $user, Role $role): bool
    {
        return $user->active && $user->hasRole($role) && $this->membersAs($role)->whereKey($user->id)->exists();
    }

    /**
     * Replace the team: role value => list of user ids.
     *
     * @param  array<string, list<int>>  $team
     */
    public function syncTeam(array $team): void
    {
        \Illuminate\Support\Facades\DB::table('client_user')->where('client_id', $this->id)->delete();
        $rows = [];
        foreach ($team as $role => $ids) {
            foreach (array_unique($ids) as $id) {
                $rows[] = ['client_id' => $this->id, 'user_id' => (int) $id, 'role' => $role instanceof Role ? $role->value : $role];
            }
        }
        if ($rows) {
            \Illuminate\Support\Facades\DB::table('client_user')->insert($rows);
        }
        $this->unsetRelation('members');
    }

    public function contentCreators(): BelongsToMany
    {
        return $this->membersAs(Role::ContentCreator);
    }

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class)->latest('id');
    }

    public function designs(): HasMany
    {
        return $this->hasMany(Design::class)->latest('id');
    }

    /** Designers assigned to this client may upload designs for it. */
    public function hasDesigner(User $user): bool
    {
        return $this->hasMember($user, Role::Designer);
    }

    public function platforms(): BelongsToMany
    {
        return $this->belongsToMany(Platform::class)
            ->withPivot(['page_url', 'ready_at', 'ready_by'])
            ->orderBy('platforms.sort');
    }

    public function plans(): HasMany
    {
        return $this->hasMany(ClientPlan::class)->orderBy('effective_month');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Slot::class)->orderBy('date');
    }

    public function creatives(): HasMany
    {
        return $this->hasMany(Creative::class)->orderBy('date')->orderBy('id');
    }

    /** Admins assigned to this client may create and edit its creatives. */
    public function hasAdmin(User $user): bool
    {
        return $this->hasMember($user, Role::Admin);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** The plan in force for the given month, or null before the client starts. */
    public function planFor(CarbonImmutable $month): ?ClientPlan
    {
        $month = $month->startOfMonth();

        return $this->plans->filter(fn (ClientPlan $p) => $p->effective_month->lte($month))->last();
    }

    public function firstMonth(): ?CarbonImmutable
    {
        return $this->plans->first()?->effective_month;
    }

    /** @return list<string> Labels of the client's empty file links. */
    public function missingLinks(): array
    {
        return array_values(array_map(
            fn ($key) => self::LINKS[$key],
            array_filter(array_keys(self::LINKS), fn ($key) => blank($this->{$key})),
        ));
    }

    public function pagesAllReady(): bool
    {
        return $this->platforms->isNotEmpty() && $this->platforms->every(fn ($p) => $p->pivot->ready_at !== null);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /** Lead sees every client; Admins and Moderators see the clients assigned to them. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isLead()
            ? $query
            : $query->whereNull('archived_at')->whereHas('members', fn ($q) => $q->whereKey($user->id));
    }

    /**
     * Clients this user works on in the given role (the Lead: every active client).
     * Someone who is Admin on A and Moderator on B gets A as Admin and B as Moderator.
     */
    public function scopeAssignedTo(Builder $query, User $user, Role $role): Builder
    {
        if ($user->isLead()) {
            return $query->whereNull('archived_at');
        }

        return $query->whereNull('archived_at')
            ->whereHas('members', fn ($q) => $q->whereKey($user->id)->where('client_user.role', $role->value));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->isLead() || (! $this->isArchived() && $this->members()->whereKey($user->id)->exists());
    }

    public function initial(): string
    {
        return mb_substr(trim($this->name), 0, 1);
    }
}
