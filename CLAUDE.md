# Ezdhar (ازدهار) — marketing creatives scheduling & approval system

Internal tool for one agency. Replaces a Google Sheet. Arabic, RTL, Cairo font, light mode only in v1.

## Stack and hosting
- Laravel 12 + Livewire 3 + Tailwind 4 (Vite), MySQL in production, SQLite locally/tests.
- Hosted on **Hostinger Premium** shared hosting (PHP 8.3, SSH available, **no Node.js**) at `ezdhar.upgradecp.com` (subdomain of the company's `upgradecp.com`).
- Because the server has no Node, **`public/build` is committed**. Run `npm run build` before every commit that touches CSS/Blade classes.
- No queues/cron workers assumed. Anything "scheduled" (next month's slots, end-of-month warning) is computed lazily when someone opens the relevant page.
- `composer.json` pins `config.platform.php` to 8.3.0 to match the server.

## Roles (enum `App\Enums\Role`)
- Roles live in `user_roles`; an employee can hold **several** (`$user->roleList()`, `hasRole()`, `User::withRole()`; `role` = main role by priority). Clients are assigned **per role** (`client_user.role`: Admin on A, Moderator on B) — `Client::membersAs()`, `hasMember()`, `scopeAssignedTo($user, $role)`, `syncTeam()`. Navigation merges all roles; home = main role's.
- Taking a role away (employees page) needs the open work in it handed to someone with that role first (`EmployeeWorkload::reassign($from, $to, $by, $role)` + `removeRole()`); deactivating needs every role's work handed over.
- **Lead** (UI "Team Leader"; can be several — a Lead can create others, with a warning about full access; a role of its own, not combined). The **owner** (`users.is_owner`, Kholoud) can't be edited, deactivated or deleted by anyone, and only she manages other Leads (`User::canManage()`): manages employees, platforms, clients, plans; approves/rejects; can undo "published". All active Leads get the Lead's notifications (`Notifier::leads()`); history rows record which one acted. The last active Lead can't be deactivated or lose the role.
- **Admin**: creates creatives for assigned clients, submits for approval, fixes rejected ones.
- **Moderator**: sees assigned clients, publishes approved creatives, confirms each client's social pages exist.
- **Designer** (UI "Designer" + specialty `graphic`/`video` from `App\Enums\Specialty`; only a title, same permissions): assigned to brands like the others; works only from `/designs` (no clients pages, no calendar). Uploads design links for a brand, not for a day.
- **Content Creator**: writes the text of posts for assigned brands (`/contents` only) and says whether it needs a graphic or a video.
- No self-registration. Lead creates accounts with a temporary password; `must_change_password` forces a change on first login and after a reset. Anyone can change their own password from `/account`.
- Permissions are enforced server-side: route middleware (`role:`), plus `boot()` checks inside Livewire components (Livewire actions bypass route middleware). `active` and `password.changed` are registered as Livewire persistent middleware.

## Agreed business rules (do not change without the product owner)
- **Designs** (`designs` table): Designer uploads (title, link, notes; type = their specialty) → `awaiting_approval` → Lead approves, or `needs_edits` with a **required** reason → Designer fixes → `awaiting_approval`. Editable/deletable by its Designer only until approved. An approved design is used by **one** creative at most (`creatives.design_id`, unique); the Admin picks it in the creative form and chooses the day, then the creative goes through the normal creative approval. Releasing it (other link / draft deleted) makes it available again. Admins can always use their own design link instead. Every change writes a `design_events` row.
- **Content** (`contents` table): Content Creator writes (title, body, type graphic/video, notes) → `awaiting_approval` → Lead approves, or `needs_edits` with a **required** reason → writer fixes. Approved content goes to the brand's Designers **of that type only**; one takes it (`designer_id`, claim/unclaim), uploads the design for it (`designs.content_id`, unique), and the Lead reviews **content + design together**; edits at that stage go to the **Designer only**. Once approved, the Admin picks the design in the creative form: link and caption (the content's text) are filled in, the Admin chooses the day, and the creative goes through the normal approval. Every change writes a `content_events` row.
- Creative statuses: `draft` → `awaiting_approval` → `approved` → `published`; or `awaiting_approval` → `needs_edits` (reason **required**, server-side) → `awaiting_approval`.
- On approval the creative goes **straight to the Moderator queue** (no manual "send to publish" step).
- To confirm publishing, the Moderator must give the **link of the post on every one of the client's platforms** (`creative_posts`, validated server-side); "تم النشر" stays disabled until all are filled. The Lead sees the links on the creative and in its history.
- Editing an approved creative sends it back to `awaiting_approval` and notifies the Moderators that it left their queue.
- Lead can undo "published"; logged in the creative's history. Published creatives cannot be edited/deleted otherwise. Only drafts can be deleted.
- Every transition writes a `creative_events` row (who, when, note).
- **Monthly plan**: each client has N creatives/month. Uses **calendar months**. Start date defaults to the 1st of next month; if a start date mid-month is chosen, all N are spread over the remaining days. Spread evenly, rounding to whole days; **max one plan post per day** (reject N > available days). One plan post per day, published on **all** of the client's platforms (no per-creative platform choice).
- Plan changes never affect the current month; they apply from the next month. 5 days before month end the Lead gets a reminder to change next month's plans, otherwise the plan repeats.
- **Extra creatives** (occasions/urgent ads) can be added on any day, even alongside a plan post; they don't count toward progress.
- Progress: headline number = **published / planned**; the bar also shows approved, awaiting and empty. Client status: New (no creatives), Complete (all planned published), Late (a past slot not published), Active (otherwise).
- "Late" and "at risk" (slot approaching and empty/unapproved) are computed, never stored.
- Design link is the creative itself → required before submit. TOV has a default per client, editable per creative.
- Platforms are managed by the Lead (10 seeded). Switching one off keeps it on its clients; deleting it removes it from every client (and its page link there). Clients pick a subset.
- Employees can be deleted only once deactivated (so their work was handed over). Their work and history stay; authorship becomes "حساب اتمسح". Archived clients can be deleted after typing the name.
- Social pages: per client × platform, the Moderator records the page link and marks it ready; when all are ready the Lead is notified (notification, not an approval).
- Deactivating an employee with open work is blocked until the work is reassigned (`App\Services\EmployeeWorkload`).
- Calendar week starts on Saturday. Timezone Africa/Cairo.

## Notifications (in-app only, polled)
submitted / resubmitted → Lead · approved → client's Moderators + creating Admin · rejected (with reason) → creating Admin · published → creating Admin + Lead · edited after approval → Moderators (+ Lead, as a new submission) · work reassigned → new owner · client pages all ready → Lead · 5 days before month end → Lead · publish undone → client's Moderators · design uploaded / fixed → Lead · design approved → its Designer + brand's Admins · design needs edits (reason) → its Designer · design used in a creative → its Designer · content submitted / fixed → Lead · content approved → its writer + the brand's Designers of its type · content needs edits (reason) → its writer · design for a content approved → also the content's writer.

## Design
Figma tokens live in `resources/css/app.css` (`brand-*` green, `danger-*` red, `ink-*` grey, `cream`). Shared Blade components in `resources/views/components` (button, input with on-border label, select, badge, modal, empty-state, avatar, page-header). Icons: `blade-lucide-icons` (`<x-lucide-name />`). Inside a component tag, never put `@if` directives — wrap in an element instead (Blade won't compile it).

## Phases
1. ✅ Foundation: login, forced password change, roles, employees, platforms, layout.
2. ✅ Clients & plan: client CRUD/archive, members, platforms, slot generation, month-end reminder, social pages, notifications bell.
3. ✅ Creatives (Admin): calendar + list, form, drafts/submit, extras, edit after rejection, workload reassignment.
4. ✅ Approvals (Lead): approvals inbox, dashboard + tasks, notifications page, activity log.
5. ✅ Publishing (Moderator): today/late/published, copy caption, confirm publish, Lead undo.
5b. ✅ Designers: Designer role + specialty, designs bank, Lead review, Admin picks a design in the creative form.
6. Polish & launch: mobile pass, empty/error states, demo data, deploy, team trial.

## Implementation notes
- Plans: `App\Services\PlanScheduler` (distribute, ensureMonth, changePlan). `client_plans` is versioned by `effective_month`; `start_day` only applies to the client's first month.
- Slots are generated lazily by `ensureMonth()` (idempotent, unique `client_id+date`). After a plan change, future-month slots are deleted via `Slot::unused()` and regenerated on next view. **Phase 3 must narrow `Slot::scopeUnused()` to slots without creatives.**
- Date-only columns use the `App\Casts\PlainDate` cast (stores `Y-m-d`) and queries compare with `->toDateString()`; Laravel's `date` cast stores a time part and breaks SQLite equality.
- `App\Services\ClientProgress` returns zero creative counts until phase 3 wires creatives in.
- `App\Services\EmployeeWorkload` blocks deactivating the only Admin/Moderator of an active client; phase 3 adds unfinished creatives and a reassign action.
- Notifications: `user_notifications` + `App\Services\Notifier` (dedupe key for one-off notices); header bell `Livewire\Layout\NotificationsBell` polls every 60s.
- Approvals: `Livewire\Approvals\Index` (Lead inbox with review modal that auto-opens the next awaiting item; Admin sees their clients' needs-edits/awaiting/approved). Approve/reject UI lives in the `Livewire\Concerns\ReviewsCreatives` trait, also used by `CreativeForm` so the Lead can decide from the client page. Decisions pass `CreativeWorkflow::version()` (latest event id) and are refused if the Admin edited meanwhile. "Submitted" notifications link to `/approvals?creative=ID`.
- Dashboard: `App\Services\LeadDashboard` computes totals, late/at-risk days (current month + the at-risk window, plan days and extras) and the task list. Nothing is stored.
- `/activity` (Lead) is the full `creative_events` log; `/notifications` lists all of a user's notifications.
- Publishing: `Livewire\Publishing\Index` (`/publishing`, Moderators) lists approved creatives of their clients in tabs today / late / upcoming, plus the latest published. Each opens with design, caption (copy), the client's pages, and a per-platform checklist that must be ticked before "تم النشر" (checklist is UI-only; one publish covers all platforms). `CreativeWorkflow::publish()` (client's Moderators only, approved only, version-checked) and `unpublish()` (Lead only, optional note, back to approved → Moderator queue, Moderators notified). UI shared via the `Livewire\Concerns\PublishesCreatives` trait, also used by `CreativeForm` (Moderator publishes / Lead undoes from the client page). Publishing ahead of the day is allowed (scheduled posts).
- Designs: `App\Services\DesignWorkflow` (create/update/delete/approve/reject, version-checked like creatives) and `Livewire\Designs\Index` (`/designs`, Lead/Admin/Designer; tabs per role; Lead review modal opens the next waiting design). `CreativeWorkflow` accepts `design_id` in create/update (locks the design, copies its link, logs `used`/`released` on the design) and `availableDesigns()` feeds the picker in `CreativeForm`. `EmployeeWorkload`: a Designer's open designs (awaiting/needs edits) block deactivation and move with `reassign()`; being a brand's only Designer is not open work. Changing an employee's role is refused while they have open work.
- Contents: `App\Services\ContentWorkflow` (create/update/delete/approve/reject/claim/unclaim) and `Livewire\Contents\Index` (`/contents`, Lead + Content Creator). Designers get a "كونتنت مستنيك" tab on `/designs` (claim, upload the design for it via `DesignWorkflow::create(..., $content)`); the Lead's design review shows the content. `EmployeeWorkload` hands over a writer's open contents and a Designer's taken-but-not-designed contents.
- Month-end reminder is raised lazily by the `remind.lead` middleware when the Lead opens a page; the clients list also shows a banner.

## Deploy (live since 2026-11-19)
- Separate Hostinger website `ezdhar.upgradecp.com` (account `u223598824`, shared with other client sites: touch nothing outside it). MySQL `u223598824_ezdhar` on `127.0.0.1`.
- The repo is cloned straight into `public_html` (Hostinger Git, SSH deploy key on the repo, branch `main`). The root `.htaccess` sends every request into `public/`, so `.env`, `vendor`, `storage` are never served.
- `.env` lives only on the server (`public_html/.env`, template `.env.production.example`).
- Deploy = Hostinger "Deploy website Git repository" (pull + `composer install`). `post-install-cmd` runs `app:post-deploy`: config:clear → migrate → seed → cache/view clear → config + route cache. No shell access from Claude; the Hostinger API call often answers 500 while the deploy still finishes: check `bootstrap/cache/config.php` / `storage/logs`.
- `app:demo` needs a shell (`--force` on production); `app:demo --remove` deletes it.

## Commands
- `php artisan test` — feature tests (SQLite in-memory).
- `php artisan migrate --seed` — seeds the Lead (`kholoudmahmoud121@gmail.com`, temp password `12345678`, must change) and 10 platforms. Idempotent.
- `npm run build` — rebuild assets (commit `public/build`).
