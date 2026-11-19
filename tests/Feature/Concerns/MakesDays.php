<?php

namespace Tests\Feature\Concerns;

use App\Models\Client;
use App\Models\Content;
use App\Models\Creative;
use App\Models\Slot;
use App\Models\User;
use App\Services\ContentWorkflow;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use Carbon\CarbonImmutable;

/**
 * Builds a day's work the way the team does it: the writer's content → the Lead approves and
 * picks the Designer → the design → the Lead approves both → the creative's final look.
 */
trait MakesDays
{
    protected ?User $dayWriter = null;

    protected ?User $dayDesigner = null;

    /** A writer and a graphic Designer on $client (created once per test). */
    protected function dayTeam(Client $client): array
    {
        $this->dayWriter ??= User::factory()->create(['name' => 'كاتبة', 'roles' => ['content_creator']]);
        $this->dayDesigner ??= User::factory()->designer('graphic')->create(['name' => 'ديزاينر']);
        foreach (['content_creator' => $this->dayWriter, 'designer' => $this->dayDesigner] as $role => $user) {
            if (! $client->membersAs(\App\Enums\Role::from($role))->whereKey($user->id)->exists()) {
                $client->members()->attach($user->id, ['role' => $role]);
            }
        }

        return [$this->dayWriter, $this->dayDesigner];
    }

    /** The writer's content on a plan day ($slot) or an extra day ($date), waiting for the Lead. */
    protected function writeContent(Client $client, ?Slot $slot = null, ?string $date = null, array $data = []): Content
    {
        [$writer] = $this->dayTeam($client);

        return app(ContentWorkflow::class)->create($client, $writer, $data + [
            'title' => 'عرض الجمعة', 'body' => 'كابشن العرض', 'type' => 'graphic', 'tov' => 'حماسي',
        ], $slot, $date ? CarbonImmutable::parse($date) : null);
    }

    /** All the way to the final look: the creative is awaiting the Lead. */
    protected function finalLook(Client $client, ?Slot $slot = null, ?string $date = null, array $data = []): Creative
    {
        [, $designer] = $this->dayTeam($client);
        $lead = User::withRole('lead')->first();
        $content = app(ContentWorkflow::class)->approve($this->writeContent($client, $slot, $date, $data), $lead, $designer->id);
        $design = app(DesignWorkflow::class)->create($client, $designer, ['link' => 'https://figma.com/x'], $content);
        app(DesignWorkflow::class)->approve($design, $lead);

        return $content->fresh()->creative;
    }

    protected function approvedCreative(Client $client, ?Slot $slot = null, ?string $date = null, array $data = []): Creative
    {
        return app(CreativeWorkflow::class)->approve($this->finalLook($client, $slot, $date, $data), User::withRole('lead')->first());
    }
}
