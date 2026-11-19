<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/** Sidebar items per role, in the order shown in the Figma design. */
class Navigation
{
    /**
     * Items of all the user's roles, main role first, without repeats.
     *
     * @return list<array{label: string, route: string, icon: string}>
     */
    public static function for(User $user): array
    {
        $items = [];
        foreach ($user->roleList() as $role) {
            foreach (self::forRole($role) as $item) {
                $items[$item['route']] ??= $item;
            }
        }

        return array_values($items);
    }

    /** @return list<array{label: string, route: string, icon: string}> */
    public static function forRole(Role $role): array
    {
        return match ($role) {
            Role::Lead => [
                ['label' => 'الرئيسية', 'route' => 'dashboard', 'icon' => 'layout-grid'],
                ['label' => 'العملاء', 'route' => 'clients.index', 'icon' => 'users-round'],
                ['label' => 'الموافقات', 'route' => 'approvals.index', 'icon' => 'clipboard-check'],
                ['label' => 'الكونتنت', 'route' => 'contents.index', 'icon' => 'notebook-pen'],
                ['label' => 'الديزاينات', 'route' => 'designs.index', 'icon' => 'images'],
                ['label' => 'الموظفين', 'route' => 'users.index', 'icon' => 'user-cog'],
                ['label' => 'المنصات', 'route' => 'platforms.index', 'icon' => 'share-2'],
            ],
            Role::Admin => [
                ['label' => 'العملاء', 'route' => 'clients.index', 'icon' => 'users-round'],
                ['label' => 'الموافقات', 'route' => 'approvals.index', 'icon' => 'clipboard-check'],
                ['label' => 'الديزاينات', 'route' => 'designs.index', 'icon' => 'images'],
            ],
            Role::ContentCreator => [
                ['label' => 'الكونتنت', 'route' => 'contents.index', 'icon' => 'notebook-pen'],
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
        return self::for($user)[0]['route'] ?? 'profile';
    }
}
