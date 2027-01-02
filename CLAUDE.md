# CLAUDE.md — conventions for this project

Read this before changing anything. It encodes decisions that are easy to undo by
accident. Full reasoning lives in `PROJECT_PLAN.md`, `DATABASE_SCHEMA.md`,
`MIGRATION.md` and `SECURITY.md`.

---

## Hard rules — do not "improve" these

1. **Never store Ask Ustaz submissions.** No `ustaz_questions` / `inquiries` /
   `contact_messages` table, no retained queue payload, no logging of the question
   body. Validate → rate-limit → email → discard. Recipient from `USTAZ_EMAIL`.
   **This rule is about the PUBLIC, anonymous form only.** The authenticated
   student↔ustaz messaging feature (`conversations` / `messages`, `MessageService`)
   does store its threads — a conversation cannot exist otherwise — but it is a
   separate surface: logged-in, identified students only. Never route an Ask Ustaz
   submission into those tables, and never add a persistence path to the public form.
2. **Never send the answer key to the browser during a live official exam.**
   `quiz_options.is_correct` is in `#[Hidden]` for exactly this reason. Do not
   remove it, and do not add `is_correct`, `marks` or `explanation` to a payload
   that a student can fetch while their attempt is open.
3. **Never trust a client-supplied score, user id, roll, expiry or elapsed time.**
   Everything is derived server-side. `QuizScoringService` is the only thing that
   may write `calculated_score` / `final_score`.
4. **Never write `users.points_balance` outside `PointService`.**
5. **Never commit credentials.** `quiz-api.php` and `legacy/quiz-api.php` hold the
   compromised legacy pair and are gitignored. `legacy/quiz-api.reference.php` is
   the redacted, committable version.
6. **Never delete or fabricate legacy data.** Legacy attempts have no stored
   answers; show "detailed answers unavailable", never invent them. The ONE owner-requested
   exception is a super admin's typed-title "delete exam completely" (`QuizPurgeService`): it
   removes a quiz with all its attempts, refunds fees through `PointService`, and boards re-rank
   live. Never call it from code paths, imports or migrations. The SECOND owner-requested exception
   (2026-12-04) is a super admin's typed-roll "delete account permanently" on a student
   (`StudentPurgeService`, for test/demo or mistaken accounts): it removes the student with their attempts,
   own ledger rows and everything that cascades; their own audit rows keep their entry with the actor
   emptied. Staff accounts are refused. Same restriction — never from code paths, imports or migrations.
7. **Per-question marks stay hidden during a live official exam.** Legacy behaviour,
   deliberate — students must not be steered toward mega questions.
8. **Terminal attempt states are one-way.** `submitted` / `expired` / `voided` never
   transition. A late `submit()` on a still-in-progress attempt past its deadline is
   recorded as `expired` (with the authoritative deadline timestamps), never as an
   on-time submission. Only `finalise()` may make an attempt terminal.
9. **`saveAnswer` fails closed.** A foreign option id throws — it is never silently
   dropped or truncated. The live payload withholds question type and every question
   accepts multiple selections so answer cardinality is not revealed; server-side
   exact-set scoring remains authoritative. An empty selection clears the answer.
10. **`startOfficial` creates the attempt before debiting**, then debits with the
    attempt as the ledger reference. Never revert to updating a `point_transactions`
    row after the fact — the ledger is append-only.

---

## Quiz lifecycle & builder

- **Lifecycle** (`Quiz::isOpenAt`, `officialState`): `draft` is admin-only and never
  visible. `scheduled` and `published` are **both** window-governed — a quiz opens at
  `starts_at` and closes at `ends_at` with **no status mutation and no cron**. `archived`
  never allows a new official attempt but may offer practice when `practice_enabled`.
  Server clock is authoritative; times are Asia/Dhaka.
- **Scoring lock** (`Quiz::scoringLocked()` = has official attempts): once any official
  attempt exists, the builder freezes the answer key, marks, type and question set —
  add/edit/delete/duplicate of questions is refused with a Bengali message and
  corrections go through the (future) Regrade flow. Reordering stays allowed (it does
  not affect scores). Non-scoring metadata (title, description, schedule) stays editable.
- **Question types are explicit.** `single` requires exactly one correct option;
  `multiple` allows one or more. Never infer the type from the correct count — a
  multiple-choice question may intentionally have a single correct option.
- **Marks are canonical.** The legacy "Mega Question" is just `marks` (≥1); there is no
  separate mega engine. `Quiz::recalculateTotalMarks()` runs after every question change.
- Imported quizzes always land as `draft` for review before publishing.

## Quiz import (CSV / XLSX)

- Legacy workbook layout, 0-indexed: A(0) Question · B–M(1–12) Options · N(13) Correct
  Answer · O(14) Timer seconds · P(15) Password *(ignored)* · Q/R(16/17) Start date/time
  · S/T(18/19) End date/time · U(20) Exam Name → title · V(21) Leaderboard Password
  *(ignored)* · W(22) Mega Question → marks.
- **The config row is also the first question** — never skip it. Correct answers accept
  Latin and Bengali numerals (`1`, `১, ২`). `>1` correct ⇒ `multiple`.
- **Legacy password columns (P, V) are never imported or stored** — a non-blocking note
  is shown. **Google Sheets is never a runtime dependency**: admins download XLSX and
  import. Uploaded files are answer-key-sensitive → `ImportFileStore` (private, random
  name, TTL sweep, deleted on commit). The importer is fully transactional.
- Confirm **re-parses from the file** — question/answer data is never trusted from the
  posted preview. Course/lesson are suggested by `QuizCourseMatcher` (case-insensitive
  category prefix); a missing lesson links the course only and never fabricates a lesson.

## Slugs

Use `App\Support\Slug` (not `Str::slug`, which strips Bengali to nothing). It NFC-
normalises, lowercases Latin, preserves Bengali/Arabic letters + matras + numerals, and
`Slug::unique(...)` appends `-2`, `-3` on collision. Courses, Lessons and Quizzes use it.
Existing migrated slugs are never regenerated (slug is set on create only).

## Import files & credentials

- All import uploads go through `ImportFileStore` (`imports/{kind}/`, 60-min TTL).
- Student import issues a fresh temp password per account (**never the legacy sheet
  password**) and hands the admin a one-time `CredentialExport` CSV (private,
  download-once, 30-min TTL, gitignored, never logged).
- Cleanup: `imports:cleanup` (hourly via the scheduler) + opportunistic prune on preview.
  No long-running worker. cPanel needs the one `schedule:run` cron (see DEPLOYMENT.md).

## Local toolchain

Development moved to a Mac on 2026-11-28 (the old Windows/XAMPP workstation is no longer
available). Homebrew supplies everything: `php` is `php@8.4` (linked, matching production —
a newer `php` formula may also be installed as a Composer dependency; keep it unlinked),
`composer`, and MariaDB as a `brew services` background service. The DB user is
`masudalimi` (password only in the gitignored `.env`). Setup steps are in README.md.

| Task | Command |
|---|---|
| Run tests | `php artisan test` |
| One suite | `php artisan test --testsuite=Feature` |
| Rebuild db | `php artisan migrate:fresh --seed` |
| Composer | `composer ...` |
| Start MariaDB | `brew services start mariadb` |

Databases: `masudalimi` (dev), `masudalimi_test` (tests, configured in
`phpunit.xml`). Tests run on **MySQL, not sqlite** — the point ledger and attempt
creation depend on `lockForUpdate`, and the schema uses `ENUM` and `utf8mb4`.

Dev accounts (from `DevAccountsSeeder`, never runs in production) — exactly three, password
`password` for all: **`superadmin`** (super_admin), **`admin`** (admin), and student **roll `101`**
("ডেমো শিক্ষার্থী"). The old six demo students and the demo quizzes were deleted; real students and
results arrive through the legacy import (see MIGRATION.md). Test helpers `makeStudent()` /
`makeAdmin()` / `makeSuperAdmin()` live on the base `TestCase`.

Preview the app with `php artisan serve` (or the `masudalimi` launch config).

---

## Architecture

```
app/Models/            Eloquent models, thin
app/Services/Points/   PointService (the only writer of points_balance)
app/Services/Quiz/     QuizAttemptService, QuizScoringService
app/Services/Import/   BengaliText, LegacyCourseImporter, StudentImporter, StudentSpreadsheetParser
app/Services/Audit/    AuditLogger (redacts secrets from before/after snapshots)
app/Http/Controllers/  PublicController, Auth\*, Student\*, Admin\*
app/Http/Middleware/   EnsureRole (role:), EnsurePermission (perm:), EnsurePasswordChanged
app/Http/Requests/Admin/  Form Requests for every admin mutation
```

Controllers stay thin; business logic lives in services. Use Form Requests for
validation. Authorisation is layered: `role:` gates an area, `perm:` gates an action,
and `super_admin` bypasses `perm:` via `User::hasPermission()`.

## Web layer conventions

- **Blade + Alpine, no SPA.** UI components live in `resources/views/components/ui/*`
  (button, input, field, card, badge, alert, table, modal, …). Layouts in
  `components/layout/*` (base, guest, public, student, admin, app shell).
- **Design tokens** are semantic CSS custom properties in `resources/css/app.css`
  (`bg-surface`, `text-ink`, `border-line`, `text-brand`, …), re-pointed under `.dark`.
  Use the tokens, not raw palette values, so both themes stay consistent. Palette is
  "manuscript": ink `#1F2A26`, malachite `brand` `#0F6B4F`, `lapis` `#234E8C` (info), `gold`
  `#B98B2E` (**achievements only**; as text use `gold-ink`), paper `#F5F7F4`, cloud `#DCE3DE` —
  every text pairing measured ≥ 4.5:1 in both themes (values + ratios commented in app.css).
  Respect `prefers-reduced-motion` (already handled globally).
- **Tailwind v4 via Vite.** Never the CDN. `npm run build` compiles CSS/JS into
  `public/build`. Node is a build-time dependency only.
- **Kalpurush (the Bengali body font) is base64-inlined directly into the compiled
  `app-*.css`**, not served as its own file. The `@font-face` rule lives in
  `resources/css/app.css` as a plain `url('../fonts/kalpurush.woff2')`, and
  `vite.config.js`'s `build.assetsInlineLimit` force-inlines that one file regardless
  of Vite's normal 4 KiB threshold (Kalpurush isn't on Google/Bunny Fonts or
  Fontsource, so `resources/fonts/kalpurush.woff2` is checked into the repo — a subset of the original TTF to exactly the `unicode-range` its `@font-face` declares (Bengali + danda/ZWJ/dotted circle; Latin comes from the system stack), kept as `kalpurush.ttf` for regenerating it with `subset.mjs.txt`; 50 KB vs 315 KB. All layout features kept; TrueType hinting dropped on the owner's choice (2026-12-28) to halve the inlined CSS: identical on Mac/iOS/Android, which ignore hints, small text may differ slightly on Windows. Keep the subset and the `unicode-range` in step). This is
  deliberate and came after two other approaches genuinely failed in production use:
  this app has **no client-side routing**, so every sidebar click is a fresh full
  page load, and a self-hosted font served as its own file is always a *second*
  async request racing first paint. `font-display: swap` visibly painted a fallback
  face first on every navigation, not just the first. Switching to `display:
  'optional'` plus long-lived HTTP caching (`public/.htaccess`'s `/build/` rule)
  reduced but did not eliminate it — the browser still has to complete that second
  request before the font can apply, and a slow tick past `optional`'s block period
  makes the whole page fall back for good. Inlining the font into the *same*,
  already render-blocking stylesheet removes the second request entirely, which is
  the only way to make this deterministic rather than probabilistic. There is no
  separate `Vite::fonts()` call, `fonts-manifest.json`, or fallback face (`fontaine`
  was removed as a dependency) — plain `@vite(...)` is enough, because this is just a
  CSS asset now, not laravel-vite-plugin's dedicated fonts feature. Headings stay in Kalpurush (Tiro Bangla was
  tried and rejected by the owner). **`.font-arabic` uses Amiri subset to the bismillah glyphs only**
  (20 KB), inlined the same way (`vite.config.js` list). If `.font-arabic` is used for any new Arabic
  text, re-subset Amiri to include it (OFL licences in `resources/fonts/`).
- **Kalpurush's `@font-face` carries `size-adjust: 112%`.** Its own glyphs sit
  noticeably smaller within their em-box than the system Bengali fonts this site
  used to fall back to — measured via canvas pixel bounds at a large declared size,
  Kalpurush's cap/x-height came out ~10% shorter than Nirmala UI's at the identical
  `font-size`. Without this, every `text-*` utility across the whole site reads
  smaller than it was designed to. **Fix it here, in the one `@font-face` rule, not
  by hand-editing `text-xs`/`text-sm`/… classes across the 90+ view files that use
  them** — that was the first instinct when this was reported and would have been
  both enormous in scope and wrong, since the classes themselves were never the
  problem. (Kalpurush is also proportionally narrower than Nirmala — a real design
  difference, not something `size-adjust` can or should fully correct — but
  height/legibility, not stroke width, is what "the font looks small" is about.)
  If Kalpurush is ever swapped for a different file, re-measure and re-tune this
  value; don't assume it still applies.
- **English UI uses the platform's system font stack, not Kalpurush.** `html[lang='en']` re-points `--font-sans` to
  `-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', 'Noto Sans', Arial` (the stack flynode.io renders
  with — its Geist Sans is declared but never applied) and keeps `'kalpurush'` AFTER it, so Bengali content (always Bengali,
  even in the English UI) still falls through to Kalpurush. **Bengali UI (owner 2026-12-07): Kalpurush's `@font-face` has a `unicode-range` (Bengali + danda/ZWJ/dotted circle + Arabic), so Latin
  letters, digits and punctuation never come from Kalpurush — they fall through to the same system stack, so English reads the same in
  both interfaces.** Kalpurush stays first in the Bengali stack for Bengali glyphs and line metrics. No extra font download.
- **Sidebar = `x-layout.sidebar-nav`** (desktop sidebar and phone drawer both use it). Nav items carry a `group`;
  consecutive items of one group render as a section under a small coloured caption (iOS grouped-list style), and every
  row leads with a coloured icon tile like the iOS Settings app — tile colour per icon is the `$tiles` map in
  `nav-item.blade.php`, caption colour the `$sections`/`$tones` map in `sidebar-nav`.
