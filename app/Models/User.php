<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\Specialty;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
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
        'specialty',
        'active',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'specialty' => Specialty::class,
            'active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isLead(): bool
    {
        return $this->role === Role::Lead;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isModerator(): bool
    {
        return $this->role === Role::Moderator;
    }

    public function isDesigner(): bool
    {
        return $this->role === Role::Designer;
    }

    /** Role as shown under the name, with a Designer's specialty (e.g. "Designer · فيديو"). */
    public function roleTitle(): string
    {
        return $this->role->label().($this->isDesigner() && $this->specialty ? ' · '.$this->specialty->label() : '');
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

    public function scopeEmployees(Builder $query): Builder
    {
        return $query->where('role', '!=', Role::Lead->value);
    }
}
