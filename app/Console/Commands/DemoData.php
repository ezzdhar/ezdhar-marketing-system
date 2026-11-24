<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Platform;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ContentWorkflow;
use App\Services\CreativeWorkflow;
use App\Services\DesignWorkflow;
use App\Services\PlanScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for trying the system with the team: 3 demo clients with a plan for this month,
 * one employee per role, and days in every stage (content, design, final look, published). Everything is labelled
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
            \App\Models\Task::whereIn('user_id', $users->pluck('id'))->delete();
            foreach ($users as $user) {
                UserNotification::where('url', 'like', '%/users/'.$user->id.'/tasks%')->delete();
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
            $mod = $make('مودريتور تجريبي', 'moderator', Role::Moderator);
            $graphic = $make('ديزاينر جرافيك تجريبي', 'graphic', Role::Designer, 'graphic');
            $video = $make('مونتير فيديو تجريبي', 'video', Role::Designer, 'video');
            $writer = $make('كونتنت كرييتور تجريبي', 'writer', Role::ContentCreator);
            $contents = app(ContentWorkflow::class);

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
                $client->syncTeam(['moderator' => [$mod->id], 'content_creator' => [$writer->id], 'designer' => [$graphic->id, $video->id]]);
                $scheduler->createInitialPlan($client, $count, $month, $lead);
                $scheduler->ensureMonth($client->fresh(), $month);

                // Days: published in the past, every stage around today, empty days later.
                $slots = Slot::where('client_id', $client->id)->where('month', $month->toDateString())->orderBy('date')->get();
                foreach ($slots as $k => $slot) {
                    $daysAway = $today->diffInDays($slot->date, false);
                    if ($daysAway > 7) {
                        continue; // left empty for the Content Creator
                    }
                    $type = $k % 3 === 2 ? 'video' : 'graphic';
                    $designer = $type === 'video' ? $video : $graphic;
                    $content = $contents->create($client, $writer, [
                        'title' => 'بوست '.$slot->date->translatedFormat('j F'),
                        'body' => "عرض الأسبوع من {$name} 🌿\nاطلب دلوقتي.",
                        'type' => $type,
                        'tov' => 'حماسي وقصير.',
                        'references' => ['https://www.behance.net/demo-ref'],
                    ], $slot);
                    if ($daysAway >= 6) {
                        continue; // waiting for the Lead
                    }
                    if ($k % 5 === 4) {
                        $contents->reject($content, $lead, 'اختصر الكابشن شوية.');

                        continue;
                    }
                    $content = $contents->approve($content, $lead, $designer->id);
                    if ($daysAway >= 4) {
                        continue; // with the Designer
                    }
                    $design = $designs->create($client, $designer, ['link' => 'https://www.figma.com/demo'], $content);
                    if ($daysAway >= 3) {
                        continue; // design waiting for the Lead
                    }
                    $designs->approve($design, $lead); // → the creative's final look
                    $creative = $content->fresh()->creative;
                    if ($daysAway >= 2) {
                        continue;
                    }
                    $creative = $creatives->approve($creative, $lead);
                    if ($daysAway < 0 && $k % 4 !== 1) {
                        app(\App\Services\TaskQueue::class)->move($mod, 'publish:'.$creative->id, 'top', $lead);
                        $creatives->publish($creative, $mod, null, $client->platforms()->pluck('platforms.id')->mapWithKeys(fn ($id) => [$id => 'https://example.com/post/'.$creative->id.'-'.$id])->all()); // a few past ones stay approved → late
                    }
                }

                // An extra day the writer added, and one the Lead asked for.
                $contents->create($client, $writer, ['title' => 'بوست مناسبة — '.$name, 'body' => "كل سنة وانتم طيبين 🎉\nعروض خاصة من {$name}.", 'type' => 'graphic'], null, $today->addDays(3));
                $contents->request($client, $lead, ['title' => 'إعلان عرض نهاية الشهر', 'brief' => 'إعلان قصير عن خصم 20% لآخر أسبوع في الشهر.', 'type' => 'video', 'writer_id' => $writer->id, 'designer_id' => $video->id], null, $today->addDays(5));
            }

            // Standalone tasks: one waiting for the writer, one the Designer delivered.
            $taskFlow = app(\App\Services\TaskWorkflow::class);
            $first = Client::where('name', 'like', self::PREFIX.'%')->orderBy('id')->first();
            $taskFlow->create($lead, ['user_id' => $writer->id, 'title' => 'خطة كونتنت رمضان', 'description' => "اكتب 10 أفكار بوستات لرمضان للبراندات اللي عليك.\nابعتهم في ملف واحد.", 'due_date' => $today->addDays(4)->toDateString()]);
            $brand = $taskFlow->create($lead, ['user_id' => $graphic->id, 'client_id' => $first?->id, 'title' => 'تجديد هوية '.($first?->name ?? 'العميل'), 'description' => 'لوجو جديد + باليتة ألوان + خطوط. 3 اقتراحات.']);
            app(\App\Services\TaskQueue::class)->move($graphic, 'task:'.$brand->id, 'top', $lead);
            $taskFlow->submit($brand, $graphic, 'دي التلات اقتراحات.', 'https://drive.google.com/demo-branding');
        });

        $this->info('Demo data created. Employees (password '.self::PASSWORD.'):');
        foreach (['moderator', 'writer', 'graphic', 'video'] as $who) {
            $this->line('  '.$who.self::DOMAIN);
        }
        $this->line('Remove it with: php artisan app:demo --remove'.(app()->isProduction() ? ' --force' : ''));

        return self::SUCCESS;
    }
}