- **Phone dock (Glass, owner 2026-12-07)**: tinted in the palette's deep `--panel` (`--panel-dark` in dark mode) with white labels via
  `.glass.dock-glass`, not plain white/near-black. Pages with a dock pad their bottom by `9rem + safe-area` (both designs' app.blade) so
  the last element (e.g. the next-class button) is never hidden under it.
- **Logout is inside a menu (owner 2026-12-23)**, never a bare header button: `x-layout.account-menu` (name + avatar, sm and up) and
  `x-layout.drawer-logout` (foot of the phone drawer). Both designs share these two files.
- **iOS look (2026-12-05)** lives in app.css: `.glass` (translucent blurred header / tab bar / sidebar), `.glass-panel`
  (near-opaque floating material for menus, dialogs, the drawer — a panel inside the header cannot blur, the header is its
  backdrop root), `.menu-panel` / `.menu-item` / `.menu-sep` + `menu-enter/leave/from/to` for EVERY pull-down menu, the
  `.segmented` control, `.press` tap feedback, and one global `select` rule (chevron + padding) so every `<select>` matches. **The opened list** (owner 2026-12-07 sample) is styled with the browser's `appearance: base-select` inside `@supports` (floating card 8px under the field, 40px rows, brand-tinted chosen row with a check) — Chrome/Edge/Android and Safari 27+; others keep their native list. Never replace selects with a JS dropdown for this.
  A menu inside an `overflow-hidden` box (tables) uses Alpine `popMenu` (app.js: fixed-positioned, flips up). Icons:
  `x-ui.icon` (SF-Symbols-like; an icon's main shape has class `ic-body`, filled softly under `.icon-fill`). Admin groups: academic, content, system; student
  groups: learning, progress, connect, account (each layout sorts its `$nav` by a `$groupOrder`; a new item needs a
  group or it lands in the top "main" block). The desktop sidebar collapses to an icon rail (`html.sidebar-collapsed`,
  toggled by the button at its foot or the `[` key, stored in localStorage `sidebar` and applied pre-paint in
  base.blade.php); rail CSS lives in app.css (`.nav-label`/`.nav-badge` hide, `.nav-rail-only`/`.nav-dot` show).
  Also: never put `@js(...)` inside an `<x-...>` tag's attributes — it silently breaks the Alpine expression
  (put `x-data` on a plain wrapping element instead).
- **Designs & colour palettes (owner decision 2026-12-05)** — super admin → "ডিজাইন ও রং" (`Admin\AppearanceController`,
  `role:super_admin`, audited `settings.appearance_updated`). `App\Services\Settings\Appearance` reads `ui_design`
  (`glass` default = the iOS look · `manuscript` = the original pre-iOS look) and TWO palettes chosen separately:
  `ui_palette` for the logged-in panels (`area="app"` on `x-layout.base`: the app shell and the live exam screen) and
  `ui_palette_public` for everything else (public pages, login/guest, public forms, error pages). Palettes: `malachite`
  default, `turquoise`, `sapphire`, `amethyst`, `indigo`, `ocean`, `olive`, `ruby`, `slate` (mahogany was removed by the owner — don't re-add it). **Presentation only — never branch a feature on them.**
  - A non-default design overrides ONLY chrome views from `resources/views/designs/{design}/…` (layout shell, sidebar,
    nav-item, bell, public header, button, icon, modal, toggles); the global `ApplyAppearance` middleware puts that folder
    in front of the view path. Pages are never copied. **A feature change in an overridden file must be made in BOTH
    copies** (`components/…` and `designs/manuscript/components/…`); `AppearanceTest` renders key pages in every design.
  - A new icon name must be added to both icon sets (Manuscript's is single-path `d` strings).
  - CSS keys off `<html data-design data-palette>` (set in base.blade.php): Glass geometry/phone bar under
    `html[data-design='glass']`, Manuscript's flat look for shared menu classes under `html[data-design='manuscript']`,
    palettes re-point only the brand family + `--panel`/`--glow` per theme (light and `html.dark[...]` blocks).
    A new palette needs both blocks, the `PALETTES` entry, and its pairings measured ≥ 4.5:1 like the others.
  - When the owner asks to change "the Glass design" or "the Manuscript design", change only that design's files/CSS.
- **Bengali glyphs overhang their box** (Kalpurush + size-adjust), so `.truncate` is overridden in app.css to
  `overflow: clip; overflow-clip-margin: .25em` — same ellipsis, no sliced first letter. Don't put it back to hidden.
  `line-clamp-*` and `.about-bio` must stay hidden, so the rule beside it widens them by .25em a side; a new box that cuts Bengali text needs one of the two.
  It also sets `min-width: 0` (clip, unlike hidden, does not let a flex child shrink). A grid holding truncated text needs `grid-cols-1` on phones.
- **The desktop sidebar keeps its scroll position** across page loads (`data-sidebar-scroll`, sessionStorage `sidebar-scroll`,
  restored by an inline script right after the nav so it never jumps; both designs' app layouts).
- **Site logo collection (owner 2026-12-10)**: super admin → ডিজাইন ও রং → ওয়েবসাইটের লোগো (top section) picks `ui_logo` from
  `Appearance::LOGOS` — `emblem` (default, the owner's calligraphic mihrab/pen/book) and `classic` (the original line drawing,
  `x-ui.logo-mark`, kept in the collection). Each logo's files live in `public/images/logos/{key}/` with fixed names: `mark.webp`
  (transparent, for pages; classic uses the inline SVG + `favicon.svg` instead), `icon-192/512`, `maskable-192/512`,
  `apple-touch-icon`, `badge-96`, `favicon-32/64.png`, `favicon.ico`, `mail.png`, `og.jpg`. Render the mark with `x-ui.site-logo`
  (or `x-ui.brand` for mark + name) and a file with `logo_asset('icon-192.png')` — never a hard-coded `/icons/...` path. The
  manifest is served by `ManifestController` (`/manifest.webmanifest`) so app icons follow the choice; `public/icons/*` and
  `favicon.ico` are only the defaults for the service worker and browsers that ask for `/favicon.ico`. **A new logo** = a new
  folder with the same file names (the emblem set was made from the owner's PNG: white background removed, trimmed, white tiles
  for icons) + an entry in `LOGOS` + both a light and dark check. Presentation only.
- **Never put `@disabled` / `@checked` / `@selected` directives inside an `<x-...>`
  component tag** — it generates a dangling `endif`. Use a bound attribute
  (`:disabled="$expr"`) instead. Plain HTML elements are fine.
- **Bengali digits for display**: use the `bn()` helper. It is **locale-aware** —
  Bengali digits in the Bengali UI, Latin digits in the English UI. Admin-authored
  resource labels may contain legacy `<br />` — render with `resource_label_html()`,
  which escapes everything and keeps only the break.
- Money/points/scores render right-aligned with `tabular-nums`.
- **Date / time picker (owner 2026-12-07)**: `resources/js/datepicker.js` enhances EVERY `<input type="date">` and
  `<input type="datetime-local">` site-wide into a Material-style dialog (brand header, round days, year list, clock dial
  for the time; `.dp-*` CSS in app.css, theme tokens only). The input becomes hidden and keeps its name + ISO value
  (`Y-m-d` / `Y-m-d\TH:i`); choosing fires a real `change`, so `onchange="this.form.submit()"` still works. Just write a
  normal date input — never add a second picker library. `required` hides the "clear" button; `min`/`max` are honoured.
- **Admin list page size (owner 2026-12-07)**: every paginated admin list uses `App\Support\PerPage::resolve($request)`
  (25/50/100/200, default 50) and renders `links('components.pagination-admin')` (page links + "per page" select). A
  `?per_page=` choice is saved on the staff member (`users.per_page`) and applies to all admin lists afterwards. The student panel's lists (lessons, points, leaderboards) use the same pair (owner 2026-12-07). A new
  list must use both.

## Interface rules from the 2026-12-23 review (owner)

- **Uploaded covers** (courses, books) go through `App\Services\Media\CoverImage` (WebP, at most 1600px wide, original kept only when it
  cannot be read or is not larger). The live
  server could not convert a cover (probably no GD), so `resources/js/image-shrink.js` does it in the browser first, on every
  `<input type="file" data-shrink>`; CoverImage is the second line. The migration `2026_12_23_000100` shrinks heavy course covers already uploaded; the originals stay on disk.
- **No code names on screen**: every audited action needs `audit.actions.*`, every permission `roles.permissions.*` (+ its group), in bn AND en —
  `InterfacePolishTest` fails otherwise. The code stays as the `title` tooltip.
- **Dates on pages: only `dt_label()` / `date_label()`** (mails, CSV and inputs keep their own formats). Never `format('d/m/Y')` in a view.
- **Red text is `text-danger`** (a token, readable in both themes), never `text-rose-500/600`; white-on-red badges are `bg-rose-600`.
- **Nothing under 12px** (`text-xs`), except the certificate / printed sheet and drawings.
- **`.tap`** on every text link or text button that stands alone (24px, 36px on touch screens); not on links inside a sentence.
- **Every field has a name**: `x-ui.field` with the same `name`, or an `aria-label`. A form repeated on one page passes `:for` / `:id` with a prefix.
- **Never nest a form**: a search box inside another form joins its own form with the `form="…"` attribute (see `admin/points/bulk`).
- **Admin course table (owner 2026-12-23)**: every column is centred, only the title is left-aligned; row actions are small outlined buttons
  (`.row-action`, the main one `.is-main`), never bare text.
- **Dark mode is for the screen only; paper is always light** with the official logo, by CSS alone: EVERY `.dark` rule (app.css and `<style>` in
  views) and the `dark:` variant sit in `@media not print` (a test checks it). Never switch the page's theme from a print script — the
  screen must not change when someone prints (owner).
- **Logo in dark mode**: `x-ui.brand` shows `mark-dark.webp` (green → `#34c08e`, gold untouched), made by `php scripts/logo-dark.php`; a new image
  logo needs one too. Avatars (`x-ui.avatar`) are white in dark mode.
- Admin tables on phones: status and actions go under the title (`admin/courses/_actions`, `admin/books/_actions`, `admin/lessons/_actions`), never off to the right.

### Design review round (owner 2026-12-24)

- **Bengali UI says পরীক্ষা, never কুইজ, and আর্কাইভ, never সংরক্ষণাগার / আর্কাইভকৃত.** Prefer the English word in Bengali letters where the literal
  translation is not in common use, but ask the owner before changing existing wording. Settled by the owner (2026-12-24): আপডেট, রিভিউ,
  রিগ্রেড, ড্রাফট, ইডিট (this spelling, not এডিট), সেভ, বাটন, বন্ধ (not নিষ্ক্রিয়), স্কলারশিপ, পেন্ডিং, ওয়েটিং লিস্ট, মেসেজ, সার্চ, রেজিস্ট্রেশন,
  লেটেস্ট ভার্সন, শেষ. Kept on purpose: সংযোগ বিচ্ছিন্ন, প্রাপক ইমেইল, বিদ্যমান, and a book's সংস্করণ. A test checks the wording.
- **One trail per page**: the header trail. Extra steps go in the layout's `:crumbs` prop, never an `x-ui.breadcrumbs` inside a panel page. On phones the
  layout shows the same trail above the page's title, also for `heading=false` pages.
- **Student amol page order**: verse → prayer times → date → checklist → ustaz's note → prayer reminder → figures. The reminder switch shows the
  real state (off and disabled while the browser blocks notifications); a blocked browser gets one small line, not a card.
- **Leaderboards**: the circle is for the rank only; the roll is written out ("রোল ৪৩") under the name.
- **A missing cover file** falls back to the drawn cover (`x-book.cover`, `x-course.cover`), never a broken image.
- Zakat's four Nisab cases have no radio-like circle; only the matching one is marked.

- **Student dashboard order**: welcome → "আজ" → notices, review, feedback, action items → app / notification / email cards → figures.
  Nothing goes between the welcome and "আজ" (only the one-time sign-up hello).
- **Right after an exam** (`student/exams/result`, owner 2026-12-30): coloured head with the score ring, or, while results wait, a countdown to
  `Quiz::resultsDueAt()` (the time staff set, else the exam's end), the one rule also shown in both lists; then two equal tinted tiles.
- **Pages change by themselves when the time comes (owner 2027-01-02)**: wrap the part in `x-ui.on-time` (`on-time.js`). At the next `nextChangeAt()` of the
  exams / live classes it shows, the page reads its own address again and puts only the parts of the same name in place, never a reload. Used on the exam list, result
  page, results, dashboard, homepage and every live class page. The name must be there before and after the change. `every` is for what has no set time. Never
  renew a part that holds a playing sound, a video or the comments (`LiveClass::nextStageChangeAt()`). `liveCountdown` only counts, it changes nothing.
- **Practice from the exam list**: a past exam's card has the practice button only when `Quiz::practiceAvailableAt()` and it has questions; a
  half-done practice shows "continue" instead, because starting again deletes it.
- **Email templates page**: preview and editor stay folded per template.

### Measured review round (owner 2026-12-24)

- **`resources/js/a11y.js`** does two things for every page: arrow keys / Home / End in any `role="tablist"`, and in the English UI it marks Bengali
  content `lang="bn"` for screen readers. Don't repeat either in a view.
- **`.qs-tile` colours**: white text needs 4.5:1 on BOTH ends of the gradient (a test checks it); the gloss stays in the icon's corner.
- **Homepage light pools are one background layer** (`.hero-aurora`), never blurred boxes again: boxes placed by percent or from the bottom moved while
  the page arrived (layout shift 0.87). `document.fonts.load()` right after `@vite` in base.blade.php has Kalpurush ready for the first paint; keep it.
- **Phone dock**: `scroll-padding-bottom` on `html[data-area='app']` keeps a keyboard-focused control above it.
- **Headings go h1 → h2 → h3** without a gap: a panel page's cards start at h2.
- **Someone else's details** (student form) carry `autocomplete="off"`; a person's own carry `name` / `email` / `tel`.

- **Error pages** (owner 2026-12-29): the button leads a signed-in person to their own dashboard, everyone else to the homepage. The `Route::fallback`
  at the end of `routes/web.php` is what opens the session for an address that matches nothing; keep it last.

### Phones first (owner 2026-12-29)

Most visitors use a phone. Every page was checked at 320 and 360px, in both languages, themes and designs; keep it that way.

- **Nothing pushes the page wider than the screen.** `body` breaks long links and emails (`overflow-wrap`); text beside an icon in a flex row also needs
  `min-w-0 wrap-anywhere`. A grid with only `sm:` / `lg:` columns gets one shrinkable column below them from app.css.
- **A person's name, a title or a question is shown whole on a phone** (it wraps); `truncate` only where the full text is one tap away. Badges and
  buttons go under it, not beside it.
- **Fields are 16px on touch screens** (one rule in app.css), or an iPhone zooms the page. A field styled in its own `<style>` needs the same.
- **Things to press**: `.tap` for links and text buttons, `.tap-title` for a title that is a link, `.row-action` for row actions. Placeholders are 2–4 words.
- **A list's search field is `x-ui.search-input`** (owner 2026-12-29): it has its own button and the keyboard's "search" key; without them a phone offers
  only "next" when a filter follows. A live filter inside a saving form stops Enter (`@keydown.enter.prevent`), or it would submit that form.
- A list opened from a button near the phone dock uses `popMenu`, so it lies over the dock and flips up when needed.
- **Homepage hero on a phone (owner 2026-12-29)**: no search field (the header has it); login (dashboard when signed in) and courses sit under Al-Quran and
  Al-Hadith in the same `.hero-cta-pair` size. From `sm` up it is the search field and the first two only.
  Colours: Quran gold, Hadith brand green (in dark mode the date card's bright green), login and courses the same white face (`.hero-cta-soft`), white in dark mode too (owner's choice).
- **Site search** = `x-ui.search-box` everywhere (hero, header pop-up `x-layout.public-search`, search page). The header button opens the field over the page,
  never a new page; outside tap / Escape closes it. Its dark colour is `--menu`, not the card's.
- Word by word (Quran): the Arabic line height and the gap keep the marks under the letters clear of the meaning; check 1:1 after changing them.

### Laptops and wide screens (owner 2026-12-29)

- **A page's own buttons (new, import, setup) go in `<x-slot:actions>`**, never in a row of their own above the list. Search and filters stay above the list.
- **A table whose last column is buttons**: `<x-ui.table :actions="true">` (or class `keep-actions`), so the buttons stay at the right edge when the table is
  wider than the page. On a small laptop drop a minor column (`max-xl:hidden`) and show its value under another one.
- **Two-column grids use `minmax(0,1fr)`**, never a bare `1fr`: one long word or link pushes a bare one wider than the page.
- **Forms start at the left under the title** (`max-w-3xl`, no `mx-auto`). A short card beside a long column gets `lg:self-start`.
- **Approve / reject** are as wide as their text from `sm` up, full width on phones.
- **Header trail**: the last step always shows; below `xl` area and group names that are not links are left out first, then long names shorten.
- **Public header, ticker and footer are as wide as the page under them** (`--page`: 72rem; `:wide="true"` on `x-layout.public` = 80rem, the Quran reader). Never
  give them a width of their own.
- Feedback list cards: open / close and results are buttons, the rest is in the "⋯" menu.

### Course order and course folders (owner 2027-01-02)

- **One order of courses everywhere**: paid first, then free, each in the order of the courses page. `Course::inOrder()` in a query, `->sortBy(fn ($c) => $c->place())`
  for loaded ones; never a bare `orderBy('sort_order')` or title for a course list. Every course `<select>` is `x-course.options` (headings "পেইড কোর্স" / "ফ্রি কোর্স"
  when both kinds are there); load `is_free` with the columns. `x-course.kind` is the small পেইড / ফ্রি mark.
- **Long lists lie in one folder per course** (`x-course.fold` + `CourseFolds::of()`), closed until pressed, so a course with many items (Seerat) does not bury the
  new ones: student exams, classes, results, practice; admin exams and classes. What is open, coming or waiting for its result (admin: also drafts) stays above the
  folders. A search, a chosen course or a sorted column shows the plain list. `fold.js` keeps opened folders open in the same tab.
- **Courses and classes are two student pages**: `/courses` = the course cards only (every course, with the student's state), `/classes` (`student.lessons.index`) = the
  classes, each with its own menu item. `/courses?course=…` in older mails and notifications redirects to `/classes`. A new link to a course's classes uses the latter.
- The payment ledger's course filter lists paid courses only. Admin results: course first, then that course's exams.

## Interface language (i18n)

- **The UI chrome is bilingual (bn/en); content is always Bengali.** Navigation,
  labels, buttons, both dashboards, auth, profile, exams, points, courses, and the
  **entire admin CRUD surface** (students, points, courses, lessons, quizzes +
  question builder, quiz import, audit log, shared components) are translated via
  `__('group.key')`, with files in `lang/bn/*.php` and `lang/en/*.php` (groups: `nav`,
  `ui`, `dashboard`, `auth`, `profile`, `exams`, `points`, `courses`, `admin`,
  `lessons`, `quizzes`, `students`, `audit`). Lesson titles, quiz questions/options,
  notices and other **content stay Bengali** regardless of locale — never localise
  content strings, only chrome (a course's actual name like "সীরাত" must keep showing
  even when the interface is set to English).
- Default locale is `bn` (`APP_LOCALE`). `SetLocale` middleware (web group) resolves the
  language per request: authenticated `users.locale` → session → app default. The
  `x-ui.locale-toggle` (in every layout header; the profile page deliberately does not repeat it) posts to
  `locale.update`, which saves to the user and the session.
- The site name **মাসউদ আলিমী** and the Arabic bismillah are never translated.
- **People's names follow the interface language** (owner decision 2026-12-04): `users.name` (Bengali, the record)
  and optional `name_en`; likewise `guardian_name` / `guardian_name_en`. Render `$user->display_name` /
  `guardian_display_name` (English in the English UI when filled, else Bengali) — never `->name` in a view; raw
  rows use `User::localisedName()` (leaderboards). Queries that load only some user columns must include
  `name_en`. Students change names (both languages) only through the profile change request.
- New user-facing chrome must use `__()` keys, not hardcoded strings. `admin.php` holds
  generic cross-entity CRUD vocabulary (order, slug, publish/unpublish, delete confirms,
  status badge, temp-password reveal); entity-specific copy lives in its own file.

## Auth

- One login screen. Identifier with `@` → any account's email (staff or student); else student roll (normalised).
  Credentials are verified before any account-status message, so a suspended notice
  never leaks account existence. Rate-limited per identifier+IP.
- Students authenticate by roll (Bengali or Latin digits) or by their email.
- `force_password_change` → `EnsurePasswordChanged` redirects every protected page to
  `password.change` until the student sets a new password.
- Admin-issued temp passwords are shown once (flash `temp_password`) for delivery,
  hashed immediately, never stored in plaintext or logged. A student "reset password" ALSO mails it to
  the student's own address when one is on file (`TemporaryPasswordMail`, owner decision 2026-12-04) —
  sent synchronously, never queued (a queued job would store the plaintext); a failed send keeps the reset
  and the banner tells the admin to share it by hand. That mail also carries a "set a new password" button
  (`password.reset.temp`, signed, 48 h, bound to the current password hash so it dies once the password changes). Reset also drops the
  student's DB sessions.
- **Student self sign-up** (owner decision 2026-12-04; `RegisterController`, `GoogleAuthController`,
  `StudentRegistrationService` = the only creator of self-signed-up accounts). Two ways in:
  - **Email**: Bengali + English name, guardian (father/husband) Bengali + English, email and phone are all
    required; the student sets their own password. Nothing is written to `users` until the 6-digit code
    mailed to the address is typed back (details wait in the session, password already hashed). An address
    that already has an account gets an "you already have an account" mail instead of a code and the visitor
    sees the identical "code sent" page — the form never reveals who is registered.
  - **Google** (Socialite, hidden until `GOOGLE_CLIENT_ID`/`SECRET` are set): a known `google_id` signs in; a
    STUDENT with that verified email is linked; a staff email is refused (staff use their password); a
    different Google account already linked is refused; anyone new completes names/guardian/phone.
  - The account is active at once with the next numeric roll (max numeric roll + 1; the unique index settles
    a race), `email_verified_at` set, `signup_method` = email|google and **`course_access = enrollment`**.
    Staff get a bell + an email to `admin_notify_emails`; the student a welcome mail with the roll.
  - Admins still create students by roll WITHOUT an email (admin form, import): those, and every account
    that existed before sign-up, have `signup_method = null` and `course_access = open`.
- **Reset mails carry a one-click link** (`password.reset.link`, signed, expires with the code): it opens the new-password
  form with the code already known (`EmailCodeService::peek()` checks it without using it up); the code is consumed only
  when the new password is saved, so mail scanners pre-opening the link do no harm. A dead link → "ask for a new code".
- **Mail look** lives in the published `resources/views/vendor/mail/html/*` (layout, theme `themes/default.css`, header with
  `public/images/mail/logo.png` — PNG because mail clients block SVG). Kalpurush comes from `public/fonts/kalpurush.woff2`
  via an `@font-face` in the layout; Gmail ignores web fonts and falls back to the reader's Bengali system font — that is
  expected, not a bug. Every mail view uses `<x-mail::message>`; keep new mails on it so they share the design.
  **Colour per kind (owner 2026-12-29)**: `App\Support\MailLook` gives each mail key a tone and an emoji sign; the view passes `:headline :tone :icon` to
  `x-mail::message`, which draws the coloured top. `look` comes from the Mailable's `with` (the theme writes out only that tone). The theme is a Blade view (`themes/default.blade.php`) built from `MailLook::TONES`. A new mail =
  an entry in `LOOKS`. White on every tone measures at least 5:1. **The greeting is only `x-mail::greeting`** ("আসসালামু আলাইকুম ওয়া রাহমাতুল্লাহ" + the
  name). **Mails are short**: one or two sentences, facts in the box, one line of small print; only the approval (the receipt) lists every detail.
- **One-time codes** (`email_codes`, `EmailCodeService` only writer): 6 digits, only the hash stored, 10-min
  expiry, 5 wrong tries kill it, a new code voids the previous one, one send per address per 60 s (a send that
  fails is removed so it does not start the wait), Bengali digits accepted, pruned daily.

---

## Seeders run on every deploy

`scripts/post-deploy.sh` runs `db:seed --force` on the LIVE site after each deploy. A seeder may fill an empty table or add what is new in
the release, but must never overwrite, re-publish or bring back anything staff can edit or delete (until 2026-12-24 `LegacyCourseSeeder` reset
42 classes each time). `AmolSeeder` alone still writes its catalogue every time, because it has no admin page. `DeployKeepsStaffEditsTest` guards this.

## Bengali text

**Always `BengaliText::normalise()` (NFC) before comparing or slugging.** Bengali
য় / ড় / ঢ় each have a precomposed form (U+09DF, U+09DC, U+09DD) and a decomposed
form (base + nukta U+09BC). They render identically and compare unequal.

This is not hypothetical: a test assertion in `LegacyCourseImportTest` failed
precisely because hand-typed `জানুয়ারি` used the decomposed form while the legacy
source used the precomposed one. NFC *decomposes* these codepoints (they carry
composition exclusions), so a normalised string can be longer. That is correct.

Bengali and Latin digits are interchangeable in user input — roll numbers,
passwords and answer keys all go through digit normalisation, because the legacy
site accepted both and students are used to typing `২৫`.

---

## Scoring rule

Reproduces the legacy behaviour exactly:

```
selected set == correct set  →  award question.marks
anything else                →  award 0
```

No partial credit. A partially-correct multi-answer question scores zero, as does
an unanswered one. `marks` is the "Mega Question" value from workbook column W.

**Regrade contract:** recompute `calculated_score`, leave `manual_adjustment`
alone, then `final_score = calculated_score + manual_adjustment`. An admin's
goodwill mark must survive an answer-key correction — there is a test for this.

---

## Points

- Ledger (`point_transactions`) is append-only. Correct mistakes with an opposing
  `adjustment` row; never update or delete.
- `users.points_balance` is a cache. Invariant:
  `points_balance == SUM(point_transactions.amount)`.
- Debit + attempt creation share one transaction with `lockForUpdate` on the user.
  A failure rolls back both — the student never loses a point to a half-created
  attempt.
- **Resuming never re-debits.** Guarded by `quiz_attempts.point_transaction_id`.
- Practice costs nothing and sets `counts_toward_cumulative = false`.
- **A paid course's fee covers its exams (owner 2026-12-25)**: a student enrolled in the exam's course (`course_user`, course not `is_free`) pays no
  points, for every exam, also ones added later. `Quiz::pointCostFor($user)` is the one rule (debit and exam list); never read `point_cost`
  directly to charge or show a student's cost. Free courses and exams without a course cost points as before.
  An exam that costs the student nothing says nothing about points on their page, only the start button (owner).

### Reward points (bonuses)

- **`RewardService` grants all bonuses, always through `PointService`** (`TYPE_BONUS`),
  never writing `points_balance` itself. Each award creates a `reward_grants` row in the
  SAME transaction as its ledger row — the row is the idempotency guard AND the source of
  the student "congratulations" screen. Its only mutable field is `seen_at`.
- **Idempotency is enforced by the DB**: `unique(user_id, quiz_id)` for quiz-achievement
  bonuses, `unique(user_id, course_id)` for course-topper bonuses (NULLs don't collide).
  Re-running an award (the every-5-min `rewards:award-quiz-bonuses` sweep, or the admin
  "Award toppers" button) never double-credits.
- **Quiz bonus** is awarded only once a quiz's results are released and the student's best
  official attempt meets the threshold (full marks, or the admin-set mark). **Course-topper
  bonus** reads `LeaderboardService::courseLeaderboard` (competition ranking) and pays the
  course's configured `position → points`. Bonuses affect the spendable balance only —
  never `final_score`, so leaderboards are unaffected.

---

## Timezone

`APP_TIMEZONE=Asia/Dhaka`. Stored UTC, displayed Dhaka. Sheet dates and times are
naive local values and are interpreted as Dhaka on import — getting this wrong
shifts every exam by six hours.

Hijri dates roll over at **Dhaka sunset**, not midnight, plus an admin-configurable
`hijri_offset_days` (−1/0/+1) in `settings`, because local moon sighting can differ
from any algorithmic calendar.

---

## Database conventions

- `utf8mb4_unicode_ci` everywhere. Never 3-byte `utf8`.
- Integers for anything score-like. No floats in scoring.
- Student-facing history uses `RESTRICT`, so exam records cannot be orphaned.
  Prefer `status = suspended|archived` over deletion.
- Explicit `#[Fillable]`; never `$guarded = []`.
- Migrations never touch the legacy `quiz_submissions` table.

---

## Status

`PROJECT_PLAN.md` §11 is the honest status list. Keep it truthful: do not mark
anything done that has not been run. If a feature is incomplete, say so there
rather than leaving a button that pretends to work.

Phases 1–9 and the Phase 10 migration/production-readiness tooling are built. Phase 10B inspected a
partial real quiz export and an 856-row legacy result SQL export in a local MySQL scratch database;
one archived quiz was staged as a draft and no historical result was imported. The current student
export, complete archived quiz sources, reviewed mapping, hosting inputs, and explicit production
access are still missing. Keep `CODEX_TAKEOVER_AUDIT.md` and `MIGRATION_RECONCILIATION.md` honest;
never turn staging evidence into a deployment claim.

**Legacy data loaded into the LOCAL dev database (2026-10-19, not production).** From the owner's
exports: 58 students (`Student Database.xlsx`), 33 archived quizzes `সীরাত-০৪`…`সীরাত-৩৬` (954 questions,
from `সীরাত পরীক্ষা.xlsx`) and 886 historical results (`masudalimi.sql`, real-roll rows only). Owner decisions,
all recorded here so they are not "fixed" by accident: **`সীরাত-০১/০২/০৩` were added on 2026-11-11** from the owner's
`সীরাত_পরীক্ষা_একত্রিত.xlsx` (10/25/25 questions, answer keys verified field-by-field) with their 113 real-roll legacy results
(39/41/33; same settings as ০৪–৩৬); in `সীরাত-০৩` six students had several rows — **the owner chose the FIRST entry** (8 later
rows dropped, listed in `results-import-report-01-03.md`). Production gets them from `seerat-01-03-production.sql` (guarded,
all-or-nothing, students matched by roll). **`সীরাত-০১/০২` follow the examiner's signed result sheets**
(`ফলাফল-০১.pdf`, `ফলাফল-০২.pdf`, 17-01-26 — owner: "the PDF order is final", only students with a roll shown):
every one of the 80 results was matched name-by-name and score-by-score; in ০২ খাদিজার আম্মু (roll 43) is
special consideration (last, unranked) and জিয়া (roll 23, 17) stays at the bottom where the sheet lists him; in ০১
roll 48 was 8 on the old site but 5 on the sheet → owner chose the sheet (a −3 audited adjustment, never an edit
of the legacy score). Production: `seerat-01-02-sheet-order-production.sql`, run AFTER deploying the migration.
**`সীরাত-০৩` follows its signed sheet too** (`Sirah-course-result-3.pdf`, 17-01-26): all 69 sheet rows match old-site rows 163–231 in
order and score (the two old rows উমর/ওমর ফারূক are not on the sheet and stay out). Owner decisions (2026-11-19): the old
"first entry per roll" rule misattributed rows where family members shared one roll — the sheet's names win, so the 13 the sheet
calls "মিসেস সজিব" moved from roll 16 to roll 27, roll 16 keeps its own 9, roll 33 (মিসেস আসিফ) gets 11, and the two
roll-less rows that clearly are existing students were attributed (সোহান → roll 54, 13; সাইফুল → roll 56, 6). The other 26
roll-less rows stay un-attributed **for now** (the owner will say later whether to create accounts for them — do not create any
unasked). Board order = sheet order (`sheet_position`), 37 results. Production: `seerat-03-sheet-production.sql`, run AFTER
`seerat-01-02-sheet-order-production.sql`.
**`সীরাত-মৌখিক` (oral exam, 2026-11-19)** is a **result-only exam**: `quizzes.manual_result = 1`, no questions, `total_marks` (100) set
by staff — `Quiz::recalculateTotalMarks()` and the integrity checks leave it alone; never "fix" its total from questions. Each result keeps
its parts in `quiz_attempts.score_breakdown` (এটিচিউড /20 + বই /80, shown on the result pages, never used for ranking) and its position on
the sheet (`sheet_position`, 1–29). It counts toward the course and overall totals like any quiz (`counts_toward_overall`), so the student
leaderboards add its 100 marks. The sheet carries no date: results are stamped 17-01-26 (like the other sheets). Sheet names are first
names only — matched to accounts by the owner's data (khadijar ammu → 43, "জিয়া" → 23 not the duplicate 44 — on 2026-12-05 the owner merged roll 23 INTO roll 44 (same person; 44 kept, 23 removed, `merge-roll-23-into-44-production.sql`), "আসিফ" → 32,
"সোহান" → 54). Production: `seerat-moukhik-production.sql`, run AFTER deploying the migration. `tafseer-1`, `halakah-1`, `jummah-1` are
not imported; the 225 blank-roll submissions are NOT attributed to anyone (the original `.sql` is the archive);
students keep their sheet password as the **initial** password via the opt-in
`legacy:students:import --use-sheet-passwords` (hashed, still `force_password_change`) — default stays fresh
random passwords; the legacy `created_at` values are **UTC** (`--source-timezone=UTC`); a recorded time of 0 =
hand-marked exam = stored as NULL (unknown, ranks after real times); the attempt denominator is the matched
quiz's real `total_marks` (mega questions make score > question-count); `সীরাত-২০`'s one blank key was set to
"১৩/১৪ দিন" by the owner; `সীরাত-২১`'s copied dates were cleared; `সীরাত-১০`'s sheet title typo ("১১") is ignored;
`সীরাত-২৫`'s stray header row is dropped; imported quizzes are archived with `counts_toward_overall = false`
until staff decide otherwise. Source files and reports lived in `D:\Work\Private\MasudAlimi LMS\` on the old Windows workstation
(outside the repo) and are not on the Mac; ask the owner for any file needed from there.
**Old-site reconciliation CLOSED (2026-12-02/03, live).** The old results table was re-checked against the site; rows typed
without a roll number were decided one by one by the owner (attributed, new accounts, or dropped), and every duplicate official
attempt was removed (audited). Nothing is pending. Final audit on a copy of live: 0 problems, 1158 official attempts, 71 students
ranked. **This repository is public, so names and per-person decisions are NOT written here** — they are in the gitignored
`database/dumps/legacy/reports/reconciliation-notes.md` on the owner's Mac; read it before touching any historical result.
Rules that still bind:
- **Never re-run the legacy importer**: it would re-add rows the owner had removed or dropped.
- **A score of zero is a real result** — import and show it (only negatives are rejected).
- Sheet exams (০১–০৩, মৌখিক) follow their signed sheets unless the owner says otherwise. In ০১–০৩ the sheet order equals the old
  submission order (`sheet_position` = old row id − 40 / − 94 / − 162), except where the owner replaced one ০৩ result, which moved
  rolls 22 and 19 down one position on purpose. On 2026-12-05 the owner added two hand-given ০৩ results (rolls 43 and 20) at positions 7 and 9, shifting the rest down (`seerat-03-add-43-20-production.sql`).
- A legacy fingerprint (`legacy_source_key`) has no name and uses the UTC form of the old timestamp (old Dhaka time − 6 h);
  colliding rows use `sha256(key|old#id)`.
- Live data changes are guarded, all-or-nothing SQL files (gitignored) imported with "Replace everything" UNCHECKED, after a backup.
- `scripts/import-live-dump.sh <dump.sql.gz>` replaces the LOCAL database with a copy of live (refuses unless local + `MAIL_MAILER=log`).
- Staff still need to reset passwords for the accounts created during this work (rolls 64–69, 73–81).

The **secure live OFFICIAL exam** IS built (Phase 7): start/resume, per-question
autosave, the authoritative server timer, expiry finalisation and a released-score
summary. `ExamAttemptController` only orchestrates — the point debit, one-way terminal
states, expiry and scoring stay in `QuizAttemptService` / `QuizScoringService`. The
browser never receives the answer key (`ExamAttemptPresenter` allow-lists the payload),
never holds score authority, and a save past the deadline is refused (409) and the
attempt finalised as EXPIRED. Expired-but-abandoned attempts are swept by
`attempts:finalize-expired` (every-minute schedule). The result page shows the score
only once `resultsReleasedAt()`. The live screen is built so Practice Mode can reuse it.

The **post-exam & practice ecosystem** IS built (Phase 8): student `/results` history +
detailed answer sheets, Practice Mode, per-quiz and overall leaderboards, and the admin
results/adjustment/regrade surface. Key rules, all centralised:

- **Ranking lives only in `LeaderboardService`** — never re-derive a rank in a controller
  or Blade. Per-quiz order: `final_score` desc, `time_taken` asc, then a deterministic
  unique tiebreak (`submitted_at`, `id`) for display only. Overall order: total obtained
  desc, percentage desc, then user id. **Competition ranking** (1,2,2,4): two students
  share a rank only when equal on every dimension *before* the deterministic tiebreak.
  Ranking is computed live from stored `final_score`, so an adjustment or regrade reorders
  boards immediately — there is nothing cached to invalidate.
- **Signed result sheets override the per-quiz order.** A hand-marked legacy exam whose attempts carry
  `quiz_attempts.sheet_position` (its position on the examiner's signed result PDF) is ordered by that
  position, ranked 1,2,3… with no shared ranks — the sheet already broke equal scores by submission serial,
  which the imported rows (all the same time) cannot. `special_consideration` = taken under the examiner's
  special consideration: real score shown and counted in totals, but **no rank and always listed last**
  (rank = null → "বিশেষ বিবেচনা" via `x-leaderboards.rank`). Set only by the result-sheet data patches; quizzes
  without positions keep competition ranking.
- **Eligibility everywhere:** official + terminal (`submitted`/`expired`) only; practice and
  `voided` never rank. **Best attempt per student** (`max_official_attempts > 1`).
- **Release/visibility gates are server-side and central.** A score, percentage, rank or
  answer sheet is exposed only when `Quiz::resultsReleasedAt($now)`; a per-quiz leaderboard
  needs `Quiz::leaderboardVisibleAt($now)` (released AND `leaderboard_visible`). Enforce in
  the controller with `abort_unless`/`abort(404)` — never rely on a hidden button.
- **Practice safety:** `Quiz::practiceAvailableAt($now)` = enabled, not draft, official
  window closed AND results released. Practice must never open while the key is still
  secret. Practice is **untimed** (`expires_at = null`; never reuse `ends_at`), free, unranked,
  repeatable, and reviewed immediately. Enforced on start in `PracticeController`.
- **Overall leaderboard** counts each student's best attempt per quiz where
  `quizzes.counts_toward_overall` AND the quiz's results are released. `counts_toward_overall`
  (quiz-level, admin-set) is orthogonal to the per-attempt `counts_toward_cumulative`
  (practice→0). "Possible" is summed from `total_marks_snapshot`.
- **Manual adjustment** goes through `ScoreAdjustmentService`: `final = calculated + manual`,
  validated to `0..total` (refused, not clamped), audited (`score_adjustments` + `result.adjusted`).
  `QuizScoringService::setManualAdjustment` is the only writer of `manual_adjustment`/`final_score`
  besides scoring.
- **Answer-key correction goes through `QuizRegradeService` only** (never by unlocking the
  question editor). It changes `is_correct`/`marks`/`type`/`explanation` — **never body text** —
  re-scores affected official attempts (preserving `manual_adjustment` and all terminal
  timestamps), recomputes `quiz.total_marks`, and records a `regrade_run` + per-attempt
  `regrade_entries` + `quiz.regraded` audit, all in one transaction. Preview never persists.
- **Historical snapshot:** none needed. Student selections are stored as immutable
  `quiz_answer_options.option_id` references and the builder scoring-lock freezes all
  question/option TEXT once official attempts exist, so an answer sheet always shows what the
  student actually saw while the *current* corrected key drives correctness.
- **`AttemptReviewPresenter`** is the reveal counterpart to `ExamAttemptPresenter` — only for
  terminal attempts the caller has already release-gated. Legacy attempts
  (`answer_details_available = false`) show "answers not preserved", never fabricated.

The **public knowledge platform** IS built (Phase 9): homepage, Blog/Fatwa CMS, notices, Ask
Ustaz, Zakat calculator and the calendar. Conventions, all centralised:

- **Settings go through `SettingService`** (typed, cached, default-backed) — never
  `Setting::where(...)` in a controller/Blade. `set()` ignores unknown keys and invalidates the
  cache. Decimals (rates/money) are returned as STRINGS for BCMath safety. Secrets (APP_KEY, DB creds,
  Google client secret) live in the environment only and are NEVER stored or shown here. **The one
  exception, by owner decision (2026-12-04): `mail_password`** (super admin → Email setup,
  `MailSettingController`) is a `secret`-type setting — encrypted with APP_KEY, write-only in the UI (blank
  keeps it), never in the audit log; a copy under another APP_KEY reads it as unset. `MailSettings::apply()`
  points the smtp mailer at the stored values at boot **unless the environment chose the log/array mailer**
  (laptop copies of live and tests must never send real mail). `admin_notify_emails` is where staff notices go.
- **Post content is HTML from the admin WYSIWYG editor**, reduced to a strict element/attribute
  allow-list by `App\Support\HtmlSanitizer::clean()` on save AND again on display (`Post::
  renderedBody()`) — so a body is safe no matter how it reached the database (editor, seeder,
  import, or a hand-made model in a test). No `<script>`, event handler, `<iframe>`, `javascript:`/
  `data:` link, or absolute CSS colour (it wouldn't adapt to the light/dark theme) survives. Never
  `{!! $post->body !!}` — always `{!! $post->renderedBody() !!}`. `App\Support\Markdown` exists but
  is unused dead code (no post content path calls it); do not resurrect it as the sanitization step
  — `HtmlSanitizer` is the one enforced contract. `Post::scopePublic()` (published AND
  `published_at <= now`) is the single public-visibility definition; a draft, archived or
  future-scheduled post is never public.
- **Ask Ustaz is email-only and NEVER persisted** (CLAUDE.md #1 still holds): validate → anti-spam
  (honeypot + min-fill-time + `throttle`) → `AskUstazQuestion` Mailable → `config('mail.ustaz_email')`
  → discard. A failed send returns a safe Bengali error and NEVER claims success; the question is
  never written to a table, an audit log, the session (only name/email/mobile/subject flash back),
  or the app log. There is no submission table — do not add one.
- **Zakat: `ZakatCalculatorService` is the authority** (BCMath decimal strings, never float money).
  Constants live there (Nisab 87.48 g = 7.5 ভরি gold / 612.36 g = 52.5 ভরি silver, 1 ভরি = 11.664 g = 16 আনা = 96 রতি,
  rate 0.025 — Hijri year only). The browser preview must mirror the same formula/constants. Financial inputs are NEVER
  persisted. **Model (owner 2026-12-09, after studying the detailed Bangladeshi calculators):** 20 itemised asset lines in
  `ASSET_GROUPS` (metals, cash/bank/savings, dues & deposits, business, partnerships & shares, other) minus 7 debt lines
  (`LIABILITY_KEYS`, only the part due within the coming year), capped at zero. **Advance Zakat** (`advance_paid`, owner 2026-12-21) is taken off the ZAKAT, not the wealth (it is not a debt); any surplus is shown as carrying to next year (`advance_left`). **Nisab = one of the ustaz's FOUR cases**
  (owner 2026-12-20, `NISAB_OPTIONS`, posted as `basis`): 1 `gold_only` → 7.5 ভরি gold; 2 `silver_only`, 3 `metal_mixed` (gold +
  silver, or gold/silver with cash or goods), 4 `cash_goods` → 52.5 ভরি silver. The case is ALWAYS the one matching the
  entered assets (`matchingOption`) — owner 2026-12-21: the four cases are shown with the matching one marked, but there is no
  radio/choice and the server ignores any posted `basis`. Options carry no numbers (owner).
  The admin `nisab_basis` setting is no longer used or shown. **The Zakat year is always Hijri, 2.5%** (owner 2026-12-20: the
  English-year 2.577% option was removed; never write "চান্দ্র" / "সৌর"). **Everything is valued at the SELLING price** (owner): BAJUS rate ×
  `zakat_sale_percent` (default 83 — old jewellery sells back ~17% under the rate; 100 = the BAJUS rate as is), applied to the
  weight helper AND the Nisab so a gold-only owner's test is exactly "7.5 ভরি or more". The page carries the "সতর্কবাণী"
  (Zakat is an amanah; wrong input is the user's responsibility; confirm with a scholar) in a RED card, like As-Sunnah's (owner
  2026-12-09) — keep it. The page's gold/silver coin artwork (`#zc-coin-gold` / `#zc-coin-silver`, in the view) and calculator badge
  are by owner request — another decorative exception to "gold = achievements only".
  **Print / PDF (owner 2026-12-09)** prints `public/_zakat_print` — an A4 statement teleported to `<body>` and shown ONLY in
  print media (button or Ctrl/⌘+P): green header with the 2:43 ayah and coin art, filled lines only, summary, payable box,
  the সতর্কবাণী, site name in the footer, plus an optional name typed beside the Print button (`printName`, no `name` attribute — never sent) and, left of the payable box, a blank "যাচাই ও স্বাক্ষর" box for the ustaz's signature and date. It reads the live Alpine state (nothing sent/stored); `fitSheet()` zooms the body to fill the page (short
  content grows up to 125%, very long shrinks to stay on one page) and the warning sits just above the footer. Paper colours are fixed hex, not theme tokens.
- **Admin → যাকাত (owner 2026-12-20, `Admin\ZakatSettingController`, `perm:settings.manage`)** is the one Zakat control panel:
  prices/karat/selling % (moved out of Settings), the print options — `zakat_print_name` (show the name field), `zakat_print_sign`
  (show the signature box), `zakat_sign_title` / `zakat_sign_label` (its wording, blank = default), the ustaz's signature image
  (`zakat_sign_image_on`; `ZakatSignature` is the only writer of `zakat_sign_image` — an upload on the uploads disk under `zakat/`,
  replace/reset deletes the old one, none = the bundled transparent `public/images/zakat/signature-default.png`, owner 2026-12-21) and a round
  date seal (`zakat_sign_seal`, `public/_zakat_seal`, stamped by the browser with the day it is printed — `sealAt`, set on `beforeprint`) — and the Zakat day status. In the
  print, the signature box and the payable box share one grid row (same height, aligned); without the box the payable box spans the
  row. The "nothing was stored" line was removed from the print by the owner; secondary print text is dark ink, not grey. The top info row (date · Zakat day · Nisab basis · prices) is four EQUAL cells with tinted heading strips (owner); its text does not grow with the zoom, so the Nisab cell stays within three lines; the Zakat day picked in the card is sent to the print by a `zakat-day` window event ("Hijri year" when none). The body's bottom padding is divided by the zoom so the warning never slides onto the footer.
- **Zakat prices come from BAJUS daily (owner 2026-12-08), `MetalPriceService` = only writer of `metal_prices_*`.**
  `zakat:sync-metal-prices` runs every 30 min but reads bajus.org/gold-price only when the latest 10:00 / 18:00 (Dhaka) slot
  has no good read yet, at most once an hour (`syncIfDue`, `metal_prices_attempted_at`; `--force` reads regardless). **Never go
  back to an exact-minute `twiceDaily()`** — on 2026-12-09 that single minute was missed and the calculator showed "Nisab not
  set" until staff pressed "update now". It parses the per-gram 22K/21K/18K/traditional gold + silver table, sanity-checks it
  (bounds, karat order, no ±40% jump) and writes `gold/silver_price_per_gram` from the karat chosen for the Nisab
  (`nisab_*_karat`, default 22K — the owner computes with 22K hallmarked). A failed read keeps the previous prices; 2 days
  without a good read → ONE super-admin bell. **Prices are stored per gram (as BAJUS publishes) but SHOWN and TYPED per ভরি**
  everywhere (owner 2026-12-09): `ZakatCalculatorService::perVori()` / `perGramFromVori()`. Settings → Zakat: on/off switch
  (off = staff type per-ভরি prices), karat choice, selling %, a real "update now" button. The calculator shows today's market
  and selling price per ভরি, a ভরি-আনা-রতি-গ্রাম weight helper with a karat choice, and the visitor's own price per METAL
  (`custom_gold_rate` / `custom_silver_rate` — a gold price must never become the silver Nisab). Money is shown with
  Bangladeshi grouping (১২,৩৪,৫৬৭.০০).
- **Zakat day & reminders (owner 2026-12-10, feature switch `zakat_reminders`).** A person picks the date their Zakat
  year began (the site's date picker); its HIJRI day/month (`CalendarService::hijriOfDate()`, offset applied, no sunset roll)
  is their Zakat day every Hijri year — the card and reminders show HIJRI dates only (owner 2026-12-20) (`nextHijriDate()`; a 30th falls on the 29th in a 29-day month). The picked date is today or earlier (never future), and is not itself a Zakat day: while the first Hijri year is running (`first_year`) the card says no Zakat is due yet (Ibn Majah 1792) and that advance Zakat is allowed (Abu Dawud 1624, Tirmidhi 678). `ZakatDayService` is
  the only writer of `zakat_days` (one per user: picked date, Hijri day/month, `remind_days` ⊂ [30,7,3,1,0], email on/off)
  and `zakat_day_sends` (unique per Zakat day + year's date + days-before = the once-only guard). The date picker opens on HIJRI months (`data-calendar="hijri"` + `data-hijri-offset` in datepicker.js, same arithmetic as CalendarService; Gregorian day small under each, a header button switches calendars; the value stays Gregorian `Y-m-d`). Card `public/_zakat_day`
  on the calculator (anyone: `zakat.day.info` JSON shows days left / since; a guest's date stays in their localStorage
  `zakat:day`, never sent to be stored) and on the student page `student.zakat-day`; signed-in users save it
  (`zakat.day.save` / `.destroy`). `zakat:send-day-reminders` runs hourly, sends only from 08:00 Dhaka: bell (+ push) and
  email. **No amount is ever stored** — the reminder only says Zakat is due on that day's wealth, with the calculator link.
- **Calendar: `CalendarService` owns all date logic.** Gregorian (Dhaka), the *revised Bangladesh*
  Bangla calendar (Pohela Boishakh = 14 April; Choitro is 31 days when Feb of the epoch-year+1 is
  leap — NOT the West Bengal system), and the *tabular Islamic (civil)* Hijri calendar. The Hijri
  day rolls over at **local sunset** (`date_sun_info`, configured Dhaka lat/lng — never a hard-coded
  18:00), then `hijri_offset_days` (−1/0/+1) is applied. Both the sunset roll and the offset are
  added to the Julian Day Number and converted ONCE, so month/year boundaries can never become
  invalid. Freeze time in tests; never hard-code a day integer.
- **Notices** are window-governed by server time (`Notice::scopeActiveAt`), no cron. `scopeForAudience`
  matches the audience plus `all`. Homepage shows public/all; student dashboard shows students/all.
- **SEO/indexing:** the public `x-layout.base` accepts `description`/`canonical`/`ogImage`; the
  authenticated `x-layout.app` sets `:noindex`. `robots.txt` + `sitemap.xml` are dynamic
  (`SitemapController`) and the sitemap lists only `Post::scopePublic()` rows.

## Al-Quran reader (owner decision 2026-12-07)

Public `/quran` (surah + juz list) and `/quran/{1..114}` (`QuranController`, views `quran/*`, logic `resources/js/quran.js`).
Layout modelled on quran.com (surah sidebar/drawer, sticky toolbar with juz/page, verse-by-verse vs Arabic-only reading,
tajweed colour legend dropdown, settings drawer, bottom player) in the site's own design.

- **Nothing is stored or proxied.** The BROWSER fetches text (`quran-tajweed` edition), translations (`bn.bengali`,
  `bn.hoque`, `en.sahih`) and verse-by-verse audio (`ar.*`, files on cdn.islamic.network) straight from Al Quran Cloud
  (`api.alquran.cloud/v1`, free, no key, CORS open). The server only knows the Bengali surah names (`QuranMeta`). Do not add a
  server-side fetch, cache table or copied audio — the owner asked for no storage. Readers' preferences live in their own localStorage only;
  the surah list is fixed data bundled with the site (`quran-meta.js`, see below).
- Al Quran Cloud terms: free; streaming/embedding allowed for personal and educational use; credit the source, translators by
  name and reciters — the reader's footer line does this (`quran.source`). Quran.com's own API was rejected for the text (keys, 7-day
  Content-Sync rule for websites); it is used only for word by word (below).
- Tajweed markup `[code[text]` / `[code:id[text]` is turned into `.tj-{code}` spans after HTML-escaping; colours are CSS vars
  (`--tj-*`, lighter set under `.dark`). The tajweed edition omits the bismillah from each first ayah; the page shows it
  separately (not for 1 and 9).
- The surah/juz number badge on `/quran` is the rosette without its inner flourishes (`#am-rosette-plain` in
  `quran/_marks`): gold and green lobes, cream centre, the number alone in dark green (100–114 one step smaller so Latin
  digits fit too). Gold here and in the verse markers is by the owner's explicit request (2026-12-07) — the decorative
  exception to "gold = achievements only".
- Also gold in DARK mode only: the big Arabic headings (`.quran-gold`, quran.com-style, owner 2026-12-07).
- Makki/Madani carry a Kaaba / Masjid an-Nabawi icon (`#ic-kaaba`, `#ic-madina` in `quran/_symbols`, shared by both pages).
- Sidebar tabs: সূরা · আয়াত (surah list + verse numbers, jumps in place or to `?startingVerse=`) · পারা · পৃষ্ঠা (the 604
  mushaf pages). The surah list, juz and page starts are fixed data shipped in `resources/js/quran-meta.js` + `resources/data/surahs.json` (generated once
  from Al Quran Cloud `/surah` + `/meta`, names/counts only, no text) so the list shows instantly with no API call (2026-12-20).
- **Usage statistics (owner 2026-12-07)** — the ONE thing the Quran pages store, and only counters: `trackUsage()` in
  quran.js counts seconds the page is visible (read) and the recitation plays (listen) and POSTs the deltas to
  `quran.usage` every 30 s and on leaving (sendBeacon, throttle 12/min, ≤90 s per beat). `QuranUsageService` (only writer)
  upserts `quran_visitor_days` (date + a random browser id `quran:vid` + user_id when signed in; no IP) and
  `quran_surah_days`. Admin → কুরআন পরিসংখ্যান (`admin.quran-stats.index`, any admin) shows totals, daily charts, top
  surahs and the signed-in people who spent most time (guests never named). **Staff accounts' reading time is
  not counted (owner 2026-12-08) — only their listening;** a staff visit with no listening adds nothing, for presets or any from–to; the admin
  dashboard has a 7-day card. Never store Quran text/audio here.
- "Continue reading" = `quran:last` in the reader's localStorage (`{s, a, at}`, saved from the visible/playing verse),
  shown as a card on `/quran`. No account or server state; a reading goal was deliberately left out (owner).
- **Views (owner 2026-12-07):** verse by verse shows Arabic + meaning / Arabic only / meaning only (`prefs.verseShow`);
  reading mode shows Arabic or the continuous meaning (`prefs.readShow`). The switch is `quran/_mode_toggle`: the mode in
  use opens in place into its choices — [আরবি ও অর্থ | শুধু আরবি | শুধু অর্থ | পড়ার মোড] or [আয়াত ধরে | আরবি | অর্থ] — no separate
  row anywhere. Every surah OPENS verse by verse (`loadPrefs` forces `mode`). The sidebar opens on সূরা; only a jump made from
  the sidebar itself (`goTo`) hands its tab to the next page, once (sessionStorage `quran:listTab`, removed on read).
  Reading Arabic is split into the 604-page Madinah mushaf pages (each verse's `page` from the API) with the page number
  under each — line breaks are the browser's; exact printed lines would need KFGQPC per-page fonts.
- Bismillah (not 1 / 9) = the U+FDFD sign in Scheherazade New between gold ornaments, meaning below (`quran.bismillah_meaning`).
- **Copy / share (owner 2026-12-08):** "copy" puts the verse, translation, reference AND the verse link on the clipboard.
  Short verse link `/quran/{surah}/{ayah}` (`quran.verse`, same page, starts at the verse; `?startingVerse=` still works for
  old links). "Share" opens `quran/_share` (quran.com-style): hadith, link + copy, Facebook/X/WhatsApp/Telegram share URLs, and the verse
  as an image (square 1080² post or 1080×1920 story) drawn on a canvas by `resources/js/quran-card.js` — download, copy, or
  the phone's own share sheet. Drawn in the browser; nothing is sent or stored. No translator line (owner). Downloads are named `surah-al-fatihah-1-3.png`
  (`SURAH_SLUGS` in quran.js); the logo is drawn colour-swapped (white tile, green mosque) so it shows on the green. Text
  keeps a readable minimum; a long verse makes the post taller (up to 1920) instead; only 2:282-size verses go below it.
- Verse numbers are centred on their measured ink (`--digit-shift`, from Scheherazade New 700 pixels) — re-measure if the
  digit font changes. Share links use the absolute `route()` URL as is (never prefix `location.origin`).
- **Word by word (owner 2026-12-25, feature switch `quran_words`)** = Quran.com's data: each word's meaning (বাংলা / English),
  transliteration and recitation (tap a word; `audio.qurancdn.com/wbw/`). Quran Foundation's official Content API needs an OAuth2
  client-credentials key the browser may never hold, so — the ONE exception to "nothing proxied" — `QuranWordsService` (keys: super admin →
  ডেভেলপার সেটিংস → Quran.com API, secret encrypted and write-only, saved only after a token is obtained) fetches a surah's words for
  `quran.words` and passes them straight on: nothing stored but the access token, browser cache a day (their terms: ≤ 1 week, no
  offering the data to others). Without keys, or when that fails, the browser asks the OLD open `api.quran.com/api/v4` itself
  (`LEGACY_WORDS` in quran.js), deprecated by Quran Foundation on 2026-12-01 with no shut-down date yet. **Owner: when they switch it
  off, remove `LEGACY_WORDS` and its fallback on the owner's word; only the official path stays.** `compactWords()` (JS) and
  `QuranWordsService::compact()` build the same `{k, w:[{u,i,j,m,t}]}` shape — change both together. Quran.com's tajweed rule names
  map to our `.tj-*` letters in `QC_TJ`. Shown only in the verse-by-verse view; the source line credits Quran.com.
- **Scripts:** Uthmani and Tajweed come from Al Quran Cloud's `quran-tajweed` (colours on/off); **IndoPak** from the
  public-domain fawazahmed0/quran-api on jsDelivr (`ara-quranindopak`, a copy of the King Fahd Complex Nastaleeq text),
  fetched in the browser like everything else and drawn in Scheherazade New (`.quran-indopak`). If that source fails the
  reader falls back to Uthmani.
- **Verse-end marker** = the Amiri Quran ayah ornament (U+06DD) in gold over a green oval, number in cream (`medal()` in quran.js, `.ayah-mark` CSS; owner chose this over a drawn medallion).
- **Marker design** is a super-admin choice too: ডিজাইন ও রং → আয়াতের শেষ চিহ্ন (`quran_ayah_mark`: classic default |
  medallion | rosette | ring | square | cartouche | cloud, the owner's models). Drawn designs are SVG symbols in `quran/_marks`;
  **every design must fit the widest 3-digit verse number (٢٠٣ — Amiri digits are .585em each) at a large size**: each
  `.am-*` sets its box (--mw/--mh) and digit sizes (--mf, --mf3) for that; check a new design with ٢٠٣ before adding it.
  Verse numbers are **bold** — Scheherazade New 700 (loaded with the Quran fonts; Amiri Quran has no bold). The rosette's
  cream centre holds only the number (owner: no flourishes inside).
  `medal()` in quran.js and `quran/_mark.blade.php` build the same markup — change both together.
- **Heading colour** is a super-admin choice: ডিজাইন ও রং → কুরআন পাতার রং (`quran_accent`: gold_dark default | gold | green),
  applied as `.quran-accent-*` on the page root. Presentation only.
- **Arabic fonts are our own files** (2026-12-28, was a render-blocking Google stylesheet): `public/fonts/arabic/`, the same files Google serves,
  declared in `quran/_font` (and `hadith/_font` for Amiri), only on the pages that include them. The verse numbers and the ﷽ sign use
  tiny cuts of Scheherazade New (`Quran Digits` = bold ٠-٩, `Quran Bismillah` = U+FDFD only; made with pyftsubset). `/fonts` is cached for
  a year, so a changed file needs a new name.
- **A long surah is drawn in steps** (`drawAll()` in quran.js, sizes from `draw-steps.js`): ten verses at once, the rest in blocks of
  about 12 ms, because drawing all of Al-Baqarah at once froze phones for over a second. Never go back to one `x-for` over `ayahs` in the
  verse-by-verse view, or one growing list (each step would compare every verse again). Anything that goes to a verse uses `scrollToAyah()`, which
  waits until that verse is drawn. The sidebar's rows are made only for the open tab, on phones only once the sidebar is opened.
- **Public header menu (owner 2026-12-23)** = `x-layout.public-nav`, one file for both designs: from `lg` the items marked `main` in the
  layouts' `$nav` (home, courses, Quran, Hadith, fatwa) sit in the bar and the rest under "আরও" at every width; below
  `lg` the ☰ menu. At most five `main` items — more do not fit at 1024px. Articles is `main` only while a public post exists.

## Hadith reader (owner request 2026-12-08)

Public `/hadith` (eight collections), `/hadith/{book}` (chapters + search) and `/hadith/{book}/{chapter}` (`HadithController`,
views `hadith/*`, logic `resources/js/hadith.js`, feature switch `hadith`). Collections: Bukhari, Muslim, Abu Dawud,
Tirmidhi, Nasa'i, Ibn Majah, Muwatta Malik, Nawawi's Forty.

- **Nothing is stored or proxied — same rule as the Quran reader.** The BROWSER fetches every hadith (Arabic + Bengali
  `ben-{book}` editions) from the public-domain fawazahmed0/hadith-api on jsDelivr (`HadithMeta::CDN`). jsDelivr refuses
  some files with 403 "Package size exceeded … 150 MB", so `fetchJson()` retries on raw.githubusercontent.com
  (`HadithMeta::MIRROR`). Both hosts are in the CSP `connect-src`; keep them together. The server only knows names, chapter
  titles and counts (`HadithMeta::BOOKS` / `SECTIONS`). The Bengali chapter titles were written for this site (the source has
  English only), so have them reviewed before relying on the exact wording. Readers' display preferences live in their own
  localStorage. Word search loads the whole Bengali book once in the browser (~2 MB); a number jumps straight to the hadith.
- **Grades come only from the source.** Abu Dawud, Tirmidhi, Nasa'i, Ibn Majah and Malik carry per-hadith grades
  (`gradeParts()` in hadith.js: grade, tone, and any "also in Sahih Bukhari (n) / Sahih Muslim (m)" note, which is a
  cross-reference, not part of the grade). Bukhari and Muslim have no per-hadith grade, so they show one collection-level
  "সহীহ" tag (not on Muslim's chapter 0, the introduction). Never invent a per-hadith grade.
- **Bengali edition numbers**: Bukhari/Muslim hadiths end with a bracket listing the hadith's number in printed Bengali
  editions (Adhunik, Islamic Foundation, Islamic Centre, Tawheed). `splitEditions()` removes it from the text and shows
  labelled number chips. Volume markers and "নাই/নেই" are dropped. Checked against every Bukhari/Muslim hadith; re-check
  if the source changes.
- **Dome number badge**: collection, chapter and hadith numbers sit in a dome (`hadith/_dome`, an SVG `<symbol>`). The
  super admin picks the design under ডিজাইন ও রং → হাদীসের গম্বুজ (`hadith_dome`: `classic` default = logo green |
  `nabawi` = the Green Dome in its real colours). The page root carries `.hd-{design}`, which positions and sizes the
  number per design. Numbers are white and sized for four digits. Presentation only.
- **Header** = `x-hadith.hero` (below `lg` a lighter copy of the picture through `cdn_image()`), with the owner-supplied night artwork of Masjid an-Nabawi
  (`public/images/hadith/masjid-nabawi-night.webp`, cropped). Same height on every hadith page (`.hadith-hero`
  min-height). The book page's "all collections" link sits below the hero, not in it.
- Sitemap and `/llms.txt` list the collections and chapters while the switch is on.

## Public course preview (owner 2026-12-19)

The homepage course cards open `/course/{slug}` (`CourseController`, public). `courses.free_lessons` (admin course form,
default 2, 0 = none) = how many of the course's FIRST published classes (sort_order, id) anyone may open at
`/course/{slug}/{lesson}`; later classes show a lock and the "register / apply" card. **`Course::freeLessonIds()` is the one
rule** — the course page, the free-class page, the sitemap all use it. A student who may take the course is redirected to
`student.courses.show`; an enrolment-only student is sent to apply. Guests' views record nothing. `courses.cover_path`
(uploads disk, `Course::coverUrl()`) is the card/hero background, drawn by `x-course.cover` with a dark gradient for
readable white text; without an upload it falls back to the site's own drawing `public/images/courses/{slug}.webp` (drawn by `scripts/course-covers.py`, rendered by `scripts/course-covers-render.sh`; no living beings), else the palette's panel colours + pattern. A new course's drawing = a new function in that script. The lesson player is the shared
`courses/_lesson-media` partial (student and public pages) — change it there once.
**Page hero (owner 2026-12-23)**: under the title only the first 20 words of the description (max 3 lines), ended at the last full sentence within them when there is one (`Course::heroIntro()`); the full text is in the
details box below. An uploaded cover in a hero is darkened (`x-course.cover backdrop`) and, when
much text sits on it, also blurred (`blur`), because covers carry their own lettering.

## Course registration & notice display (owner 2026-12-20)

- **Notices** have a title, a `tone` (announcement = palette panel green + megaphone · info · urgent), an optional button
  (`link_url` = a site path or http(s) only, `link_label`) and WHERE they show: `show_card` (homepage / student dashboard card,
  `x-ui.notice-banner`) and/or `show_ticker` (the scrolling line under the public header, `x-ui.notice-ticker`, in BOTH designs'
  public layout; pauses on hover, still under reduced motion; a visitor cannot close it, and its speed 1–10 is set in
  admin → নোটিশ, `notice_ticker_speed`, owner 2026-12-24). At least one
  place is required. The body is plain text split by `App\Support\PointList` (paragraphs + a numbered list: one "১. …" per line,
  or an inline run numbered 1, 2, 3… — at least three, so a stray "৫." is never a list; "label: text" shows the label bold) —
  always escaped, never HTML.
- **A course may take registrations** (`courses.registration` = none | open | closed, admin course form → রেজিস্ট্রেশন): class
  start, schedule, mode, fee, seats, deadline (`registration_closes_at`, server clock), eligibility (the student ticks to confirm),
  how to pay (`payment_info`), details (PointList) and a group link (`group_link`, https only — shown ONLY to enrolled students and
  in the approval mail). **Any value other than none makes the course open only to its enrolled students — every student, not
  only self sign-ups** (`User::canAccessCourse` / `accessibleCourseIds` via `Course::gatedIds()`; exam notices and site stats
  follow the same rule). "closed" stops new registrations but keeps the gate.
- `/course/{slug}/register` (`CourseRegistrationController`): guest → sign up / sign in, and back here afterwards (`url.intended`;
  sign-up and Google sign-up now `redirect()->intended`); student → one form: phone, then the fee paid (bKash/Nagad/Rocket/other +
  sender number + transaction id) OR a scholarship request with a reason. `CourseEnrollmentService::register()` is the only writer:
  refuses when not open, already enrolled or already waiting, and a transaction id already given for that course; when every
  seat is taken (enrolled + pending) the row is `waitlisted`. Staff approve/reject in admin → ভর্তির আবেদন (course + status
  filters, fee details, CSV); rejecting a pending one moves the oldest waiting-list rows up to pending and tells them. No payment
  gateway: staff check the transaction id by hand. The old one-line "apply" stays for ordinary courses and is refused for
  registration courses.

- **Round 2 (owner 2026-12-21).**
  - **Payment accounts** (`payment_accounts`, super admin → পেমেন্ট সেটআপ, `Admin\PaymentAccountController`, `role:super_admin`, audited): Bangla QR merchant (name, merchant ID, terminal ID, QR image on the uploads disk `payments/`), bKash/Nagad/Rocket number, bank. Each course picks which ones it shows (`courses.payment_account_ids`, empty = every active one). An account used by a registration is switched off, never deleted. The old free-text `courses.payment_info` is no longer shown anywhere (it held a personal number) — keep it that way. The Bangla QR / bKash logos in `public/images/payments/` were cropped from the owner's QR card; `x-payment.badge` / `x-payment.account-card` draw them.
  - A registration records the account paid to, the app (`payment_method`: bkash | nagad | rocket | upay | bank | other), sender number, TrxID, `amount`, `paid_on` and the `course_fee` at that time. A TrxID may be used once across ALL courses (not rejected). **Scholarship (owner 2026-12-21, second pass)**: the request carries NO payment — only the percentage hoped for (`scholarship_percent`) and a reason. Staff grant a percentage on approval (`scholarship_granted`, default = asked): 100 % enrols at once; less makes the row `payment_due` (holds a seat; student gets the "scholarship" mail and pays the rest from the registration page → `CourseEnrollmentService::payDue()` → pending → staff approve the payment as usual). `amountDue()` uses the GRANTED percentage (null while undecided). Never ask for a payment before the ustaz decides.
  - With several accounts the form shows one button per account and only the chosen one's card (`public/courses/_pay_fields`). The owner's two accounts (Bangla QR AJKA SHOP, bKash 01828083399) are created by the migration `2026_12_21_000200` from `database/data/payments/` — only while no account exists, never in tests. Brand logos in `public/images/payments/` (Rocket from the owner's file with its tagline painted out).
  - **Cash / offline to the ustaz** (`payment_method` = cash, owner 2026-12-21) is a choice in STEP 1 next to the payment accounts (not in the app list): no account / QR / sender number — `trx_id` holds his paper receipt number (Bengali digits accepted; unique among cash payments only), with amount and date. Views label it via `refLabel()`. "অন্যান্য" asks the channel's name and "ব্যাংক অ্যাপ" the bank's name (`payment_via`, `NAMED_METHODS`, shown by `methodLabel()`).
  - The QR opens in a same-tab glass pop-up (`x-payment.account-card`, `x-teleport`), never a new tab. When the app used is the account's own brand (bKash → bKash) only one badge is shown (`sameChannel()`).
  - **Gender** (`users.gender` female | male): required at sign-up (email and Google), set by staff on the student form, asked once on the registration form when the course needs it (saved even if the course then refuses). Who may take part: `audience_female` / `audience_male` / `audience_children` + free text `eligibility`; exactly one of women/men ticked = that gender only (`Course::onlyGender()`); children is information only. No "I confirm" checkbox.
  - **Seats**: one total (`seats`) or women and men apart (`seats_female` / `seats_male`, then `seats` is null); `Course::seatsLeft($gender)` / `seatRows()` are the one rule; the waiting list moves up per gender.
  - `class_ends_on` (shown only when set). `details` is HTML from `x-ui.rich-editor`, cleaned by `RichText::toHtml` on save and shown by `Course::detailsHtml()` (older plain text → `PointList::toHtml`).
  - **Mails to the student** (`RegistrationMail`, kinds received | approved | rejected | revoked): approval is the receipt (receipt no. `MA-REG-YYYY-NNNNN`, payment and course details, group link). Sent synchronously; a failed send is logged.
  - **Super admin and the ustaz (`enrollments.correct`)**: correct a registration's phone / payment details (`enrollment.corrected`, before/after audited) and change a decision — approved → cancelled (taken off the course) or rejected → approved (`CourseEnrollmentService::changeDecision`, `enrollment.decision_changed`).
  - **Payment ledger** (admin → পেমেন্ট হিসাব, `PaymentLedgerService`, read-only, `perm:courses.manage`): only APPROVED lines count as received; pending are "unverified"; flags for a TrxID used twice and for paying less than due; by period / course / account / app, chart, CSV.
  - Courses are numbered 1..N (`sort_order`); the up/down arrows renumber first, so a shared number can never freeze the order again.

- **Offer on a course fee (owner 2027-01-01)**: `courses.regular_fee` (nullable) is the price before an offer, shown struck through with
  "১৮% ছাড়" (`public/courses/_offer`, `Course::discountPercent()`, derived, never stored). **`fee` stays the only amount charged**, recorded and
  counted. The admin form fills the percent or the fee from the other (`course-fee.js`) and previews the offer. The join card shows no icon
  (owner 2027-01-02): "কোর্স ফি", the fee large with the "% ছাড়" badge, then the regular fee large and struck through and "৳২২০ সাশ্রয়" (no "আগে" word). Amounts on the card use ৳ (`registration.fee_sign`), not the word টাকা; a price-tag design was tried and rejected.

## Free courses, online / offline (owner 2026-12-22)

- **A course is free or paid** (`courses.is_free`, admin course form → কোর্সের ধরন). Free = no application, registration, fee or
  approval (the model's saving hook forces `registration = none`, `fee = null`). A student joins with one click
  (`CourseEnrollmentService::join()`, bell only, no request row, no mail, nothing for staff) and leaves the same way (`leave()`: lessons
  done, results and certificates stay). **Free courses never appear in ভর্তির আবেদন.** Paid courses are never joined or left this way.
  A guest goes through `courses.join` (sign-up or `?to=login`) and lands back on the course page `#join`.
- Making a course free is refused while an unchecked payment waits on it; otherwise whoever is waiting joins at once
  (`settleFreeCourse`). The migration did the same for courses with no registration and no fee. A non-free course with registration
  `none` keeps the old one-line application. Students with `course_access = open` still see ordinary courses without joining.
- **Certificate per course = the ustaz's choice** (`courses.auto_certificate`, free courses, OFF until ticked; `certificate_lessons` = after how
  many classes, empty = every published one; jummah / halakah are ongoing). `CertificateService::issueForCompletion()` issues it once; a revoked
  one stays revoked; `certificates:issue-completed` (every 5 min) issues those owed since it was switched on and mails certificates staff gave
  by hand (`certificates.mailed_at` = once-only guard). The certificate carries the ustaz's signature (`ZakatSignature::previewUrl()`).
  The student also gets a congratulation mail (`certificate.issued`, facts + a signed no-login link `certificates.open`). No PDF is attached: the
  server cannot shape Bengali; the certificate page's button saves the PDF in the browser.
- **Paid and free are listed in separate sections everywhere, paid first** (homepage, student courses page, admin list); the order arrows
  move a course within its own section. Homepage card = `public/courses/_card`: picture + name, one slim row, no description, and NO
  explaining lines under the headings (owner removed them all; the badge says just "ফ্রি", never "১০০% ফ্রি", and nothing says "no fee /
  no approval"). The `.course-card` link stays still and only its inner box lifts, no picture zoom or blur (that flickered).
- Class wording never says "listen" (a class may be video): "ফ্রি ক্লাস করুন", "সম্পন্ন". The card button's arrow nudges while the card is raised.
- Course page: the join card starts level with the first box under the heading (the heading has its own grid row); on a phone the
  card comes before the details (no second register button in the hero — the owner removed it).
- Seats per gender: men first, always (`Course::seatRows()`), one line each with the small avatar (`public/courses/_seat-line`,
  `x-ui.avatar bare`): "পুরুষ: ১০০টির মধ্যে ৯৯টি বাকি". The green join card shows icon + fee on one row — no "registration open" title, no
  scholarship line (owner removed both). Under the fee a countdown to the deadline (`public/courses/_countdown`, Alpine
  `countdown`, server clock, only while open and a closing time is set; owner 2026-12-24).
- **Seat numbers show only while a seat count is set** in the admin form; empty = no seat line anywhere and no limit. The "who may join" tile carries the
  man / woman avatars (`Course::audienceGenders()`); nothing ticked and nothing written = "পুরুষ ও মহিলা উভয়".
- Approval says "অভিনন্দন" with the ustaz's du'a (ইলম বৃদ্ধি / উপকারী ইলম) in the mail; joining a free course sends NO mail, only the bell and
  a one-time pop-up with the same du'a (`joined_course` flash on the student courses page).
- **Mails are compact**: facts go through `<x-mail::details :sections>` (html + text copies in `vendor/mail`), two in a row, long values
  last on their own row. Use it, not one-row-per-fact tables. "Go to the course" opens the student class list, or the public course page
  while the course has no class yet.
- **Bengali copy (owner 2026-12-22): short, natural, formal.** Say a thing once; no explaining what the visitor can already see.
- **Online / offline**: `courses.attendance_choice` asks it on the registration form, `online_needs_reason` makes online an application
  with a reason. `course_enrollment_requests.attendance` / `attendance_reason` keep what was asked, `attendance_granted` what staff gave
  (approve form), `course_user.attendance` the mode in force — changed only by `setAttendance()`. Staff filter, count and export by it in
  ভর্তির আবেদন and on the course's student list.
- **Men / women on the course's student list (owner 2026-12-28)**: counts that are also filters, combined with online / offline (each one's counts follow the other's
  choice); "জানানো হয়নি" shows only while somebody has none.
  The bar looks like the one on ভর্তির আবেদন (owner): a select for online / offline, chips in `x-ui.scroll-row` for men / women. Use that pattern for new list filters.

## New student entry & paper admission form (owner 2026-12-25)

For students without an email or a smartphone. No SMS / phone verification (owner: cost); they sign in with roll + password, and staff reset a
forgotten one. **ONE page for a new student** (`students/create`, owner): never split it into "direct" and "from paper" again.

- `StudentAdmissionService` makes the account and, if a course is chosen, the enrolment and fee, all or nothing. It adds no rules of its own: course and
  fee go through `CourseEnrollmentService::register($…, staff: $admin)` + `approve()`, so seats, ledger and receipts are the same. With `$staff` only
  the deadline check and the "new registration" notices are left out; an online registration behaves exactly as before.
- The course section and the print button need the feature switch `paper_admission` + `courses.manage`; without them the page still makes accounts.
  Gender is always required (owner), as two tiles with the avatars; mobile only when the chosen course uses registration.
- **Roll**: empty = the next one. A typed roll is checked while typing (`students/roll-check`): a used one shows at once, with its holder's name, and
  blocks saving; the server refuses it again. New students only: nothing on this page can change an existing account.
- A full course → waiting list, never over-filled. Same name + same mobile = stopped until staff confirm it is another person.
- The password (temporary, or set by staff) is flashed once (screen, printed slip, WhatsApp / SMS links that open the staff member's own app); never
  stored or logged.
- `students/admission/paper`: two forms on one A4 page, for a chosen course or blank. Always Bengali and light.
- **A page's own button sits at the right end of its title row** (`<x-slot:actions>` of `x-layout.admin`, both designs).
- **Dropdowns in dark mode (owner)**: an opened list is never the card's own colour. `--menu` / `--menu-line` in app.css colour every select list,
  `.menu-panel` and `.menu-surface`; a new hand-made popover takes one of those two classes.
- **Every upright bar chart is `x-ui.bar-chart`** with a `ChartAxis` (owner): slim bars (28px at most), a scale and its unit at the left, bars measured
  against the scale's top (`$axis->height()`), never against the tallest value. The tiny 7-day strips on cards are not charts and have no scale.
- **An action must look like a button without hovering, in light and dark (owner)**: `x-ui.button variant="secondary" class="btn-outline"` beside a main
  button; never `variant="ghost"` for an action that stands alone (only "cancel" next to a save button).

## The ustaz's own account (owner 2026-12-28)

Role `ustaz` (`Role::USTAZ`, "অ্যাডমিন (উস্তায)"): the main ustaz account, an admin with nearly every super admin page.

- **Gate a page by its permission, not by `role:super_admin`**, when the ustaz should have it. The `site` permissions (`RoleSeeder::SITE`: staff,
  registration correction, payment setup, appearance, features, mail templates, audio storage) go to the ustaz and never by themselves to `admin`.
- **Super admin only, by role**: email setup, developer settings, backups (their feature switch too), roles & permissions, both permanent deletions.
- **He has no power over a super admin**: he sees everybody on the staff page, but `User::mayManageStaff()` + `StaffController::assignableRoles()`
  (`Role::GUARDED`) refuse any change to a super admin's or an ustaz's account and giving either role. Only a super admin may. Keep both checks on any new staff action.
- `Role::STAFF` = the roles that enter `/admin`; use it instead of a hand-written list. Technical alerts (errors, backups, advisories) stay super admin only.
- The "উস্তায" badge on live comments is his account's alone (`ustaz` in the payload); other staff show "অ্যাডমিন".
- A staff login is an email or a login name with a letter in it (`StaffLogin`), so it never equals a roll.
- `course_enrollment_requests.entered_by` = the staff member who typed a registration in (null = the student), shown on ভর্তির আবেদন. Names there come from
  `User::staffName()`: a super admin is written as "সুপার অ্যাডমিন", everyone else by name.

## Inside a student's panel: view as / log in as (owner 2026-12-28)

Student's page and the "⋯" of the student list → "শিক্ষার্থী হিসেবে দেখুন" (`students.view_as`) or "শিক্ষার্থী হিসেবে লগইন" (`students.login_as`), no
password needed. Feature switch `student_view`. The super admin and the ustaz have both; an ordinary admin only when the super admin gives it.

- `StudentActing` (session state, start / stop) + the `ActingAsStudent` middleware (the rules) are the only two places. The session IS the student's
  meanwhile; `StudentActing::active()` tells the difference. Only an active student without a staff role can be entered.
- **View mode keeps nothing**: a changing request is refused, and a GET runs in a transaction that is rolled back (so opening the messages does not
  mark them read). A new route a listener or viewer needs there goes in `ALWAYS`; one the browser calls by itself in `SILENT`.
- **Never, in either mode** (`NEVER`): the student's password and email, and an official exam (start, screen, answers, submit): a result must be the student's own work.
- **Anonymity holds**: an anonymous feedback form and "my" mark on an anonymous live comment are hidden during a visit. Anything new that tells a student
  "this one is yours / you have answered" about something anonymous must check `StudentActing::active()`.
- Audit entries made meanwhile carry the staff member as the actor and `as_student_id`; each kind of change is written down once a visit (`student.changed_as`).
- Leaving never uses `Auth::logout()` (it would sign the student out of their own phone). Every logout button leads back to the staff account.
- `x-layout.acting-bar` (in `layout/base`, so on every page) shows whose panel it is and the way back; its two colours are fixed on purpose.
- The forced password screen has a plain "লগআউট" button (nothing more, owner): it answers every address, so it must keep a way out.

## Email templates & staff recovery email (owner 2026-12-21)

- **Email templates** (super admin → সিস্টেম → ইমেইল টেমপ্লেট, `Admin\MailTemplateController`, audited): every student mail and
  the staff sign-up / new-device alerts, grouped (course, account, live, exam, zakat, staff) — 20 in all, incl. the five registration
  mails (received, scholarship, approved/receipt, rejected, revoked) — when each goes, a live preview with sample data (iframe
  `srcdoc`, nothing sent), and the editable subject / headline / body / button. `App\Support\MailTemplates` holds the defaults and
  the placeholders (`{name}`, `{course}`, `{roll}`, `{receipt_no}`, `{percent}`, `{amount_due}`, `{status_note}`, `{payment_note}`,
  `{scholarship_note}`); a `mail_templates` row overrides a default, deleting it = back to the default. Plain text, always escaped;
  the tables, receipt box and links stay automatic. Each mail also has an editable footnote (small print). Codes, passwords, receipt boxes and tables stay fixed.
  A new editable mail = an entry in `MailTemplates::all()` (with its `group`) + its call site using `MailTemplates::compose()`
- **An EXISTING student on a course (owner 2026-12-26)**: admin → `course-admission` ("কোর্সে ভর্তি করুন"; the button sits on the student's page
  and on ভর্তির আবেদন): find by roll / name / mobile, pick the course, fee paid / part scholarship (1–99 %, rest paid now or later →
  `payment_due`) / waived. `StudentAdmissionService::enrolExisting()` → the same `register(staff:)` + `approve()` as a new student; the course
  part of both forms is one partial (`admin/students/_course-fields`) and one rule set (`Concerns\CourseFeeRules`). A typed mobile only
  fills an empty one on the account.
- **Welfare fund (Zakat), owner 2026-12-27**: the masjid's সমাজ কল্যাণ ফান্ড gives an eligible student the fee and they pay it WITH a
  receipt, so it is a payment, not a scholarship. Staff choose "fund_full" or "fund_part" (fund + rest by the student);
  `course_enrollment_requests.fund_amount` = the fund's part of `amount` (null = own money; never above `amount`). The payment ledger filters
  by it (`source` = own | fund) and the CSV has fund_amount / own_amount. "পুরো ফি মওকুফ" stays as its own choice.
- **Changing it afterwards (owner 2026-12-27)**: ভর্তির আবেদন → তথ্য সংশোধন (super admin) has "ফি কীভাবে" with the same five choices (`CourseEnrollmentRequest::feeKind()`,
  `CourseEnrollmentService::applyFeeKind()`). "fund_full" sets the fund's part to the whole amount. "waived" clears the payment fields, so the ledger no longer counts the money. A settled entry
  moved to paid / fund / part scholarship needs an amount and a receipt number. A `payment_due` entry that is now covered goes back to pending.
- **An EXISTING student on a course (owner 2026-12-26)**: admin → `course-admission` ("কোর্সে ভর্তি করুন"; the button sits on the student's page
  and on ভর্তির আবেদন): find by roll / name / mobile, pick the course, fee paid / part scholarship (1–99 %, rest paid now or later →
  `payment_due`) / waived. `StudentAdmissionService::enrolExisting()` → the same `register(staff:)` + `approve()` as a new student; the course
  part of both forms is one partial (`admin/students/_course-fields`) and one rule set (`Concerns\CourseFeeRules`). A typed mobile only
  fills an empty one on the account.
- **Negative actions are red (owner 2026-12-27)**: delete, remove, reject, revoke, suspend, leave, discard = `x-ui.button variant="danger-outline"`
  (red outline, solid red on hover; both designs' button), `.row-action.is-danger` in a table row, `.menu-item.is-danger` in a menu. Solid
  `variant="danger"` only for the final confirm (the typed-title purge, "reject" inside the opened reject box). Never a bare red text link.
  + a sample in the controller's preview. Not templated on purpose: technical staff alerts (backup, errors, advisories, monthly
  report), announcements (written each time), Ask Ustaz / contact forwards.
  The staff new-device alert goes to `resetAddress()` (the recovery email), since staff `email` is a login name.
- **Staff recovery email**: staff sign in with a login name kept in `users.email` (no "@"), so password reset had nowhere to send
  the code. `users.recovery_email` (account page card, `Admin\RecoveryEmailController`) is saved only after a code mailed to it is
  typed back. `User::resetAddress()` = the real email, else the recovery email; the forgot-password page accepts a staff login
  name or the recovery address. The login name itself never changes.

## Avatars, sign-up look, student list (owner 2026-12-21)

- **`x-ui.avatar`** (`:user` or `:gender`, sizes xs–xl): a man / a woman in niqab — the owner's icons (ordhekdeen.com/brand/
  male.svg, female.svg) redrawn as inline symbols so they follow the palette and dark mode — chosen by `users.gender`; no gender =
  the first letter on the brand disc. Used in both designs' header, the admin account card (staff pick their own there,
  `admin.account.gender`), the student profile, and the admin student list / page. Use it for any new place that shows a person.
- **Sign-up** pages are built from `x-auth.section` panels (numbered icon tile, large title + hint; field labels inside are
  smaller via `.signup-section`); gender is a pair of `.gender-tile`s with the avatars. Keep new sign-up fields inside a section.
- **Student list** (admin): search covers name (bn/en), roll (Bengali digits too), email, phone and guardian; filter by status and
  gender (incl. "not set"); optional columns chosen in "কলাম" (localStorage `students:cols`); a missing gender is set in one click
  (`students.gender`) or for the ticked rows (`students.bulk-gender`, perm `students.update`, audited). The CSV carries every
  detail (names in both languages, gender, guardian, contact, status, access, sign-up, enrolled courses, joined, last login).

## Lesson audio on Cloudflare R2 (owner decision 2026-12-07)

Replaces Google Drive for NEW lesson audio (Drive was slow: its whole preview page loaded in an iframe). Drive/other
links still work; a lesson's source is `media_provider` = `r2` | `google_drive` | `external` | `none`.

- **`AudioStorageService` is the only writer of `media_files`.** Upload = `begin()` (type by extension, size, quota →
  `pending` row + signed PUT URL, 30 min) → the BROWSER PUTs straight to R2 (`resources/js/audio.js` `audioUploader`,
  progress/speed/ETA/cancel; the file never passes through FlyNode) → `complete()` HEADs the object and records the
  REAL size (never the browser's claim) → `ready`. A lesson may only point (`lessons.audio_file_id`) at a `ready` file.
- **Credentials are entered by the super admin** on "অডিও স্টোরেজ" (`Admin\AudioStorageController`, `role:super_admin`),
  by owner request — like `mail_password`, `r2_secret_access_key` is a `secret` setting (encrypted, write-only, never
  audited). Saving = connection test: probe, then set the bucket CORS for the site's origins (needs an "Admin Read &
  Write" token; otherwise the page shows the JSON rule to paste in Cloudflare and `r2_cors_ok` stays false).
- `AudioBucket` (interface) / `R2Bucket` (S3 API, endpoint `{account}.r2.cloudflarestorage.com`) is bound in
  `AppServiceProvider` and rebuilt from settings on every resolve; tests bind `Tests\Support\FakeAudioBucket`.
- Playback: `r2_public_url` (custom domain) when set, else a 6-hour signed GET link. Students get `audioPlayer`
  (±15 s, speed, resume position per lesson in localStorage) — no iframe.
- Space: replacing/removing a lesson's audio, or deleting the lesson, deletes the old object (kept if another lesson
  uses it). Pending uploads older than a day are swept daily (`audio:sweep-abandoned`). Quota (`r2_quota_gb`, default
  10 = R2's free tier) counts ready + in-flight files; super admins get ONE bell alert per level (80/95/100%,
  `r2_alert_level`). Do NOT add multi-account "overflow" across several Cloudflare accounts (the owner asked, was advised against it —
  likely against Cloudflare's terms and would risk the account that also runs the domain).

## Uploaded pictures survive a deploy (owner 2026-12-25)

FlyNode empties the container's disk on EVERY deploy, `storage/app/public` included (course covers and the payment QR images were lost
that way). The `public` disk is therefore `MirroredDisk`: each upload is also kept in the R2 bucket under `uploads/` by `UploadMirror`, with the
keys of the audio storage page. `/storage/...` addresses are unchanged; a file missing on the server reaches `UploadController`,
which brings it back once. `uploads:sync` (hourly; it skips the bucket listing while no local file changed, and compares in full at least once a day) copies whatever has no copy yet.

- **Write, read and delete uploads only through `Storage::disk(config('filesystems.uploads_disk'))`**, in a folder, as webp/png/jpg/gif.
  Another type is not mirrored (`UploadMirror::accepts`) and would be lost at the next deploy.
- Production only (`UPLOADS_MIRROR` overrides): a laptop copy must never change live's files. Without R2 set up, uploads last until the next deploy.

## Many classes at once (owner 2026-12-22)

Admin → ক্লাস → "একসাথে অনেক ক্লাস" (`admin.lessons.bulk`, `BulkLessonController`, `BulkLessonService` = the only writer, `resources/js/bulk-lessons.js`).
Pick the course, drop audio files and/or paste YouTube links (≤60 at a time), check the list, upload.

- **Names are read in the browser** (`resources/js/lesson-names.js`, pure, tested by `npm test`): number, date, topic → title "prefix-২৬: topic"
  (prefix = what the course's existing titles start with). Only a suggestion the admin sees. A phone-made name (WhatsApp, Recording 5) never gives
  a number; such rows get the next free one with a warning. The course is always chosen by hand, never created from a file name.
- A number the course already has goes INTO that class (audio replaces the Drive link; title, date and published state stay) unless it already has
  an uploaded recording / video: then it is left out by default. This is how the old Drive classes are moved to R2.
- Two uploads run side by side and **each class is saved as soon as its own file has arrived**, one call per class. Saving the same file or
  video twice returns the class already made. `makeRoom()` puts it in number order under a lock on the course, whatever order uploads finish in.
- New classes are drafts unless "publish as soon as uploaded" is ticked; drafts of a chosen course are published in one click on the class list.
- Video files are never stored (space): YouTube links only; titles come from YouTube's public oEmbed address, fetched by the server.

## Live classes (owner 2026-12-23)

Admin → লাইভ ক্লাস (`admin.live-classes.*`, `perm:lessons.manage`), student `/live-classes`, public `/live/{id}`, feature switch `live_classes`.
A class is `mode` **link** (Google Meet, Zoom, YouTube Live) or **audio** (our own, below). This site keeps only the schedule and the link; no
sound or picture is stored or proxied by our server, and there is no meeting or YouTube API (a stream is started in YouTube, its link pasted here).

- **`LiveClassService` is the only writer** of `live_classes`; `LiveClassNotificationService` of `live_class_deliveries`.
- **One wording everywhere**: the badge is `live/_state` (`LiveClass::phase()`), the button text `LiveClass::actionLabel()`. An open audio class is
  "উস্তাযের অপেক্ষায়" until the ustaz is on air, never "যোগ দেওয়া যাবে", but its button already says "ক্লাসে যোগ দিন" (the sound starts by itself on that page); on a listening page the badge follows the player (`live-state` event). The staff
  list shows one main button per class, the rest in the "⋯" menu.
- **Course pages show the course's next 3 live classes (owner 2026-12-29)**, `LiveClass::comingFor()` + `live/_card` (also the student's live list), with the same button, so
  a course that has no class yet does not look empty. Whoever is not on the course sees title and time with a lock, no way in.
- **State follows the server clock** (`LiveClass::stateAt()`), no cron: joining opens 10 min before the start and stays open until `closes_at`, or
  until staff press "ক্লাস শেষ". `scopeCurrent` / `scopeOpenAt` are the same rule in SQL — change them together.
- **Length (owner 2026-12-24)**: `ends_at` null = no time limit (minutes left empty). With minutes, `may_run_over` (default on) lets the ustaz go past them;
  off = an audio class ends at that minute, and the studio warns in the last 5 minutes with a "let it go on" button (`extend`). `closes_at` is derived on
  save (`plannedClose()`: no length = start + 5 h, sharp = the end, else end + 30 min); while on air each beat moves it to now + 30 min (`keepOpen()`),
  never past start + 5 h (`LiveBroadcastService::MAX_HOURS`, owner: a forgotten page stops there; the page stops itself too, even offline). Never write `closes_at` by hand.
- **The Meet / Zoom link is never printed in a student page, notification, email or the audit log** (a Zoom link carries its passcode). Only
  `student.live.join` gives it, after checking access and time. YouTube plays on our own page; afterwards the same video is the recording.
- **Who it is for**: `course` (whoever may take the course — `User::scopeMayTakeCourse`, the query form of `canAccessCourse`, also used by the exam
  notices), `students`, or `public`. `LiveClass::scopeVisibleTo` and `audienceQuery()` are the only two definitions. A public class is YouTube
  or our own audio, never a Meet / Zoom room.
- Links are checked (`LiveClass::linkError()`, used by both forms): https; no `meet.google.com/new` (everyone would get a different meeting); a YouTube video, not a channel.
  A link may be added later; staff get one bell half an hour before a class that has none.
- Weekly repeat = separate rows sharing `series_id` (at most 60); edit and cancel can cover the later ones, each keeping its own date.
- **Reminders** `live:notify` (every minute, before `push:send`): ONE bell + push, 30 minutes before (owner 2027-01-02); when joining opens only to whoever had none (bell + push,
  one refreshed row); emails go at the times set in admin → লাইভ ক্লাস → ইমেইল রিমাইন্ডার
  (owner 2026-12-24, `LiveReminderSchedule`: up to 5 times, 10 minutes – 7 days before, default 30 minutes, plus optionally as the class begins; templates `live.reminder` /
  `live.started`; `live_class_emails` = once per student, class and time), 40 a run. A class made late gets only the nearest email. Moving a class clears its deliveries and tells students; cancelling tells them.
- Free limits (checked 2026-12): Meet 60 min / 100 people, Zoom 40 min / 100 people; the form warns above them, and the same button joins again.
- **A course's class (lesson) can be live (owner 2026-12-24, mandatory)**: the lesson form has রেকর্ডেড | লাইভ, live has অডিও | ভিডিও, start time, minutes
  and who may join (the course's students, or anyone without an account). It saves a `live_classes` row with `lesson_id` through
  `LiveClassService::syncLesson()` and is edited only from the lesson form. `course_id` stays set even when public: only that course's students are
  reminded. A draft lesson hides its live class everywhere (`scopeReleased`). Switching to recorded cancels a coming live class and tells students; an
  existing recording is never touched by going live. A finished YouTube live is the lesson's video when it has none (`Lesson::youtubeVideoId()`, needs
  `liveClass` loaded). `Lesson::activeLive()` = the live class to show; `live/_player` is the shared player. Pages without `class_type` leave it alone.
- **Wording (owner 2026-12-24)**: short, formal, professional Bengali; never describe the mechanism ("press the button and the microphone turns on").
- **Our own live audio = Cloudflare Realtime SFU** (`RealtimeSfu`, 1,000 GB / month free, then $0.05 / GB; ~30 MB per listener-hour). Keys: super admin → **অডিও স্টোরেজ**, section "লাইভ অডিও ও
  রেকর্ডিং" (`admin/_live-audio`, one page for both setups, owner 2026-12-24; `rtc_app_id`, `rtc_app_secret` = `secret` setting, encrypted, write-only, never audited). The browser talks to Cloudflare by WebRTC;
  our server only passes the SDP. **SDP must end with a line break — Laravel's TrimStrings removes it, `RealtimeSfu::whole()` puts it back.**
  - The ustaz speaks from `admin.live-classes.studio` (the only page whose Permissions-Policy allows the microphone). `LiveBroadcastService` is the only
    writer of `broadcast_*`: one tab holds the key, a second must take over on purpose; a beat every 20 s, on air = seen within 70 s; on air keeps the class
    open past its end (see Length); PHP `onAir()` / `canJoin()` and the scopes `onAirAt` / `joinableAt` are one rule in two forms.
  - Listeners (`LiveListenController`, `liveAudio` in live.js) need no account anywhere else, and none here for a public class. They get a sealed ticket, never a
    Cloudflare session id. A lost connection mends itself on both sides.
  - **The sound starts by itself for listeners (owner 2026-12-29)**, no "listen" button; that button appears only after they stopped it or a failure. Browsers that
    play nothing before a touch (mostly iPhone) get one "শব্দ চালু করুন" button, and any tap on the page does the same. That one tap cannot be removed.
  - **Who has joined (owner 2026-12-29)**: `LiveListenerService` = only writer of `live_listeners`; the listener's page says "still here" with each status question
    (`?on=`), 75 s of silence = left. The studio lists them (`_people`) with "রিমুভ" / "আবার যোগ দিতে দিন". Removing cuts the sound at Cloudflare (`RealtimeSfu::cut`) and refuses
    listening and commenting until let back in; staff cannot be removed. A guest has no name and can come back in another browser. Rows go a day after
    the class: it is not an attendance record. Meet / Zoom / YouTube classes have no such list. Staff in a student's panel never mark the student present.
  - **Countdown for staff too**: `live/_countdown` in the studio, one line per class in the list (`_clock`), then "এখনই লাইভে যান".
  - **Sound bars** (`live-level.js`, `live/_wave`) are the same on both sides and work in decibels; never go back to a linear scale (it was full at a whisper).
  - **Comments on phones**: the list is short, the page scrolls, and the writing row is sticky above the dock (`--dock-room`). Never make the panel as tall as
    the screen there, or stop the list from passing the scroll on: the writing row then hides under the dock.
  - No TURN server: a very strict office network may block it.
  - **Recording (owner 2026-12-24)**: Cloudflare keeps nothing, so the ustaz's own browser records (`live-recorder.js`: MediaRecorder → IndexedDB pieces every
    4 s, so a refresh or crash loses seconds at most). After the class **nothing is sent until the ustaz presses "আপলোড করুন"; "মুছে ফেলুন" (not "বাতিল": the warning's own way back is called that) warns, then deletes it from the
    device for good** (owner 2026-12-24). The takes are joined into one normal .m4a (`m4a.js`, tested by `npm test`; a browser
    without AAC gives webm) and PUT straight to R2; the local copy goes only once the server has seen the file. Only audio classes of a course's class
    (`lesson_id`), with `live_classes.record` on; default and quality (`rtc_record_default`, `rtc_record_kbps` 32–128, default 48 AAC-LC mono ≈ 22 MB an hour,
    chosen for the 10 GB of free storage) in the same section. The size limit of ordinary uploads does not apply to recordings, the quota does. Needs the R2 audio storage. `LiveRecordingService` publishes / deletes: a recording (`media_files.live_class_id`) is heard by staff
    first and **reaches students only when published**; publishing replaces the class's old audio (an upload is deleted, another recording is kept).
  - **The screen stays on while on air** (`stayAwake()`, Screen Wake Lock, asked again whenever it is lost; a red line when the device refuses). A web page
    cannot stop the power button, and with the screen off iPhones may cut its microphone, so never promise recording with the screen off.
  - Local test without Cloudflare: `REALTIME_URL` points the server at another address.

- **Starting early (owner 2027-01-02)**: "এখনই লাইভ শুরু করুন" (studio, or the "⋯" menu for a link class) = `LiveClassService::startNow()`: `starts_at` becomes now, the
  length stays, the class's day follows, and students hear of it once. Never let a broadcast begin while `starts_at` is still ahead by other means.

### Comments beside a live class (owner 2026-12-27, feature switch `live_comments`)

- For our own audio and YouTube classes only (`LiveClass::hasComments()`; Meet and Zoom have their own chat). One panel, `live/_comments`, on the student page, the public
  page, a lesson held live, the studio, and `admin.live-classes.comments` (a YouTube class has no studio). Shown while the class is open, afterwards only if something was written.
- **"Most liked" is for staff only (owner 2026-12-29)**; students see one plain list, without tabs.
- **`LiveCommentService` is the only writer** of `live_comments` / `live_comment_likes`. Every change takes the class's next `comments_rev` in its transaction and
  stamps it on the comment; pages poll (`?after=rev`, 4–10 s, no WebSocket) and get only what changed. A new kind of change must do the same or open pages miss it.
- Reading follows the class (`LiveClass::followableBy()`, also the rule for listening): a guest reads on a public class. Writing, replying and liking need an account. Writing
  only while the class is open; staff may still write while comments are switched off (`comments_on`).
- Branches as on YouTube (owner 2026-12-28): `parent_id` = the comment that starts the thread, `reply_to_id` = the reply answered. `branches()` in live-comments.js draws at most two steps in; deeper answers
  join the same branch with "@name", and replies to a removed reply move up. The lines are CSS only (`.lc-branch`). A staff reply marks the comment answered; staff can also mark it by hand (answered aloud). Staff = `lessons.manage`.
- Bodies are plain text (500 characters), `x-text` only. The payload never has a roll, email, phone or account id. Removing a comment erases its words and its replies'; the audit log
  records that it happened, never the text.
- **Anonymous comments (owner 2026-12-27)**: while writing (never otherwise: the room belongs to the comments, owner 2026-12-28) a student picks "নিজের নামে" or "নাম গোপন রেখে"; one switch on admin → লাইভ ক্লাস (`live_comments_anonymous`, default on) allows it for every class.
  An anonymous writer is never named to anyone, staff and the audit log included (`user_id` stays only for "mine", likes and removal). Sent anonymously while it is off = refused, never posted
  under the name. Staff are always named. Switching it off leaves earlier comments anonymous.
- **Comments are not kept for good (owner 2026-12-28)**: `live-comments:prune` (daily 04:10) deletes them `live_comments_days` after the class ended (admin → লাইভ ক্লাস: 7, 30 default, 90,
  0 = always). "সব কমেন্ট মুছুন" on `admin.live-classes.comments` clears a finished class at once (audited, count only). Deleting the class or its lesson takes them along.
- Each comment route has its own throttle name (third part), so polling never uses up the right to write.

## Attendance, হাজিরা (owner 2027-01-01 / 02, feature switch `presence`)

- **On by default** for every new course and class; staff switch it off per course (rules page) or per class (`lessons.presence_on`, class form). Classes before
  `courses.presence_from` never count, so switching it on makes nobody absent for the past.
- **`PresenceService` is the only writer** of `lesson_presences` and the one rule (`counts`, `opensAt`, `deadline`, `cell`); `PresenceOverview` only reads (all
  courses, who falls behind, one student); `MediaProgressService` is the only writer of `media_progress` (seconds really played; skipping adds nothing).
- Order of decision: staff mark → the student's own button (only where the site cannot measure: Drive, Meet, Zoom) → heard enough online in time. **A staff
  "absent" gives way to enough online listening in time**, unless staff said it over a student already shown present (`firm`). A mark that ticked the class done
  takes the tick back when corrected (`ticked`).
- The window starts at the class's start, or when it was published if that is a later day (`lessons.published_at`). A cancelled live class with nothing to hear does not count.
- **Roll call page**: draft on the page (`roll-call.js`), ONE save (`saveRoll`); "all present / absent" touches only unmarked people of the group in view.
  Offline = `Course::attendsOffline()`. Standalone live classes (no `lesson_id`) are not counted.
- The student's menu item always shows while the switch is on, also before the first counted class (owner 2027-01-02).
- Reached from the menu (`admin.presence.index`), the dashboard, the class list, the course list and the student's page. Student pages are in `Tracking::PRIVATE_ROUTES`.
- `presence:remind`: one bell + push per class before it closes, 08:00–22:00, never to offline students, never an email.
- **New class published** = `lessons:announce` (`LessonNoticeService`, switch `lesson_notices`): one bell + push to the course's ENROLLED students, no email, after five quiet
  minutes, several classes together as one. A class still to be held live is left to its own reminder.

## Security updates (owner decision 2026-12-08)

Three layers that REPORT security problems; none of them updates or deploys on its own (an update that breaks
something must never reach live by itself — the owner approves, then it is deployed by hand).

- **GitHub Dependabot**: alerts + "security updates" switched on in the repository settings. `.github/dependabot.yml`
  sets `open-pull-requests-limit: 0`, so only SECURITY pull requests arrive, never routine version bumps.
- **GitHub Actions**: `.github/workflows/tests.yml` runs the full suite (MariaDB service, PHP 8.4) on every pull request
  and push to main; `security-audit.yml` runs `composer audit --locked` + `npm audit --audit-level=high` daily (a
  failure emails the repo owner).
- **In the site**: `security:check-advisories` (daily 09:00, `AdvisoryCheckService`) posts the production packages from
  `composer.lock` to Packagist's public advisory API, matches each `affectedVersions` with `composer/semver`, and
  announces only NEW advisories (`security_advisory_alerts`, one row per advisory id) — bell to active super admins +
  one email to `admin_notify_emails`. A Packagist outage is logged and retried the next day; nothing else changes.

## Monitoring, announcements, statistics (owner decision 2026-12-08)

- **Error alerts**: `ErrorAlertService` is hooked into `bootstrap/app.php` `withExceptions()->report()` — only exceptions
  Laravel reports (never 404 / validation / auth). Production only; one email per distinct error (class+file+line) per hour,
  at most 20 a day, to `admin_notify_emails` + one refreshed bell row for super admins. Carries the error type, a short
  message, file:line, page path (no query/form data) and account id — never form contents, cookies or passwords. Never throws.
- **Uptime**: `/up` also checks the database (`DiagnosingHealth` listener in AppServiceProvider). `.github/workflows/uptime.yml`
  checks `/up` + the home page every 10 min (3 tries); a failure emails the repo owner. The site cannot report its own outage.
  It goes **through the Cloudflare Worker `masudalimi-uptime`** (workers.dev; source copy `ops/cloudflare/uptime-worker.js`):
  the zone's Free-plan Bot Fight Mode challenges GitHub's data-centre runners with 403 and cannot be skipped by any rule,
  so never point the workflow back at masudalimi.com directly, and keep Bot Fight Mode on.
- **Announcements** (`AnnouncementService` = only writer of `announcements` / `announcement_recipients`; admin
  `admin.announcements.*` under `perm:notices.manage`; students `/announcements`): recipients are fixed at send time (active
  students, a course's `course_user` students, or — `except_course`, owner 2026-12-29 — every active student NOT on a chosen course:
  neither enrolled nor holding a pending / waiting-list / fee-due / approved registration; `AnnouncementService::REGISTERED`), every one gets a bell at once; emails (only with an address and
  `notify_by_email`) go 20 immediately, then 40 a minute via `announcements:send-emails` — no queue worker. Each row is
  claimed before sending, so no double mail; a failure is recorded, never retried. The body is written in `x-ui.rich-editor` with `:colors` (owner 2026-12-29) and
  cleaned by `RichText::toHtml()` on save AND display; older plain-text ones still show right. Text colours are stored by NAME only
  (`<span data-color="green">`, `HtmlSanitizer::TEXT_COLORS`), never as a value, so dark mode stays readable; mails turn them into classes
  (`RichText::forMail()`, `x-mail::rich`), the bell and lists show `RichText::toText()`. `announcements.tone` = the mail's colour.
- **Statistics** (`SiteStatsService`, admin `admin.stats.index`, read-only, nothing stored): "active" = a student did
  something that day (exam/practice attempt, lesson view, amol tick, signed-in Quran use); staff never count. 12-month
  series, per-course activity, exam participation vs today's eligible roster (approximate for old exams).
  `App\Support\DateRange` is the shared period picker.

## Tracking code & events (owner 2026-12-24)

Super admin → সিস্টেম → ডেভেলপার সেটিংস (`Admin\DeveloperSettingController`, audited `settings.tracking_updated`): code printed as typed in `<head>`,
right after `<body>` and before `</body>` (GTM, GA4, Meta Pixel, anything), an on/off switch and extra domains. Off by default.

- **`App\Services\Tracking\Tracking::active()` is the one rule** for where the code runs: never for staff (an outside script must not share an admin
  session) and never on `PRIVATE_ROUTES` (admin, running exam, password, messages, profile, amol, certificates, feedback forms). A new page with a
  secret in its address or private text on it goes in that list. Off on a local copy unless `TRACKING_LOCAL=true`.
- **The CSP follows it**: `cspSources()` adds the hosts of the detected tools (all known ones with GTM), those written in the code and the extra domains,
  only on pages where the code runs. Domains are regex-checked (`parseDomains`), so nothing can be smuggled into the header.
- **Events**: GA4 recommended names. In PHP `now()` = the page being shown, `later()` = before a redirect (waits in the session for the next measured
  page). In JS `window.track(name, params, { once })`, or `data-track` on a link. `track-map.js` (tested by `npm test`) turns them into dataLayer / gtag /
  Meta standard events. With GTM only the dataLayer is fed, unless GA4 / Meta code is also pasted directly.
- **Never in an event**: name, roll, email, phone, transaction id, score, answer, message, Zakat amount. A search term that looks like an email or phone
  is not sent. `purchase` = the student SENT fee details (staff still check them), with our own `REG-…` id.
- A new event = the call + a row in `lang/*/developer.php` `events` (the list on the settings page).
- The privacy page swaps "আমরা যা করি না" and adds "পরিসংখ্যান ও কুকি" while tracking is on (`privacy.tracking*`); keep it true.

## Security headers & staff sign-in alerts (owner decision 2026-12-08)

- **`AddSecurityHeaders`**: the production container (serversideup nginx on FlyNode) itself adds X-Frame-Options
  (SAMEORIGIN), nosniff, Referrer-Policy and HSTS to every PHP response, so the app sends those four ONLY when the
  server does not (detected by `/etc/nginx/site-opts.d`; force with `SECURITY_HEADERS_BY_SERVER`). The app always sends
  `Permissions-Policy` and the **Content-Security-Policy**: scripts from this site only ('unsafe-inline' + 'unsafe-eval'
  stay — Alpine expressions, inline scripts, onchange handlers), `frame-ancestors 'none'`, `object-src 'none'`,
  `base-uri`/`form-action 'self'`; outside hosts are an allow-list per feature (Cloudflare Web Analytics — the beacon Cloudflare injects, script from `static.cloudflareinsights.com`, reports to `cloudflareinsights.com`, owner 2026-12-11; Google Fonts; Al Quran Cloud + jsDelivr;
  `*.r2.cloudflarestorage.com` + the `r2_public_url` host; Drive/Docs/YouTube frames); images and audio from any https.
  **A new outside script, font, frame or fetch host must be added to `policy()` or the browser blocks it.** Skipped
  while the Vite dev server runs.
- **New-device alert** (`NewDeviceAlertService`, on the `Login` event, staff only): each browser gets a random 5-year
  cookie `staff_device_{id}`; only its sha256 is stored (`known_devices`). A sign-in without a known token emails the
  staff member's own address + bell (time, "Chrome · Windows", IP, link to change password). An account's first
  browser is recorded silently. Never blocks a sign-in.

## Owner round 2026-12-08: switches, backups, 2FA, app/push, progress, certificates, review, hifz, SEO

- **Feature switches** (`App\Support\Features`, settings `feature_*`, super admin → ফিচার চালু/বন্ধ, route middleware
  `feature:name`): pwa, push, prayer_reminders, email_prompt, lesson_progress, certificates, review, quran_bookmarks,
  announcements, monthly_report, two_factor, backups. Off = menus/cards/routes hidden (404); data kept. **Every new optional
  feature gets a switch.** `/verify/{code}` stays on even with certificates off (issued ones must verify).
- **Backups** (`BackupService`, `backup:run` daily 03:30, super admin → ব্যাকআপ): whole DB dumped in PHP (no mysqldump on
  the host), gzip, libsodium secretstream under a key derived from APP_KEY, to the R2 bucket `backups/` (name `db-{date}-{time}-{20 random chars}.sql.gz.enc`, unguessable), 30 days (newest never
  deleted, lesson audio never touched). Download = decrypted .sql.gz for phpMyAdmin. **Changing APP_KEY makes old backups
  unreadable.** Restore was verified locally into a scratch DB (exact row/score/name match).
- **2FA** (`TwoFactorService` only writer of users.two_factor_*; optional, staff, recommended card): RFC 6238 TOTP verified
  against the RFC vectors, secret encrypted, 8 hashed one-time recovery codes (no look-alike chars), a code never reused;
  login parks the user in session `two_factor` (10 min) until `two-factor.challenge`; turning off needs the password.
- **Phone app + push**: `public/manifest.webmanifest`, `public/sw.js` (push + offline page only — pages are never cached),
  icons in `public/icons` (from the logo). `PushService` = only writer of push_subscriptions/push_outbox; every
  `NotificationService::notify()` is also queued as a push; `push:send` + `prayers:remind` every minute (no worker). VAPID keys
  live in settings (private = secret) and are never regenerated while subscriptions exist. iPhone push works only once the
  site is added to the home screen (Apple's rule).
- **Email add/verify** (`Student\EmailController`, `EmailCode::VERIFY`): the profile no longer accepts an email directly; a
  code goes to the new address and only a typed-back code saves it (verified, notify_by_email on).
- **Lesson progress**: `lesson_views.completed_at` = "done listening" (button, or the site's own player at 90 %); opening a
  lesson is NOT progress any more (old views were not back-filled). Course completion counts done lessons.
- **Certificates** (`CertificateService` only writer): staff issue per course (eligibility = all lessons done or ≥80 % of the
  course's exams — a hint only), name/course snapshot, serial MA-YYYY-NNNNN, 10-char code, QR → `/verify/{code}`; printable A4
  landscape page (browser "Save as PDF" — server PDF tools cannot shape Bengali). Revoke keeps the row.
- **Wrong-question review** (`ReviewService` only writer of review_items): only from the student's own finished attempts of
  quizzes that are closed AND released (never a live key); Leitner 1→3 days, mastered after 3 right in a row (owner 2026-12-08); server-checked,
  foreign option fails closed; never touches scores.
- **Quran bookmarks/hifz** (`QuranPersonalService`): signed-in readers' surah/verse numbers only (never text/audio) — the
  owner-approved exception to "the Quran pages store nothing". `QuranMeta::AYAHS` (6236) bounds them. `/quran/mine`
  renders inside the student panel for students (sidebar "আমার কুরআন"), public layout for staff. Hifz button = brain icon.
  **Hifz is per verse (owner 2026-12-11)**: `quran_hifz_ayahs` (one row per memorised verse; the old "up to N" `quran_hifz`
  counts were converted to verses 1..N and the table dropped). The brain button toggles only that verse; "পুরো সূরা মুখস্থ"
  marks/clears all. The surah page has "শুধু মুখস্থ আয়াত" (hides the rest; recitation skips them) and "রিভিশন মোড" (Arabic +
  meaning blurred until the verse is tapped); `?revise=1` (the "রিভিশন" link on /quran/mine) turns both on.
- **Structured data (2026-12-24)**: every JSON-LD block is built by `App\Support\StructuredData` (site graph with the ustaz as a
  Person, breadcrumbs, Book, Course), never typed in a Blade file: Blade compiles a bare `@context` as its own directive, which had
  silently broken every block. `StructuredDataTest` decodes them. Only claim what staff entered (no price, no translator role).
  The surah cards and the surah heading are server-rendered (`QuranMeta::surahs()`, `resources/data/surahs.json`, shared with
  quran-meta.js); names and counts only, the text still comes from the browser. Course / lesson pages without a real description get one
  from facts (`Course::seoDescription()`). `/about` (`AboutController`) shows the full Settings → About bio and is a 404 without one.
  Quran / hadith readers preload the SAME URLs their `load()` fetches: change both together.
  Since 2026-12-27 also: free class (LearningResource), Zakat (WebApplication), about (ProfilePage), homepage FAQ (FAQPage, only the
  questions shown there; no Google rich result any more, it is for AI search), and a registration course's dates and deadline. Search
  titles / descriptions come from `Course::seoTitle()` / `seoDescription()` and the same pair on `Book`; the layout adds the site name
  only when the title does not already end with it. `RedirectIndexPhp` 301s `/index.php/...` to the one real address.
- **SEO / AI search**: sitemap includes /quran + 114 surahs + books; robots explicitly allows AI *search* agents
  (OAI-SearchBot, ChatGPT-User, Claude-SearchBot/-User, PerplexityBot) — training bots are a Cloudflare choice, except `Google-Extended` (Gemini), which our robots.txt allows
  (owner 2026-12-28; it wins over Cloudflare's managed `Disallow: /` because the groups join and Allow wins a tie); `/llms.txt`;
  default share image `public/images/og-default.jpg`; JSON-LD Organization/WebSite (+ BreadcrumbList on surahs); Settings →
  সার্চ ইঞ্জিন holds the Google/Bing verification codes (bare code only, regex-checked).
- **Monthly report** (`MonthlyReportService`, `reports:monthly` on the 1st 08:00, once per month).

## FAQ & student help (owner 2026-12-08)

- `FaqService` is the only writer of `faqs` / `faq_sections` / `faq_votes`. Each answer has a section (nullable → "অন্যান্য")
  and an `audience`: `public` (homepage only), `students` (the student panel's `/help` page only) or `both`. The two read
  scopes are `Faq::forPublic()` and `Faq::forStudents()` (both require `is_published`). Deleting a section keeps its answers.
- The suggested set lives in code (`App\Support\FaqStarter`); admin → FAQ → "add as drafts" copies in only the questions
  not already present, **always unpublished**. Never publish from code.
- Student help (`Student\HelpController`, feature switch `help`): search in the browser (`resources/js/faq.js`: NFC,
  Bengali = Latin digits, every word must match, question hits rank first, hits highlighted), section chips, "most helpful",
  deep links `#faq-{id}`, and "was this helpful?" — one changeable vote per student (`unique(faq_id, user_id)`). Admin sees
  the counts; ≥2 votes with more "no" than "yes" = "needs work". FAQ text is plain, always escaped.

## খেলাঘর — daily games (owner 2026-12-11)

Public `/games` (hub) and `/games/{game}`; students see them inside their panel (sidebar → খেলাঘর), others in the public
layout. Feature switch `games`. Admin → খেলাঘর (`admin.games.index`, any admin) shows today's puzzles WITH their keys and
14 days of play (students and guests counted apart; staff plays not counted).

- **`GameService` is the only writer** of `game_puzzles` / `game_plays`. Each game is a `GameType` class
  (`app/Services/Games`, listed in `GameRegistry::GAMES`) that builds a day's puzzle (`generate`, deterministic for the
  date — so no cron and a race just meets `unique(game, puzzle_date)`), says what the browser may see (`present`) and
  checks ONE round (`check`). A new game = a new class + its registry entry + its partial in `resources/views/games/`.
- **Round by round, server-checked, once.** A round's key reaches the browser only in the reply to that round's answer;
  answers must come in order, a round is never re-answered, only TODAY's puzzle is accepted (a stale page gets 409).
  A malformed or foreign answer fails closed (422). `game_puzzles.answer` is `#[Hidden]`.
- **Practice only**: no points, no `final_score`, no ranking. Streak = consecutive days with any finished game (an
  unfinished today does not break it), derived from `game_plays`, never stored.
- **Players**: a signed-in user, or a guest identified only by the random `game_guest` cookie (40 hex; no IP/name).
  A game sets `guestsMayPlay()`; a guest on a students-only game sees a sign-in card and NO puzzle data.
- **দৈনিক ৫ প্রশ্ন** (`DailyFiveGame`, students only): questions of quizzes that are closed AND released
  (`ReviewService::eligibleQuizIds`) — re-checked on every view and answer, so a live exam's key can never leak (rule 2).
  Avoids questions used in the last 120 days while the bank allows. Exact-set scoring like the exams; key read live.
- **আয়াত চেনো** (`AyahGame`, guests too): stores only verse numbers; the browser fetches text, recitation and meaning
  from Al Quran Cloud (no storage, no proxy — the Quran reader's rule). The verse number must reach the browser, so a
  determined player can look the answer up — accepted, since the game gives nothing. Never picks verse 1, 42:2 or 83:10
  (could belong to several surahs). The answer choices are surah NAMES — never altered Quran text.
- Planned, not built: সীরাত টাইমলাইন and কে আমি? need a content bank the ustaz checks with sources first.

## Student ↔ ustaz messaging

A chat-style thread between a logged-in student and the ustaz side. **Distinct from the public
Ask Ustaz form** (rule 1) — see the note there before touching either.

- **`MessageService` is the only writer** of `conversations` / `messages`. One conversation per
  student (`conversations.user_id` is unique), so "the thread" is unambiguous from either end.
- **Sides are derived from data, never from roles.** A message is the student's when
  `sender_id === conversations.user_id`, and the ustaz's otherwise. Read/unread logic depends on
  that comparison alone, so it stays correct no matter which admin replies.
- **The ustaz side is a SHARED inbox** gated by `perm:messages.view` (every admin holds it via the
  admin role today; revoking the permission narrows it without a schema change). The first admin to
  open a thread marks it read for all of them — deliberate, so a question is not eternally "new".
- **Unread is derived** from `messages.read_at`, never a counter column: there is no cached total to
  drift. The sidebar badge comes from `MessageService::unreadCountFor()`.
- **No WebSockets** (no queue worker; `BROADCAST_CONNECTION=log`). The thread **polls every 10s**,
  the same approach as the live exam screen. Do not add a broadcast driver expecting cPanel to run one.
- **Student routes carry no conversation id** — the thread is always resolved from the authenticated
  user, so there is nothing to tamper with. Admin routes address a thread by id behind the permission.
- **Bodies are plain text and always escaped** (`{{ }}` / `x-text`), never HTML or Markdown: both
  sides are untrusted authors. `MessagePresenter` allow-lists what reaches the client (id, body,
  author name, timestamp, side) — never a sender's email, phone or roll.
- **Thread deletion is real** (messages cascade) and is the ustaz's call. The *fact* is audited
  (`message.thread_deleted` with a count); the message bodies are deliberately never copied into
  the audit payload.

## Feedback forms

A Google-Forms-style survey the ustaz sends to students (`feedback_forms` → `feedback_questions` →
`feedback_options`; submissions in `feedback_responses` → `feedback_answers` → `feedback_answer_options`).
Admin builder/results under `perm:feedback.manage` (`Admin\FeedbackController`); students answer at `/feedback`.

- **Two writers only.** `FeedbackFormService` owns structure + status (create/update/open/close/duplicate/
  delete, audited `feedback.*`); `FeedbackResponseService` owns submissions and the results `report()`.
- **Lifecycle:** `draft` (staff only, students get 404) → `open` → `closed`. Open is window-governed by the
  server clock (`closes_at` optional, no cron): `FeedbackForm::isOpenAt()` / `effectiveStatus()`. Opening
  notifies every ACTIVE student who has not answered (bell, upserted per form); reopening does the same.
- **Audience** (`feedback_forms.audience`): `all` (every active student), `course` (active students enrolled in
  `course_id` via `course_user`), or `selected` (`feedback_form_recipients`). `FeedbackForm::scopeAddressedTo()` (is this
  form for me?) and `FeedbackForm::audienceQuery()` (who is it for?) are the ONLY two definitions — the student list,
  badge, dashboard card, form page (404 otherwise), submit guard, notifications, reminders, non-responders and the
  response rate all go through them. Widening an open form's audience notifies only the newly addressed students.
  A student who already answered keeps seeing the form even if the audience later excludes them.
- **Course enrolment** (`course_user`, `CourseEnrollmentService`, admin `courses/{course}/students`, perm
  `courses.manage`) exists to address a course's students. It gates lessons and official exams ONLY for students whose
  `users.course_access = enrollment` (self sign-ups; staff can switch it on the student edit form) —
  `User::canAccessCourse()` is the one rule (lesson page, exam list/start in `QuizAttemptService::startOfficial`,
  dashboard suggestions, exam notifications). Everyone else keeps every course open. Practice, results, leaderboards,
  amol, messages and feedback are never gated. Such students apply per course (`course_enrollment_requests`, one row
  per student+course, a rejected one may re-apply); staff approve/reject at admin `enrollment-requests` (bell + email
  both ways), approval enrols through this service. "Add exam participants" enrols everyone with an official attempt
  on that course's quizzes.
- **Templates:** "new form" opens a gallery — blank, the built-ins in `FeedbackTemplates::builtIn()` (Bengali content
  in code), and admin-saved `feedback_templates` rows ("save as template" on a form). A template only pre-fills the
  builder (`?template=key` / `saved-{id}`); nothing is stored until the admin saves.
- **ONE share link (owner decision 2026-12-05): `/f/{slug}`** (shortened from `/form/`, which now 301-redirects) is the only link the admin page shows. `is_public` now means
  "anyone may answer without logging in"; an **anonymous form is always `is_public`** (`FeedbackFormService` forces it on
  create/update/duplicate; the builder shows the switch on and locked). Guests on such a form get the no-login form rendered
  right at `/f/{slug}`; on a students-only form they are sent to login. A logged-in student addressed by the form (or who
  already answered) gets the student page; one outside the audience gets the no-login form if there is one. An old `/f/{token}`
  link (same path; matched only when no slug matches) still works for links already sent, but is no longer shown.
- **Public link** (`is_public` + 10-char `public_token` — older 32-char tokens still route, `/f/{token}`, `PublicFeedbackController`): anyone may answer
  while the form is open — name plus phone or email first, except on an anonymous form where nothing identifying is
  asked or stored. Responses have `user_id = NULL`, `source = public` and the respondent's details. Honeypot field
  `website` + `throttle:10,10` per IP; a session flag shows "already answered" on refresh (not a hard limit — there is
  no identity to enforce one). Drafts and switched-off links 404. "Make a new link" rotates the token. Public answers
  appear in results/CSV (marked "লিংক থেকে") but are excluded from the students' response rate.
- **Share link slug** (`feedback_forms.slug`, `/f/{slug}`, `FeedbackShareController`): **English-only** by owner
  decision (a Bengali URL becomes %E0%A6… when copied). Built on create by `Slug::latin()` (Bengali transliterated,
  word-final inherent "a" dropped, ≤60 chars, `-2` on collision); staff may rename it (a–z, 0–9, "-"; Bengali refused,
  a taken name refused not suffixed; empty = back to the automatic name). It holds no form itself — it routes: guest → login (session `login_feedback` names the form
  and offers the public link if one is live) → back to the link via `url.intended`; student → `student.feedback.show`
  (which shows the form or "already submitted"), or the list with a message if not in the audience; staff → results
  (edit while draft). Drafts 404 for students/guests. `EnsurePasswordChanged` stores the intended URL so a forced
  password change also lands on the form.
- **Editing after responses (owner decision 2026-11-29)**: the builder stays editable; `FeedbackFormService::
  syncQuestions()` updates rows IN PLACE by posted id (never delete + recreate — that would wipe answers), so a
  spelling fix keeps every answer. Once a question has answers (`structureLocked()` = the form has any): its
  type is frozen except single → multiple; "Other" stays on while "other" answers exist; adding options/questions
  is fine; deleting an answered option/question deletes those answers (an answer left with no pick/text/rating
  is removed too). The builder shows per-question/per-option answer counts (`answerCounts()`), warns "fix spelling,
  don't change the meaning" on edited answered text, and confirms answered deletes with the count via the layout's
  confirm modal (`app-confirm` event with an `action` callback). A posted id that is not this form's row fails
  closed. Edits after responses are audited as `feedback.structure_edited` (counts only). `is_anonymous` stays frozen.
  **Answer-safety guards (owner: submitted answers must never change by accident):** a question list without the
  builder's `builder_sync` marker (e.g. a page opened before this release) is IGNORED on a form with responses;
  clearing a saved option's text is refused, never treated as a delete; if responses arrived after the page loaded
  (`responses_seen` ≠ current count) a save that would remove answers is refused; saved yes/no options are never
  replaced. `FeedbackAnswersSafetyTest` snapshots every answer row (student, link, anonymous) around each action —
  keep it passing.
- **Submissions are validated server-side against the stored questions** — required answers, rating 1–5,
  text length caps, and every option id must belong to THAT question (fail closed, like `saveAnswer`).
  One response per student per form (`unique(feedback_form_id, user_id)` is the final guard); no editing
  after submit. Answers are plain text, always rendered escaped.
- **Anonymous forms** still store `user_id` (only to enforce one response each) but the results page, the
  individual view and the CSV never show a name or roll. That is why `is_anonymous` is frozen with the
  structure — flipping it after responses would expose people who answered under the promise of anonymity.
- **"Respondent's choice" identity (owner 2026-12-06):** the builder's one `identity_mode` choice is named | anonymous |
  optional. Optional = `is_anonymous` + `identity_optional`: each respondent picks "stay anonymous" (default) or "give my
  identity" (name required; roll, father's name, phone, email optional) — stored in the response's `respondent_*` columns
  ONLY when they chose it (`FeedbackResponseService::volunteered()`), never filled from the account, so results/CSV show a
  name only where the person typed one. `identity_default_given` (builder: "which choice is selected at first") only preselects the choice. Because nothing is derived from accounts, an anonymous form WITH answers may switch
  to/from optional; anonymous ↔ named stays frozen.
- **Question types:** single (radio), multiple (checkbox), dropdown, yes_no, rating (1–5 stars), scale (1–10),
  short_text, paragraph. Yes/No always gets the two fixed options `হ্যাঁ`/`না` server-side (posted options ignored).
  Rating and scale share `rating_value`; `FeedbackQuestion::maxValue()` is the bound.
- **"Other: ____"** (`allow_other`, radio/checkbox only — never dropdown): the student posts `other` as a choice
  plus `other[question id]`; the text is stored in `feedback_answers.text_value` beside any picked option ids.
  "Other" without text, or on a question that does not allow it, is refused.
- **Results:** single/dropdown/yes-no → donut + legend, multiple → bars (percentages can exceed 100), rating →
  average + 5…1 distribution, scale → 1–10 histogram + average, text → list, "other" texts in a fold-out.
  Percentages are of students who answered that question.
- **Non-responders & reminders:** `FeedbackFormService::nonRespondersQuery()` (active students without a
  response) is the one definition. The results page lists them by name — but on an anonymous form only the
  count (listing non-responders would reveal the responders). `remind()` pings only them, only while open,
  at most once per `REMIND_COOLDOWN_MINUTES` (60), audited `feedback.reminded`. `feedback:send-reminders`
  (scheduler, every 10 min) sends ONE automatic "last chance" reminder per deadline when a form closes within
  24 h — `closing_reminder_sent_at` is claimed with a conditional update first (no double send) and reset
  when `closes_at` changes. All reminders upsert the same bell row per form.
- **Admin dashboard widget** lists open forms (closing soonest first) with answered / active students.
- **Homepage hero (owner 2026-12-07):** heading = `hero_title_pre` + green underlined `hero_title_emphasis`, then
  `hero_subtitle` — each editable per language in Settings → General (`hero_*_bn` / `hero_*_en`; empty = the lang default,
  `PublicController::heroText()`). The two buttons are Login (Dashboard when signed in) and Al-Quran (`.hero-cta-*`).
- **Homepage invite (owner 2026-12-06):** while a form is open, the homepage hero shows a solid brand card linking to
  its `/f/{slug}` (`PublicController::openFeedbackForms`, max 2, closing soonest first): guests/staff see public or
  all-students forms; a signed-in student sees forms addressed to them or public, minus ones they answered. The hero no
  longer repeats the login/dashboard button (it is in the header).

## Daily amol tracker

"দৈনন্দিন আমলনামা" — a digitised version of the institution's paper daily-deed checklist
(`দৈনন্দিন আমলের রুটিন.pdf`: fajr sunnah, five takbir-e-oola, witr, morning/evening adhkar, …).

- **`AmolService` is the only writer** of `amol_entries` / `amol_day_notes`. The checklist itself
  (`amols`) is a seeded catalog (`AmolSeeder`), not admin-editable UI at this stage.
- **A checkmark can only ever be written for TODAY.** `AmolService::toggle()` takes no date
  argument — it always resolves the server's current Dhaka date itself (`APP_TIMEZONE=Asia/Dhaka`
  is PHP's default timezone app-wide, so `CarbonImmutable::now()` already IS Dhaka time). Once a
  day has passed there is no code path that can still mark it, by construction, the same
  "never trust a client-supplied … elapsed time" posture the exam timer uses. Viewing a past date
  is fine (`AmolDate::resolve()` clamps a `?date=` query param, never trusting it blindly, and
  clamps any future date back to today); the checklist for a non-today date is rendered read-only
  (`<x-amol.item-row :editable="false">`, a `disabled` button — inert by construction, not by a
  click handler that could be forgotten).
- **Student routes carry no entry id** — a toggle is always the authenticated student's own row
  for today, so there is nothing to tamper with. `PUT /amol/{amol}/toggle` only ever needs the
  deed id.
- **Ustaz board (`admin.amol.index`, owner 2026-12-07)**: every ACTIVE student with the chosen day's filled % (today by
  default, `?date=` clamped like the student side), a 7-day trend and whether that day already has a comment —
  `AmolStatsService::overview()` (three grouped queries for the whole list, never one per student). Summary tiles double
  as filters (full / partial / not started / commented); sort by roll, most, least or 7-day average.
- **Comment from the board (owner 2026-12-07)**: each board card's "মন্তব্য দিন" unfolds a box that saves through the same
  `admin.amol.note` route as JSON (`amolBoardNote` in app.js) — same `AmolService::saveNote()`, same notification.
- **The ustaz side never writes a checkmark**, only a per-day NOTE (`AmolDayNote`, one per
  student+date, `unique(user_id, date)`). Unlike entries, a note may be saved for ANY date — the
  ustaz reviews after the fact — validated `before_or_equal:today` server-side regardless.
- **Ustaz access is permission-gated** (`perm:amol.view`), same pattern as messaging: the admin
  role holds it today, and it can be narrowed to specific admins later without a schema change.
- **`amol.label` is Bengali content and is never localised** (same rule as a lesson title) — only
  the surrounding chrome (`lang/*/amol.php`) is bilingual.
- **The five daily prayers group into dropdowns.** `amols.group` clusters a prayer's sunnah/
  namaz/takbir-e-oola sub-items (e.g. `fajr`); `Amol::partition()` is the SINGLE place that
  splits a checklist into `GROUP_ORDER` groups + the ungrouped rest — both the student and admin
  views call it, so the grouping rule never drifts between them. A group's dropdown is a native
  `<details>` (no JS needed to open/close it); group labels are chrome (`amol.group_*` keys), not
  content, since they are just structural section headers.
- **`AmolDayNote.seen_at`** drives the "আমলনামা" sidebar badge (unseen count = notes with
  `seen_at IS NULL`). `AmolService::saveNote()` resets it to null on every save, including an
  edit to an existing day's note — a revised comment re-surfaces as new. Viewing that specific
  date (`Student\AmolController@index`) is what clears it, the same read-on-open pattern as
  the message thread.

## Bell-icon notifications

A cross-feature feed (`app_notifications`, `AppNotification`, `NotificationService`), shared by
both roles via one `NotificationController` and rendered by `x-layout.notification-bell` in the
common header (`x-layout.app`) — never a role-specific copy.

- **`NotificationService::notify()` is the only writer.** Deliberately named `app_notifications`,
  not `notifications` — Laravel's own `Notifiable` trait (already on `User`, unused elsewhere)
  expects a `notifications` table with a different (polymorphic, uuid) shape; a same-named table
  here would collide with that convention.
- **The whole text is readable from the bell (owner 2026-12-22)**: the body is stored up to 490 characters (a push is cut at 140); a row
  cut in the list shows in full under the mouse (`data-peek` / `data-peek-text`, app.js + `.peek-tip`), and touch screens show it whole.
- **Upserted by `(user_id, subject_type, subject_id)`, not inserted per event.** Three quick
  messages in one conversation, or two saves of the same day's amol note, refresh ONE row (latest
  title/body/`updated_at`, `read_at` reset to null) instead of piling up duplicates. A
  notification with no natural subject always gets its own fresh row.
- **Fan-out today:** a student's message pings every admin holding `messages.view` (computed via
  `hasPermission()`, so `super_admin` is included correctly even though it carries no explicit
  grant); an ustaz reply pings that one student; an amol day-note save pings that one student.
  Toggling an amol checkbox notifies no one — only the day's NOTE is notifiable.
- **A shared inbox still gets independent feeds.** When one admin opens a conversation,
  `markReadForSubject()` clears only THAT admin's own row — a colleague who has not opened it
  yet still sees it as unread. Each admin fanned out to on send got their own upserted row.
- **Opening the thing IS the read action**, wired at the same call sites that already mark the
  feature's own read-state: `Student\MessageController@index/poll`, `Admin\MessageController@show/
  poll`, `Student\AmolController@index`. There is also `GET /notifications/{id}/open`, which
  marks read then redirects to the stored `url` — a deliberate, low-risk exception to "GET never
  mutates," matching this app's existing precedent for read-on-view.
- **No WebSockets** (see the messaging section above) — the bell polls `GET /notifications/poll`
  every 25s for the unread count AND a fresh recent list, so an already-open dropdown updates too.
- **Ownership is checked per action**, not by role: `open`/`destroy` `abort_unless`
  `$notification->user_id === $request->user()->getKey()`. Deletion (`NotificationService::
  delete()`) is real and Facebook-style — removing it from your own feed only, never anyone else's.
- **`title`/`body` are plain Bengali text, always rendered escaped**, same posture as a message
  body — never HTML or Markdown.

## Prayer times, amol stats, exam notifications, self-service reset, analysis, shuffling

- **Prayer times are computed offline by `PrayerTimeService`** (solar position, no API), from the
  same `calendar_latitude/longitude/timezone` settings CalendarService uses, so Maghrib IS the
  sunset the Hijri rollover uses. Method = Karachi 18°/18° + Hanafi Asr by default; angles and
  Asr factor are `prayer_*` settings. Shown on the student amol page (card + per-prayer group
  headers). Never hard-code a time; freeze `now` in tests.
- **Amol streaks/monthly chart come from `AmolStatsService`** — read-only, derived on demand from
  `amol_entries` (nothing stored/cached). "Full" streak = every active deed done; "active" streak
  = at least one. An unfinished today never breaks a streak.
- **Exam reminders / result notices: `ExamNotificationService`** (`exams:send-notifications`, every
  5 min via the existing `schedule:run` cron, no worker). Nothing when an exam is published (owner 2027-01-02). Kinds `exam_soon` (24 h before; skipped
  when under 2 h are left), `exam_hour` (1 h before); moving the exam's times clears them (`forgetReminders`);
  `exam_closing` (closes ≤3 h, students who have not started), `results` (released within 3 days,
  students with a finished attempt). Once-only via `notification_deliveries` (unique
  user+quiz+kind); bell copy for everyone, email only if the student has an address and
  `users.notify_by_email`. Capped per run; a failing mailbox is logged and never retried forever.
  Emails never contain a score.
- **Self-service password reset** (`PasswordResetController`, `/password/forgot`): a 6-digit code
  (`EmailCodeService`) goes only to the address already on the account (typed roll or email), the response is
  identical for unknown / no-email / suspended accounts, IP-throttled; a reset drops sessions + remember tokens
  and applies `User::passwordRule()`. (The old emailed reset LINK is gone.)
  **Two steps (owner 2026-12-06):** `password.reset` first shows ONLY the code box (`password.reset.verify` →
  `EmailCodeService::check()`, which counts wrong guesses but does not use the code up); only a checked code (or a
  mail link) opens the new-password + confirmation step, which consumes the code with `verify()` and sends the
  student to login. A password posted before the code was checked is never accepted.
- **Question analysis** (`QuestionAnalysisService`, admin `quizzes.analysis`, perm `results.view`):
  each student's best finished official attempt; uses stored `is_correct`, so it follows regrades.
- **Per-student order** (`quizzes.shuffle_per_student`, official attempts only): derived from the
  attempt id in `ExamAttemptPresenter` (nothing stored, stable across reloads). Scoring is by option
  id; review/answer sheets always use the authored order. The flag is frozen once official attempts
  exist.
