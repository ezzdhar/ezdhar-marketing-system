<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/** Sidebar items per role, in the order shown in the Figma design. */
class Navigation
{
    /** @return list<array{label: string, route: string, icon: string}> */
    public static function for(User $user): array
    {
        return match ($user->role) {
            Role::Lead => [
                ['label' => 'الرئيسية', 'route' => 'dashboard', 'icon' => 'layout-grid'],
                ['label' => 'العملاء', 'route' => 'clients.index', 'icon' => 'users-round'],
                ['label' => 'الموافقات', 'route' => 'approvals.index', 'icon' => 'clipboard-check'],
                ['label' => 'الديزاينات', 'route' => 'designs.index', 'icon' => 'images'],
                ['label' => 'الموظفين', 'route' => 'users.index', 'icon' => 'user-cog'],
                ['label' => 'المنصات', 'route' => 'platforms.index', 'icon' => 'share-2'],
            ],
            Role::Admin => [
                ['label' => 'العملاء', 'route' => 'clients.index', 'icon' => 'users-round'],
                ['label' => 'الموافقات', 'route' => 'approvals.index', 'icon' => 'clipboard-check'],
                ['label' => 'الديزاينات', 'route' => 'designs.index', 'icon' => 'images'],
            ],
            Role::Designer => [
                ['label' => 'الديزاينات', 'route' => 'designs.index', 'icon' => 'images'],
            ],
            Role::Moderator => [
                ['label' => 'المنشورات', 'route' => 'publishing.index', 'icon' => 'clipboard-list'],
                ['label' => 'العملاء', 'route' => 'clients.index', 'icon' => 'users-round'],
            ],
        };
    }

    /** Where each role lands after logging in. */
    public static function homeRoute(User $user): string
    {
        return self::for($user)[0]['route'];
    }
}
