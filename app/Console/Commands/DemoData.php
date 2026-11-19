<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use App\Services\PlanScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for trying the system with the team: 3 demo clients with a plan for this month,
 * one employee per role, creatives in every status and some designs. Everything is labelled
 * so it can be told apart and removed in one go:
 *   clients named "تجريبي — …", employees with @demo.ezdhar emails (password: demo1234).
 *
 *   php artisan app:demo            create (refused if demo data already exists)
 *   php artisan app:demo --remove   delete all demo clients and employees
 */
class DemoData extends Command
{
    public const PREFIX = 'تجريبي — ';

    public const DOMAIN = '@demo.ezdhar';

    public const PASSWORD = 'demo1234';

    protected $signature = 'app:demo {--remove : Delete the demo data instead} {--force : Allow on production}';

    protected $description = 'Create (or remove) labelled demo data for a team trial';

    public function handle(PlanScheduler $scheduler, CreativeWorkflow $creatives, DesignWorkflow $designs): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('This is production. Add --force if you really want demo data here.');

            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove() : $this->create($scheduler, $creatives, $designs);
    }

    private function remove(): int
    {
        DB::transaction(function () {
            $clients = Client::where('name', 'like', self::PREFIX.'%')->get();
            $clients->each->delete(); // slots, creatives, designs and their history cascade
            $users = User::where('email', 'like', '%'.self::DOMAIN)->get();
            foreach ($users as $user) {
                $user->appNotifications()->delete();
                $user->clients()->detach();
                $user->delete();
            }
            // Notices the demo raised for real accounts (the Lead) name a demo client.
            UserNotification::where('title', 'like', '%'.self::PREFIX.'%')->delete();
            $this->info("Removed {$clients->count()} demo clients and {$users->count()} demo employees.");
        });

        return self::SUCCESS;
    }

    private function create(PlanScheduler $scheduler, CreativeWorkflow $creatives, DesignWorkflow $designs): int
    {
        if (Client::where('name', 'like', self::PREFIX.'%')->exists()) {
            $this->error('Demo data already exists. Run with --remove first.');

            return self::FAILURE;
        }

        $lead = User::withRole(Role::Lead)->first();
        if (! $lead) {
            $this->error('Seed the Team Leader first: php artisan db:seed');

            return self::FAILURE;
        }
        if (Platform::count() === 0) {
            $this->call('db:seed', ['--force' => true]);
        }

        DB::transaction(function () use ($scheduler, $creatives, $designs, $lead) {
            $make = fn (string $name, string $email, Role $role, ?string $specialty = null) => User::create([
                'name' => $name, 'email' => $email.self::DOMAIN, 'password' => self::PASSWORD,
                'role' => $role, 'specialty' => $specialty, 'active' => true, 'must_change_password' => false,
            ]);
            $admin = $make('أدمن تجريبي', 'admin', Role::Admin);
            $mod = $make('مودريتور تجريبي', 'moderator', Role::Moderator);
            $graphic = $make('ديزاينر جرافيك تجريبي', 'graphic', Role::Designer, 'graphic');
            $video = $make('مونتير فيديو تجريبي', 'video', Role::Designer, 'video');
            $writer = $make('كونتنت كرييتور تجريبي', 'writer', Role::ContentCreator);

            $month = PlanScheduler::currentMonth();
            $today = PlanScheduler::today();
            $clients = [
                ['مطعم الشيف', 'مطاعم', 12],
                ['عيادة سمايل', 'طب الأسنان', 8],
                ['متجر أورجانيك', 'منتجات طبيعية', 15],
            ];

            foreach ($clients as $i => [$name, $field, $count]) {
                $client = Client::create([
                    'name' => self::PREFIX.$name, 'field' => $field, 'created_by' => $lead->id,
                    'default_tov' => 'ودود وبسيط، بالعامية المصرية.',
                    'brief_link' => 'https://drive.google.com/demo-brief',
                ]);
                $client->platforms()->sync(Platform::where('active', true)->orderBy('sort')->limit(2 + $i)->pluck('id'));
                $client->syncTeam(['admin' => [$admin->id], 'moderator' => [$mod->id], 'content_creator' => [$writer->id], 'designer' => [$graphic->id, $video->id]]);
                $scheduler->createInitialPlan($client, $count, $month, $lead);
                $scheduler->ensureMonth($client->fresh(), $month);

                // Creatives: published in the past, a mix around today, empty days later.
                $slots = Slot::where('client_id', $client->id)->where('month', $month->toDateString())->orderBy('date')->get();
                foreach ($slots as $k => $slot) {
                    $daysAway = $today->diffInDays($slot->date, false);
                    if ($daysAway > 7) {
                        continue; // left empty for the Admin to fill
                    }
                    $c = $creatives->create($client, $admin, [
                        'title' => 'بوست '.$slot->date->translatedFormat('j F'),
                        'design_link' => 'https://www.figma.com/demo',
                        'caption' => "عرض الأسبوع من {$name} 🌿\nاطلب دلوقتي.",
                        'tov' => $client->default_tov,
                    ], $slot);
                    if ($daysAway >= 5 && $k % 2) {
                        continue; // draft
                    }
                    $c = $creatives->submit($c, $admin);
                    if ($daysAway >= 3) {
                        continue; // awaiting approval
                    }
                    if ($k % 5 === 2) {
                        $creatives->reject($c, $lead, 'غيّر الصورة لصورة المنتج الجديد.');

                        continue;
                    }
                    $c = $creatives->approve($c, $lead);
                    if ($daysAway < 0 && $k % 4 !== 1) {
                        $creatives->publish($c, $mod, null, $client->platforms()->pluck('platforms.id')->mapWithKeys(fn ($id) => [$id => 'https://example.com/post/'.$c->id.'-'.$id])->all()); // a few past ones stay approved → late
                    }
                }

                // Content: one waiting for the Lead, one approved and waiting for a video.
                $contents = app(\App\Services\ContentWorkflow::class);
                $contents->create($client, $writer, ['title' => 'بوست العيد — '.$name, 'body' => "كل سنة وانتم طيبين 🎉\nعروض العيد من {$name}.", 'type' => 'graphic']);
                $contents->approve($contents->create($client, $writer, ['title' => 'ريل المنتج — '.$name, 'body' => 'تعرّف على منتجنا الجديد في 15 ثانية.', 'type' => 'video']), $lead);

                // Designs: one waiting, one approved and ready.
                $designs->create($client, $video, ['title' => 'ريل تعريفي — '.$name, 'link' => 'https://drive.google.com/demo-reel']);
                $ready = $designs->create($client, $graphic, ['title' => 'بوستر العرض — '.$name, 'link' => 'https://drive.google.com/demo-poster']);
                $designs->approve($ready, $lead);
            }
        });

        $this->info('Demo data created. Employees (password '.self::PASSWORD.'):');
        foreach (['admin', 'moderator', 'writer', 'graphic', 'video'] as $who) {
            $this->line('  '.$who.self::DOMAIN);
        }
        $this->line('Remove it with: php artisan app:demo --remove'.(app()->isProduction() ? ' --force' : ''));

        return self::SUCCESS;
    }
}
