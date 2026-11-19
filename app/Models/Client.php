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

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->members()->where('role', Role::Admin->value);
    }

    public function moderators(): BelongsToMany
    {
        return $this->members()->where('role', Role::Moderator->value);
    }

    public function designers(): BelongsToMany
    {
        return $this->members()->where('role', Role::Designer->value);
    }

    public function designs(): HasMany
    {
        return $this->hasMany(Design::class)->latest('id');
    }

    /** Designers assigned to this client may upload designs for it. */
    public function hasDesigner(User $user): bool
    {
        return $user->isDesigner() && $user->active && $this->members()->whereKey($user->id)->exists();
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
        return $user->isAdmin() && $user->active && $this->members()->whereKey($user->id)->exists();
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

    public function isVisibleTo(User $user): bool
    {
        return $user->isLead() || (! $this->isArchived() && $this->members()->whereKey($user->id)->exists());
    }

    public function initial(): string
    {
        return mb_substr(trim($this->name), 0, 1);
    }
}
