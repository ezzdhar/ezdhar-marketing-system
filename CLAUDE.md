# Ezdhar (ازدهار) — marketing creatives scheduling & approval system

Internal tool for one agency. Replaces a Google Sheet. Arabic, RTL, Cairo font, light mode only in v1.

## Working with the product owner
- Talk in Egyptian Arabic. The product owner (Yousef, also the Developer account `joo@ezdhar.com`) decides business rules; Kholoud is the Team Leader / account owner.
- **No screenshots unless he asks for them.** Describe UI changes in words.
- **Don't deploy small changes.** Keep committing on a working branch and pushing it to GitHub; deploy only when he asks for a big change, all at once.
- Flow: branch → build (`npm run build`) → `php artisan test` → push → open the PR with `gh api repos/ezzdhar/ezdhar-marketing-system/pulls` (GraphQL is blocked) → he merges → when he says "ارفع", deploy (see Deploy) and verify lightly (one file check + the site opens). Don't dump big outputs (whole file lists, logs) into the conversation.
- Pending work not deployed yet lives on branch `batch-next` (PR open on GitHub).

## Stack and hosting
- Laravel 12 + Livewire 3 + Tailwind 4 (Vite), MySQL in production, SQLite locally/tests.
- Hosted on **Hostinger Unlimited Web Hosting** (shared PHP 8.3, **no Node.js**) at `ezdhar.upgradecp.com` (subdomain of the company's `upgradecp.com`).
- Because the server has no Node, **`public/build` is committed**. Run `npm run build` before every commit that touches CSS/Blade classes.
- No queues/cron workers assumed. Anything "scheduled" (next month's slots, end-of-month warning) is computed lazily when someone opens the relevant page.
- `composer.json` pins `config.platform.php` to 8.3.0 to match the server.

## Roles (enum `App\Enums\Role`)
- Roles live in `user_roles`; an employee can hold **several** (`$user->roleList()`, `hasRole()`, `User::withRole()`; `role` = main role by priority). Clients are assigned **per role** (`client_user.role`: Content Creator on A, Moderator on B) — `Client::membersAs()`, `hasMember()`, `scopeAssignedTo($user, $role)`, `syncTeam()`. Navigation merges all roles; home = main role's.
- Taking a role away (employees page) needs the open work in it handed to someone with that role first (`EmployeeWorkload::reassign($from, $to, $by, $role)` + `removeRole()`); deactivating needs every role's work handed over.
- **Lead** (UI "Team Leader"; can be several — a Lead can create others, with a warning about full access; a role of its own, not combined). The **owner** (`users.is_owner`, Kholoud) can't be edited, deactivated or deleted by anyone, and only she manages other Leads (`User::canManage()`): manages employees, platforms, clients, plans; approves/rejects; can undo "published". All active Leads get the Lead's notifications (`Notifier::leads()`); history rows record which one acted. The last active Lead can't be deactivated or lose the role.
- **Admin** was removed (2026-11-19, migration `000090`): Admin-only accounts were deactivated. Contents now decide the days.
- **Moderator**: sees assigned clients, publishes approved creatives, confirms each client's social pages exist.
- **Designer** (UI "Designer" + specialty `graphic`/`video` from `App\Enums\Specialty`; only a title, same permissions): assigned to brands like the others; works only from `/designs`: a calendar of the contents the Lead gave them. No design without a content.
- **Developer**: stands alone like the Team Leader (not combined with other roles; `Role::standsAlone()`); sees only `/suggestions`: every employee's suggestions for the system.
- **Content Creator**: owns the brand's month on `/contents` (calendar): writes the post of each plan day and adds extra days; says graphic or video; own TOV per post and any number of reference links.
- No self-registration. Lead creates accounts with a temporary password; `must_change_password` forces a change on first login and after a reset. Anyone can change their own password from `/account`.
- Permissions are enforced server-side: route middleware (`role:`), plus `boot()` checks inside Livewire components (Livewire actions bypass route middleware). `active` and `password.changed` are registered as Livewire persistent middleware.

## Agreed business rules (do not change without the product owner)
- **Day flow**: Content Creator writes a content on a plan day (`contents.slot_id`) or an extra day (`slot_id` null, `date`) → `awaiting_approval` → Lead approves **and picks the Designer** of that type (`designer_id`), or `needs_edits` with a required reason → Designer uploads the design (`designs.content_id`, unique) → Lead reviews **content + design together** (edits → Designer) → on approval the day's creative is made automatically (`CreativeWorkflow::fromContent`, `creatives.content_id`) in `awaiting_approval` = the Lead's **final look** → approve → Moderators. At the final look the Lead can send it back with a reason to the writer **or** the Designer (`creatives.returned_to`); once their fix is approved the creative returns to the final look by itself. The Lead can also touch up the creative's fields.
- The Lead can **move/swap** a day's content (and its creative) to another plan day (swaps with what's there) or an extra day (`ContentWorkflow::move`; not once published; writer/Designer/Moderators told).
- The Lead's "manual" extra is a **request** (`status=requested`, `brief`, writer, optional Designer) that becomes the writer's task.
- Content stage for display: `Content::stage()` / `STAGES` (requested → … → published). Every change writes `content_events` / `design_events` / `creative_events`.
- Legacy creatives (no content, made by Admins) still show and the Lead can finish them.
- **Task queues** (`App\Services\TaskQueue`): every Content Creator, Designer and Moderator has one queue — `write:ID` (requested / sent-back contents), `design:ID` (contents given to them with no design or a design sent back), `publish:ID` (approved creatives of their clients), `task:ID` (standalone tasks). Order: anything sent back for edits first (automatically), then the Lead's order (`task_orders`, set with the arrows on `/users/{user}/tasks`), then by date. **Lock**: an employee can only act on the first item (`assertNext` in ContentWorkflow::update, DesignWorkflow::create/update, CreativeWorkflow::publish, TaskWorkflow::submit). Writing on empty plan days is not in the queue.
- **Standalone tasks** (`tasks`, `App\Services\TaskWorkflow`): Lead sends title + text (+ optional client, due date) to any employee → `open` → employee submits a note / link (`submitted`) → Lead closes (`done`) or sends it back with a reason (back to `open`, top of the queue). `/tasks`: employees see "تاسكاتي"; the Lead sees the team and what waits for review. Open tasks move with the employee's main role on handover.
- **Suggestions** (`suggestions`, `Livewire\Suggestions\Index`): anyone can send a suggestion (text + optional screenshot, on the private `local` disk, served by `SuggestionImageController` to the Developer and the sender only). Only Developers see them all; they set a status (new / seen / planned / done / declined) and can reply; the sender sees their own with the status and reply.
- Creative statuses: `draft` → `awaiting_approval` → `approved` → `published`; or `awaiting_approval` → `needs_edits` (reason **required**, server-side) → `awaiting_approval`.
- On final-look approval the creative goes **straight to the Moderator queue**.
- To confirm publishing, the Moderator must give the **link of the post on every one of the client's platforms** (`creative_posts`, validated server-side); "تم النشر" stays disabled until all are filled. The Lead sees the links on the creative and in its history.
- The Lead editing an approved creative sends it back to `awaiting_approval` and notifies the Moderators that it left their queue.
- Lead can undo "published"; logged in the creative's history. Published creatives cannot be edited or moved.
- Every transition writes a `creative_events` row (who, when, note).
- **Monthly plan**: each client has N creatives/month. Uses **calendar months**. Start date defaults to the 1st of next month; if a start date mid-month is chosen, all N are spread over the remaining days. Spread evenly, rounding to whole days; **max one plan post per day** (reject N > available days). One plan post per day, published on **all** of the client's platforms (no per-creative platform choice).
- Plan changes never affect the current month; they apply from the next month. 5 days before month end the Lead gets a reminder to change next month's plans, otherwise the plan repeats.
- **Extra creatives** (occasions/urgent ads) can be added on any day, even alongside a plan post; they don't count toward progress.
- Progress: headline number = **published / planned**; the bar also shows approved, awaiting and empty. Client status: New (no creatives), Complete (all planned published), Late (a past slot not published), Active (otherwise).
- "Late" and "at risk" (slot approaching and empty/unapproved) are computed, never stored.
- Design link is the creative itself → required before approval. The content's TOV is its own (not the client's default) and is copied to the creative.
- Platforms are managed by the Lead (10 seeded). Switching one off keeps it on its clients; deleting it removes it from every client (and its page link there). Clients pick a subset.
- Employees can be deleted only once deactivated (so their work was handed over). Their work and history stay; authorship becomes "حساب اتمسح". Archived clients can be deleted after typing the name.
- Social pages: per client × platform, the Moderator records the page link and marks it ready; when all are ready the Lead is notified (notification, not an approval).
- Deactivating an employee with open work is blocked until the work is reassigned (`App\Services\EmployeeWorkload`).
- Calendar week starts on Saturday. Timezone Africa/Cairo.

