<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\Specialty;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'roles',
        'specialty',
        'active',
        'must_change_password',
        'is_owner',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'specialty' => Specialty::class,
            'active' => 'boolean',
            'is_owner' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    // ---- Roles ---------------------------------------------------------------
    // Stored in user_roles. `role` (read) is the main role; assigning `role` or `roles`
    // (on create / fill) replaces the user's roles when the model is saved.

    /** @var list<Role>|null Roles to write after the next save. */
    private ?array $pendingRoles = null;

    /** @var list<Role>|null */
    private ?array $roleCache = null;

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->pendingRoles !== null) {
                $roles = $user->pendingRoles;
                $user->pendingRoles = null;
                $user->syncRoles($roles);
            }
        });
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    /** @return list<Role> sorted by priority */
    public function roleList(): array
    {
        if ($this->pendingRoles !== null) {
            return $this->pendingRoles;
        }
        if ($this->roleCache === null) {
            $rows = $this->relationLoaded('userRoles') ? $this->userRoles : ($this->exists ? $this->userRoles()->get() : collect());
            $roles = $rows->map(fn (UserRole $r) => $r->role)->all();
            usort($roles, fn (Role $a, Role $b) => $a->priority() <=> $b->priority());
            $this->roleCache = $roles;
        }

        return $this->roleCache;
    }

    /** @param  iterable<Role|string>  $roles */
    public function syncRoles(iterable $roles): void
    {
        $roles = self::normalizeRoles($roles);
        $this->userRoles()->whereNotIn('role', array_map(fn ($r) => $r->value, $roles))->delete();
        foreach ($roles as $role) {
            $this->userRoles()->firstOrCreate(['role' => $role->value]);
        }
        $this->roleCache = null;
        $this->unsetRelation('userRoles');
    }

    /** @return list<Role> */
    private static function normalizeRoles(iterable|Role|string|null $roles): array
    {
        $roles = $roles === null ? [] : (is_iterable($roles) ? $roles : [$roles]);
        $out = [];
        foreach ($roles as $role) {
            $role = $role instanceof Role ? $role : Role::from($role);
            $out[$role->value] = $role;
        }
        $out = array_values($out);
        usort($out, fn (Role $a, Role $b) => $a->priority() <=> $b->priority());

        return $out;
    }

    /** Main role (highest priority). */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->roleList()[0] ?? null,
            set: function ($value) {
                $this->pendingRoles = self::normalizeRoles($value);
                $this->roleCache = null;

                return [];
            },
        );
    }

    protected function roles(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->roleList(),
            set: function ($value) {
                $this->pendingRoles = self::normalizeRoles($value);
                $this->roleCache = null;

                return [];
            },
        );
    }

    public function hasRole(Role|string ...$roles): bool
    {
        foreach ($roles as $role) {
            $role = $role instanceof Role ? $role : Role::from($role);
            if (in_array($role, $this->roleList(), true)) {
                return true;
            }
        }

        return false;
    }

    public function isLead(): bool
    {
        return $this->hasRole(Role::Lead);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::Admin);
    }

    public function isModerator(): bool
    {
        return $this->hasRole(Role::Moderator);
    }

    public function isContentCreator(): bool
    {
        return $this->hasRole(Role::ContentCreator);
    }

    /** The account owner (the first Team Leader). */
    public function isOwner(): bool
    {
        return (bool) $this->is_owner;
    }

    /**
     * May this user manage (edit, reset password, deactivate, delete) $other from the employees
     * page? Nobody manages the owner or themselves there; only the owner manages other Team Leaders.
     */
    public function canManage(User $other): bool
    {
        if (! $this->isLead() || $other->is($this) || $other->isOwner()) {
            return false;
        }

        return ! $other->isLead() || $this->isOwner();
    }

    public function isDesigner(): bool
    {
        return $this->hasRole(Role::Designer);
    }

    /** Roles as shown under the name, with a Designer's specialty (e.g. "Admin · Designer (فيديو)"). */
    public function roleTitle(): string
    {
        return implode(' · ', array_map(
            fn (Role $r) => $r->label().($r === Role::Designer && $this->specialty ? ' ('.$this->specialty->label().')' : ''),
            $this->roleList(),
        )) ?: '—';
    }

    public function refresh()
    {
        $this->roleCache = null;

        return parent::refresh();
    }

    /** Two-letter initials for the avatar bubble (e.g. "خلود خالد" → "خخ", "Kholoud" → "Kh"). */
    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];

        if (count($parts) >= 2) {
            return Str::upper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
        }

        return Str::ucfirst(mb_substr($this->name, 0, 2));
    }

    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeWithRole(Builder $query, Role|string ...$roles): Builder
    {
        $values = array_map(fn ($r) => $r instanceof Role ? $r->value : $r, $roles);

        return $query->whereHas('userRoles', fn ($q) => $q->whereIn('role', $values));
    }

    /** Everyone the Lead manages on the employees page. */
    public function scopeEmployees(Builder $query): Builder
    {
        return $query;
    }
}