## Notifications (in-app only, polled)
content submitted / fixed → Leads · content requested → its writer (cancelled → writer) · content approved → writer + the chosen Designer · content needs edits (reason) → writer · Designer changed → new + old Designer · design uploaded / fixed → Leads · design needs edits (reason) → Designer · design approved → Designer + writer; creative ready for the final look → the other Leads · creative approved → client's Moderators + writer + Designer · sent back from the final look → writer or Designer · published → Leads + writer + Designer · edited after approval → Moderators · moved → writer, Designer (+ Moderators if approved) · publish undone → Moderators · work reassigned → new owner · client pages all ready → Lead · 5 days before month end → Lead · task sent → employee · task delivered → Leads · task closed / sent back → employee · Lead moves an item to the top → employee · suggestion sent → Developers · suggestion status / reply → its sender.

## Design
Figma tokens live in `resources/css/app.css` (`brand-*` green, `danger-*` red, `ink-*` grey, `cream`). Shared Blade components in `resources/views/components` (button, input with on-border label, select, badge, modal, empty-state, avatar, page-header). Icons: `blade-lucide-icons` (`<x-lucide-name />`). Inside a component tag, never put `@if` directives — wrap in an element instead (Blade won't compile it).

## Phases
1. ✅ Foundation: login, forced password change, roles, employees, platforms, layout.
2. ✅ Clients & plan: client CRUD/archive, members, platforms, slot generation, month-end reminder, social pages, notifications bell.
3. ✅ Creatives (Admin): calendar + list, form, drafts/submit, extras, edit after rejection, workload reassignment.
4. ✅ Approvals (Lead): approvals inbox, dashboard + tasks, notifications page, activity log.
5. ✅ Publishing (Moderator): today/late/published, copy caption, confirm publish, Lead undo.
5b. ✅ Designers: Designer role + specialty, Lead review.
6. ✅ Launch: deployed 2026-11-19; demo accounts button on the employees page for team trials.
7. ✅ Contents decide the days (no Admin): calendars for writer/Designer, final look, swaps, requests, references + TOV per content.
8. ✅ Task queues: each employee's queue in the Lead's order, locked to the first; standalone tasks. (How tasks look for employees is still to be decided by the product owner.)
9. ✅ Developer role + suggestions (deployed 2026-11-24).
10. In progress on `batch-next`: Developer badge shown in violet with a code icon on the employees page.

## Implementation notes
- Plans: `App\Services\PlanScheduler` (distribute, ensureMonth, changePlan). `client_plans` is versioned by `effective_month`; `start_day` only applies to the client's first month.
- Slots are generated lazily by `ensureMonth()` (idempotent, unique `client_id+date`). After a plan change, future-month slots without content/creative (`Slot::unused()`) are deleted and regenerated on next view.
- Calendars: `App\Services\MonthBoard` (forClient / forDesigner) + partials `livewire/partials/month-board*.blade.php` (components implement `openContent`, `emptySlot`, `addOnDay`) and `month-nav`.
- Date-only columns use the `App\Casts\PlainDate` cast (stores `Y-m-d`) and queries compare with `->toDateString()`; Laravel's `date` cast stores a time part and breaks SQLite equality.
- `App\Services\ClientProgress`: per-client month progress (`forClients` batches the queries).
- `App\Services\EmployeeWorkload` blocks deactivating the only Moderator of an active client, and hands over open contents (writer) and open designs + their contents (Designer).
- Notifications: `user_notifications` + `App\Services\Notifier` (dedupe key for one-off notices); header bell `Livewire\Layout\NotificationsBell` polls every 60s.
- Creatives (`/approvals`, Lead only, nav "الكرييتفز"): `Livewire\Approvals\Index` = the final look inbox (opens the next one after a decision). Approve / send back (to writer or Designer) lives in the `Livewire\Concerns\ReviewsCreatives` trait, also used by `CreativeForm`. Decisions pass `CreativeWorkflow::version()` and are refused if the creative changed meanwhile.
- Dashboard: `App\Services\LeadDashboard` computes totals, late/at-risk days (current month + the at-risk window, plan days and extras) and the task list. Nothing is stored.
- `/activity` (Lead) is the full `creative_events` log; `/notifications` lists all of a user's notifications.
- Publishing: `Livewire\Publishing\Index` (`/publishing`, Moderators) lists approved creatives of their clients in tabs today / late / upcoming, plus the latest published. Each opens with design, caption (copy), the client's pages, and a per-platform checklist that must be ticked before "تم النشر" (checklist is UI-only; one publish covers all platforms). `CreativeWorkflow::publish()` (client's Moderators only, approved only, version-checked) and `unpublish()` (Lead only, optional note, back to approved → Moderator queue, Moderators notified). UI shared via the `Livewire\Concerns\PublishesCreatives` trait, also used by `CreativeForm` (Moderator publishes / Lead undoes from the client page). Publishing ahead of the day is allowed (scheduled posts).
- Designs: `App\Services\DesignWorkflow` (create for a content / update / delete / approve / reject / sendBack, version-checked) and `Livewire\Designs\Index` (`/designs`: Lead review lists; Designer calendar + "عليك دلوقتي"). Changing an employee's role is refused while they have open work.
- Contents: `App\Services\ContentWorkflow` (create on a slot/extra day, update, delete, request, approve with Designer, reject, sendBack, assignDesigner, move) and `Livewire\Contents\Index` (`/contents`: Lead review lists; writer calendar + "مطلوب منك"). Client page (`Clients\Show`): Lead opens a day's content (item modal: move/swap, Designer, request cancel, open creative) and requests contents.
- Month-end reminder is raised lazily by the `remind.lead` middleware when the Lead opens a page; the clients list also shows a banner.

## Deploy (live since 2026-11-19; moved to a new plan 2026-12-02 with a fresh database)
- Hostinger plan **Unlimited Web Hosting** (order `1010478810`), its own account `u895006931`, datacenter Frankfurt (server `srv2147`). Website `ezdhar.upgradecp.com`. MySQL `u895006931_ezdhar` (user of the same name) on `127.0.0.1`.
- The old Premium plan (account `u223598824`) still hosts other client sites: touch nothing there.
- PHP 8.3, with `proc_open` removed from `disable_functions` (Composer needs it during deploy; the plan disables it by default). Keep that if PHP settings are ever reset.
- Files that aren't in the repo (`.env`) are uploaded with `hosting_files_generate-upload-url` + TUS via curl to `srv2147-files.hstgr.io` (`*.hstgr.io` is on the allowed network list since 2026-12-02).
- The repo is cloned straight into `public_html` (Hostinger Git, SSH deploy key on the repo, branch `main`). The root `.htaccess` sends every request into `public/`, so `.env`, `vendor`, `storage` are never served.
- `.env` lives only on the server (`public_html/.env`, template `.env.production.example`).
- Deploy = Hostinger "Deploy website Git repository" (pull + `composer install`). `post-install-cmd` runs `app:post-deploy`: config:clear → migrate → seed → cache/view clear → config + route cache. No shell access from Claude; the Hostinger API call often answers 500 while the deploy still finishes: check `bootstrap/cache/config.php` / `storage/logs`.
- Demo data: the Lead's "حسابات تجريبية" button on `/users` runs `app:demo` (one account per role, password `demo1234`, brands named "تجريبي — …", 2 standalone tasks) and removes it all in one click. Remove it after a trial.

## Commands
- `php artisan test` — feature tests (SQLite in-memory).
- `php artisan migrate --seed` — seeds the Lead (`kholoudmahmoud121@gmail.com`, temp password `12345678`, must change) and 10 platforms. Idempotent.
- `npm run build` — rebuild assets (commit `public/build`).
