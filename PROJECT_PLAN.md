# PROJECT_PLAN.md — Masud Alimi Islamic Learning & Examination Platform

**Status:** Through Phase 10B staging verification. Domain hardening, authentication, the design system, the student &
admin management interfaces, the **quiz builder + CSV/XLSX importer**, the **secure live OFFICIAL
exam**, the **post-exam & practice ecosystem**, and now the **public knowledge platform** — an
upgraded homepage, a Blog/Fatwa/Q&A CMS (Markdown, sanitised) with SEO + sitemap + robots, admin
notices with a server-time window, the **email-only Ask Ustaz** form (no persistence), a decimal-safe
**Zakat calculator**, and a centralised **CalendarService** (Gregorian / Bangladesh-revised Bangla /
tabular Hijri with sunset rollover + admin offset) — are built and tested. Phase 10 tooling is built;
a partial real quiz export and an 856-row legacy result export have been inspected in a MySQL scratch
database. Production student/result imports and the cPanel cutover have not started.

**Last updated:** 2026-08-18

---

## 1. Scope of this document

This is the living plan and audit record. Section 11 tracks what is actually built versus what is
still outstanding. Nothing is marked done here unless it exists in the repository and has been run.

Companion documents:

| File | Purpose |
|---|---|
| `DATABASE_SCHEMA.md` | Normalised MySQL schema, indexes, invariants |
| `MIGRATION.md` | How legacy data moves into the new schema, and what cannot be reconstructed |
| `SECURITY.md` | Threat model, the vulnerabilities found, mandatory rules |
| `DEPLOYMENT.md` | cPanel deployment runbook |
| `CLAUDE.md` | Conventions for future engineering sessions |

---

## 2. Legacy system as found

Two files constitute the entire production application:

```
masudalimi.html   162,644 bytes   1,964 lines   single-file SPA (vanilla JS, no build step)
quiz-api.php        4,051 bytes      95 lines   single-file PHP/PDO endpoint
```

Both have been preserved byte-identically in `legacy/` (SHA-256 verified). The originals at the
repository root are untouched — the live site continues to run on them until cutover.

### 2.1 Runtime architecture

```
Browser (masudalimi.html)
  ├── Google Sheets gviz JSON ──► quiz questions + answer key + schedule + password
  ├── Google Sheets gviz JSON ──► student roll / name / guardian / PLAINTEXT PASSWORD
  └── quiz-api.php ─────────────► cPanel MySQL  (table: quiz_submissions)
```

There is no server-side application logic beyond an insert and a select. Every rule that matters —
authentication, scoring, eligibility, timing — is enforced in client-side JavaScript only.

### 2.2 Data sources

**Quiz workbook** (`15xgI5Q8...GnWY`) — one tab per quiz, plus a `Live` tab holding the currently
running exam. 23 columns, A–W:

| Col | Idx | Meaning | Col | Idx | Meaning |
|---|---|---|---|---|---|
| A | 0 | Question | N | 13 | Correct Answer |
| B–M | 1–12 | Option 1 … Option 12 | O | 14 | Timer (seconds) |
| | | | P | 15 | Password |
| | | | Q–T | 16–19 | Start Date / Start Time / End Date / End Time |
| | | | U | 20 | Exam Name |
| | | | V | 21 | Leaderboard Password |
| | | | W | 22 | Mega Question (custom marks) |

Config is read from the **second** row (index 1) when any of O/P/Q/R/U are populated there,
otherwise from the first row. Questions start from that same row onward, filtered to rows with a
non-empty column A that is not the literal header `Question` / `প্রশ্ন`.

**Student workbook** (`18Ua7znB...Daxz`) — `Roll No.`, `Name`, `Father's/Husband's Name`,
`Password`. Fetched **into the browser in full, in plaintext**, on every login attempt.

### 2.3 Behaviour worth preserving

These are the parts of the legacy UX that work well and must survive the rebuild:

- **Multi-answer questions.** Correct Answer accepts `1`, `1, 2`, `1, 2, 3`. Scoring is exact-set
  match — partial credit is never awarded.
- **Mega questions.** Column W overrides the per-question mark (1 → 5, 10, …). Deliberately hidden
  during the live exam (`megaWrapperClass = ''`) and only revealed in review, so students are not
  steered toward high-value questions. **This behaviour is intentional and must be kept.**
- **Bengali numeral tolerance.** Roll numbers, passwords, correct-answer values and mega marks are
  all run through `parseBanglaNumber()` so `২` and `2` are equivalent.
- **Bengali option labels** ক, খ, গ, ঘ … up to 12 options.
- **Flexible sheet date parsing** — `Date(y,m,d)` objects, `YYYY-MM-DD`, and `DD/MM/YYYY`, plus
  12/24-hour times with am/pm.
- **Three-calendar widget** — Hijri, Bangla (Pohela Boishakh anchored, Bangla Academy month
  lengths, leap-year aware), and Gregorian, all rendered in Bengali numerals for Asia/Dhaka.
- **Resume after reload** via `localStorage`, keyed on an expiry timestamp.
- **Submit-locks-answers** — once জমা দিন is pressed, `isLocked` prevents further edits.
- **Countdown states** — waiting / running / ended, with the button restyled per state and a
  Telegram link surfaced once the quiz closes.
- **Leaderboard PDF export** via html2canvas + jsPDF, with a dynamically sized long page.
- **Submission serial** — chronological order of submission per quiz, shown alongside rank.
- **Results embargo** — leaderboard and answer key are withheld until `GLOBAL_END_TIME`.
- **Practice mode** on archived quizzes, which skips the payment prompt and does not submit.
- **Dark mode**, respecting `prefers-color-scheme`.

### 2.4 Scoring and ranking rules (to be reproduced server-side)

```
per question:  selected set == correct set  →  award q.points (default 1)
               otherwise                    →  award 0        (no partial credit)
ranking:       score DESC, then timeTaken ASC
serial:        chronological submission order, numbered per quiz
```

---

## 3. Security audit of the legacy system

Full detail and remediation rules are in `SECURITY.md`. Summary of what was found:

| # | Severity | Finding |
|---|---|---|
| L1 | **Critical** | Live MySQL username, database name and password are hard-coded in `quiz-api.php` (lines 16–19). The file is in the web root. **These credentials must be rotated.** |
| L2 | **Critical** | The entire student table — roll, name, guardian and **plaintext password** — is served from a publicly-readable Google Sheet and downloaded into every visitor's browser. Anyone can harvest every student credential. |
| L3 | **Critical** | The answer key (`correctIndices`) is shipped to the browser with the questions **while the exam is live**. Any student can read the answers from DevTools. |
| L4 | **Critical** | The score is computed in JavaScript and POSTed. `quiz-api.php` stores whatever number it receives. Any student can submit any score for any name, on any quiz. |
| L5 | High | `quiz-api.php` has no authentication, no CSRF protection, and `Access-Control-Allow-Origin: *` — it is a fully open write endpoint. |
| L6 | High | Raw `PDOException` messages are returned to the client, leaking schema and connection detail. |
| L7 | High | Nothing prevents duplicate submissions. No unique constraint, no attempt record, no idempotency key. |
| L8 | Medium | The quiz password (col P) and leaderboard password (col V) are parsed from a public sheet — they are not secrets. |
| L9 | Medium | Identity is self-asserted: the client posts `roll`/`name`/`guardian` as free text. Nothing binds a submission to a verified account. |
| L10 | Medium | `quiz_submissions.quiz_id` is populated inconsistently (see §4.1), so historical results cannot be reliably grouped. |
| L11 | Low | Connection uses `charset=utf8` (3-byte) rather than `utf8mb4`, so 4-byte characters are corrupted. |

L1–L4 mean the current leaderboard **cannot be treated as trustworthy competition data.** This is
recorded here because it affects how legacy results should be presented after migration (§5.3).

---

## 4. Data-integrity findings

### 4.1 `quiz_id` is ambiguous in the legacy table

The same column carries two different kinds of value depending on how the quiz was taken:

- A **live** submission stores `state.quiz.quizId = QUIZ_NAME_FROM_SHEET` — the free-text *Exam
  Name* from cell U2, e.g. `সীরাত`.
- The **archive leaderboard** filters by the derived slug, e.g. `seerat-24`.

So a historical row for Seerat-24 may be stored under `সীরাত` but is looked up under `seerat-24`.
The legacy UI papers over this with a three-way `||` comparison in `renderLeaderboard()`. Any
migration must therefore build an explicit mapping table from the distinct `quiz_id` values
actually present in the production database — this cannot be derived from the source files alone.
**Requires a database export to resolve.** See `MIGRATION.md` §4.

### 4.2 Course catalogue gaps

All 42 hard-coded lessons were extracted programmatically to
`legacy/extracted/course-data.json` (no manual transcription). Counts:

| Category | Lessons | Titles present |
|---|---|---|
| seerat | 25 | সীরাত-০১ … সীরাত-২৫ |
| halakah | 14 | হালাকাহ-০১…০৫, ০৭…১৫ (**০৬ absent**, explicitly commented as omitted) |
| jummah | 3 | জুমার বয়ান-০১ … ০৩ |
| tafsir | **0** | — |

Inconsistencies to resolve with the site owner **before** seeding:

1. **`tafsir` has a category filter button on the homepage but zero lessons.** The quiz workbook
   contains a `tafseer-1` tab. Either the Tafsir lessons were never added to the HTML, or the
   course has not started. Content is missing and cannot be invented.
2. **Quizzes exist beyond the lesson list.** The workbook has `Seerat-27`, `seerat-26`; the HTML
   stops at সীরাত-২৫. Two quizzes have no corresponding lesson record.
3. **হালাকাহ-০৬ is missing** from lessons; if a `halakah-6` quiz tab exists it will have no lesson.
4. **22 of 42 lessons** carry the placeholder description
   *"এই ক্লাসের বিস্তারিত তথ্য ও কুইজ শীঘ্রই আপডেট করা হবে।"*
5. **Every one of the 25 resource entries has `url: "#"`** — no resource link has ever been set.
   The labels (book name and author) are real and worth keeping; the URLs are not.
6. **17 lessons have no resources at all**; only 7 have a syllabus; only 2 have a summary.
7. **Halakah and Jummah lessons have no real date** — `date` is the literal string `সংগৃহীত`
   ("collected"). Only the 25 Seerat lessons have parseable dates (০২ জানুয়ারি ২০২৬ → ১৭ জুলাই ২০২৬).
8. Dates and durations are **display strings in Bengali numerals**, not machine values
   (`"২ ঘণ্টা ১৫ মিনিট"`). Both a parsed value and the original label will be stored — see
   `MIGRATION.md` §5.

None of these are invented data. Where content is genuinely absent it stays absent and is reported.

### 4.3 Unicode normalisation

Bengali য়, ড়, ঢ় each have a precomposed form (U+09DF, U+09DC, U+09DD) and a decomposed form
(base + nukta U+09BC). They render identically but compare unequal. The legacy file happens to be
internally consistent, so this is **not** a live bug — but text authored in Google Sheets will not
reliably match text authored elsewhere. **The importer must NFC-normalise every incoming string
before comparison or slug derivation.** (Note: NFC *decomposes* these Bengali codepoints, because
they carry composition exclusions — so normalising can make a string longer. That is correct.)

---

## 5. Target architecture

### 5.1 Stack

```
Laravel 13 (PHP 8.3+)      Blade + Alpine.js (+ Livewire where it earns its place)
MySQL 8 / MariaDB 10.4+    utf8mb4_unicode_ci                  Asia/Dhaka
Tailwind CSS via Vite
```

**Hosting note:** Laravel 13 requires **PHP 8.3+**. This must be confirmed available in cPanel
before deployment (`DEPLOYMENT.md` §1). PHP 8.2 left security support in December 2025, so 8.3 is
the correct floor regardless — but if the host cannot provide it, pinning to an older Laravel is a
decision to take deliberately, not a silent workaround.

No SPA framework. No Node runtime in production — assets are compiled locally and the built
`public/build` directory is uploaded. Chosen to match the stated cPanel constraint.

### 5.2 Non-negotiable server-side rules

These follow directly from the audit and are enforced in code, not convention:

1. The answer key is **never** serialised into any response while an official attempt is open.
   Question payloads expose id, body, options and display metadata only.
2. Scores are computed **only** by `QuizScoringService` on the server, from rows stored in
   `quiz_answers`. No score is ever accepted from a request.
3. Server clock is authoritative for start, expiry and result release. The browser timer is
   presentation only, and every write is re-checked against `now()` server-side.
4. Point debit and attempt creation happen in **one** database transaction with a row lock on the
   user; resuming an existing attempt never debits again.
5. Identity comes from the authenticated session. `user_id` is never read from the request body.

### 5.3 Legacy results are marked, not laundered

Because of L2–L4, historical scores were verifiable by nobody. Migrated rows are flagged
`is_legacy_import = true, answer_details_available = false` and the student result screen states
plainly that the detailed answer sheet does not exist for those exams. No fabricated answer rows
are ever created. Whether legacy results should count toward the cumulative leaderboard is a
decision for the site owner (§12, D3) — the schema supports either choice via a per-attempt
`counts_toward_cumulative` flag.

### 5.4 Module map

```
Domain/Identity      users, roles, permissions, sessions, password reset
Domain/Points        PointService  · ledger · admin grants · balance invariant
Domain/Catalog       courses, lessons, resources, search & filter
Domain/Quiz          QuizBuilder · QuizImportService · QuizAttemptService
                     QuizScoringService · QuizRegradeService · LeaderboardService
Domain/Content       posts (blog/fatwa/Q&A), notices, settings
Domain/Support       CalendarService (Hijri sunset rollover), ZakatCalculator,
                     AskUstazMailer (no persistence), AuditLogger
```

---

## 6. Ask Ustaz — persistence prohibition

Submissions are validated, rate-limited, honeypot-checked and **emailed only**. There is no
`ustaz_questions` table, no queue payload retained after send, and the question body is not written
to the application log. The recipient comes from `config('mail.ustaz_address')`, backed by
`USTAZ_EMAIL` in `.env`. This is a hard requirement and is called out in `CLAUDE.md` so it is not
"helpfully" added back by a later session.

---

## 7. Hijri date handling

The legacy widget subtracts a flat 24 hours from the current time before formatting with
`islamic-umalqura`, which is a blunt approximation of Bangladesh moon sighting.

Replacement: compute Dhaka sunset for the current date astronomically; the Hijri day advances at
sunset rather than at midnight. On top of that, an admin-configurable offset of −1 / 0 / +1 days is
applied and stored in `settings` (`hijri_offset_days`), because local moon sighting can differ from
any algorithmic calendar. Both the sunset calculation and the offset are unit-testable and the
offset is surfaced in the admin panel with the last-changed date.

---

## 8. Point system replaces the Hadia prompt

The "কুইজ ফি জমা দিয়েছেন কি?" self-declaration modal is removed entirely — it enforced nothing.

Replacement: each quiz carries `point_cost` (default 1). Starting an official attempt debits the
balance inside the attempt-creation transaction and writes a `point_transactions` row. Admins grant,
deduct and bulk-grant points with a mandatory reason. Balance is derived from the ledger, with a
cached `users.points_balance` maintained in the same transaction and a
`points:verify-balances` console command to detect drift.

---

## 9. Testing strategy

Critical paths that must be green before any module is called complete:

- **Auth** — valid / invalid login, suspended user rejected, forced password change intercepts.
- **Points** — grant, deduct, insufficient balance blocks start, resume does not re-debit,
  failure inside the transaction rolls back both sides.
- **Quiz lifecycle** — before start, active, expired; multi-answer; custom marks; unauthorised
  attempt; duplicate submit is idempotent; autosave; resume.
- **Scoring** — exact-set match, wrong answer, partial selection scores zero, unanswered scores
  zero, mega marks applied.
- **Regrade** — answer key change recalculates, manual adjustment survives, leaderboard updates.
- **Practice** — no debit, no leaderboard effect, no cumulative effect.
- **Authorisation** — student cannot reach admin routes; role gates enforced.

---

## 10. Implementation order

| Phase | Contents | State |
|---|---|---|
| 0 | Inspection, audit, schema, migration strategy, legacy preservation | **Done** |
| 1 | Laravel scaffold, `.env.example`, local toolchain | **Done** (base layout / design tokens outstanding) |
| 2 | Migrations, models, factories, roles/permissions seed | **Done** |
| 3 | Auth, student accounts, admin student manager | **Done** (login, forced password change, roles/permissions, student CRUD + CSV/XLSX import) |
| 4 | Point ledger + admin point manager | **Done** (grant / deduct / bulk, ledger views) |
| 5 | Courses / lessons + catalogue UI + course seeder from extracted JSON | **Done** (student archive + admin course/lesson CRUD with inline resources) |
| 6 | Quiz builder, CSV/XLSX importer with row-level validation | **Done** (quiz admin, question builder, scheduling/publish, preview, duplicate, legacy CSV/XLSX importer, student `/exams` listing foundation) |
| 7 | Quiz engine UI: eligibility, transaction, autosave, resume, submit | **Done** (secure live official exam: start/resume, per-question autosave, authoritative server timer, expiry finalisation + `attempts:finalize-expired` sweep, released-score summary) |
| 8 | Results, answer sheets, leaderboards, cumulative leaderboard | **Done** (student `/results` + release-gated answer sheets; per-quiz + overall leaderboards via `LeaderboardService`) |
| 9 | Regrading + manual score adjustment + audit log | **Done** (`QuizRegradeService` preview/apply; `ScoreAdjustmentService`; `score_adjustments`/`regrade_runs`/`regrade_entries` + audit events) |
| 10 | Practice mode | **Done** (free, untimed, unranked, repeatable; safe-key availability rule; immediate review) |
| 11 | Blog/Fatwa CMS, notices, settings | **Done** (Markdown CMS + categories + SEO/sitemap/robots; admin notices with server-time window; `SettingService` + general/zakat/calendar admin) |
| 12 | Ask Ustaz (email-only), Zakat calculator, calendar service | **Done** (email-only Ask Ustaz with no persistence; decimal-safe `ZakatCalculatorService`; `CalendarService` — Gregorian/Bangla/Hijri + sunset rollover) |
| 13 | Legacy data migration + verification | **Tooling done; partial real-data staging dry-run complete** (production imports blocked by student export, complete quiz mapping/content, hosting inputs, and authority) |
| 14 | Accessibility pass, responsive QA, performance pass | Not started |

---

## 11. Honest status

### Built, run and verified in this repository

**Legacy preservation & extraction**
- `legacy/` — byte-identical copies of both originals (SHA-256 checked).
- `legacy/quiz-api.reference.php` — redacted, committable copy with the vulnerabilities annotated.
- `legacy/extracted/course-data.json` — all 42 lessons extracted programmatically; Bengali preserved
  exactly, NFC-normalised slugs derived for all 42.
- `.gitignore` verified: the only two files containing the legacy secrets are both excluded.

**Application foundation**
- Laravel 13.25 on PHP 8.3.33 (side-by-side runtime; XAMPP untouched), Composer 2.10.2.
- Full schema — **31 tables, all `utf8mb4_unicode_ci`**. Bengali + Arabic + emoji round-trip
  verified against the live database (fixes legacy finding L11).
- Models with explicit `#[Fillable]`; `quiz_options.is_correct` marked `#[Hidden]` so the answer
  key cannot leak into a serialised response by accident.
- `PointService` — append-only ledger, row-locked, balance invariant, drift detection.
- `QuizScoringService` — server-side scoring, exact-set match, custom mega marks, regrade-safe.
- `QuizAttemptService` — eligibility, transactional debit, idempotent autosave / resume / submit,
  deadline clamped to the exam window.
- `LegacyCourseImporter` + `BengaliText` — imports the real catalogue with dry-run preview, parses
  Bengali dates and durations, reports content gaps instead of inventing content.
- Seeders: roles/permissions, settings, and the 42 migrated lessons.

**Al-Quran reader (2026-12-07)**
- Built: public `/quran` (114 surahs + 30 juz) and the surah reader — tajweed colours + legend, verse-by-verse or
  Arabic-only reading, Bengali (Muhiuddin Khan, Zohurul Hoque) and English translations, 17 reciters, bottom player
  (verse play/next/repeat/speed, highlight + autoscroll), settings drawer, copy/share. Text and audio stream from Al Quran
  Cloud in the browser; nothing stored. Checked locally in Chromium (desktop + phone width, light + dark); playback
  verified. Not yet checked on a real iPhone/Safari.

**Lesson audio on Cloudflare R2 (2026-12-07)**
- Built and tested against an in-memory fake bucket (`AudioStorageTest`): super-admin "অডিও স্টোরেজ" page
  (credentials, encrypted secret, connection test + automatic CORS, usage gauge / per-course / monthly charts,
  unused-file cleanup, 80/95/100% alerts), direct browser→R2 upload on the lesson form, the student player.
- **Not yet verified against a real R2 bucket** — waits for the owner's Cloudflare account details. Drive links
  keep working for existing lessons.

### Application layer (phase 2)

- **Domain hardening**: attempt terminal states are one-way and a late submit is recorded as
  expired with authoritative timestamps; submission serial is assigned under a quiz-row lock with a
  `unique(quiz_id, submission_seq)` backstop; `startOfficial` creates the attempt then debits with
  it as an immutable reference (no ledger row is ever mutated); `saveAnswer` fails closed on foreign
  options and single-choice over-selection.
- **Design system**: Tailwind v4 + Alpine, a Blade component library (button, field, input, select,
  card, badge, alert, table, modal, breadcrumbs, pagination, empty state, stat, nav), light/dark via
  semantic tokens, `prefers-reduced-motion`, self-hosted Bengali/Arabic/Latin fonts, mobile-first.
- **Auth & authorisation**: one login screen (roll or email), rate limiting, generic error that does
  not leak account existence, forced temp-password change, `role:` / `perm:` middleware, super_admin
  bypass.
- **Student area**: dashboard (real metrics), profile (contact + password, identity read-only),
  course archive with filter/search, lesson detail, point history.
- **Admin area**: dashboard, student CRUD, CSV/XLSX import (upload → preview → confirm; passwords
  hashed at the boundary, forced change, existing rolls skipped), point management (grant / deduct /
  bulk all-or-nothing), course & lesson management with inline resources and honest gap flags, audit
  log with secret redaction.

**Tests: 133 passing, 331 assertions, on MySQL** (not sqlite — the ledger and attempt creation
depend on `lockForUpdate`). Adds the phase-1 hardening regressions plus auth, forced password change,
authorisation (student↔admin isolation, permission enforcement, super_admin bypass), student
management, point management, student import, course/lesson CRUD, student course access, and audit
redaction — on top of the domain suite (points, scoring, attempts, Bengali parsing, legacy import).

**Manual browser QA** (via the in-app browser): public home, login (roll + email), admin dashboard,
students list, lesson editor (Alpine resource rows), student dashboard/profile/courses/points, and
lesson detail all render with correct Bengali/Arabic and real data; no console errors; no horizontal
overflow at 375px; mobile nav present; dark-mode tokens switch correctly.

Independent cross-check: the importer's gap report reproduced the audit's numbers exactly
(22 placeholder descriptions, 17 undated lessons, 17 without resources, 35 without syllabus,
25 resources with no URL, `tafsir` empty), which were derived separately in §4.2.

### Quiz builder & import (phase 6)

- **Core cleanup:** canonical login throttle key (Bengali/Latin roll, case-folded email); student
  import never reuses the compromised legacy password (fresh temp password + one-time credential
  CSV); abandoned import + credential files swept by TTL (`imports:cleanup` + opportunistic);
  bulk-point concurrency rolls back cleanly with a Bengali message; **fixed `config/app.php` to
  honour `APP_TIMEZONE=Asia/Dhaka`** (it was silently UTC).
- **Unicode slugs:** `App\Support\Slug` preserves Bengali/Arabic, used by Course/Lesson/Quiz.
- **Quiz lifecycle:** `scheduled`/`published` both window-governed (no cron); `draft` hidden;
  `archived` closed-but-practice-eligible. Documented and fully tested.
- **Quiz admin:** index (search/filter/actions), create/edit config form, question builder (single/
  multiple, 2–12 options, marks, explanation, active, reorder, duplicate), total-marks recalc,
  scoring lock once official attempts exist, quiz duplicate, admin preview.
- **Quiz import:** CSV + XLSX (worksheet selection), legacy column mapping, Bengali/Latin correct
  indices, config-on-first-question-row handling, mega→marks, ignored password columns, robust
  date parsing, course/lesson suggestion without fabrication, duplicate detection, transactional
  import, hardened temp files. Google Sheets is never a runtime dependency.
- **Student `/exams`:** grouped (open / upcoming / completed / previous) listing foundation,
  eligibility presentation, no answer-key leakage. Informational only — no attempt is started here.
- **Secure live official exam (Phase 7):** start/resume via `ExamAttemptController` (thin
  orchestration only) over `QuizAttemptService` — atomic point debit + attempt creation, resume
  never re-debits. Per-question autosave (JSON, fails closed on foreign/over-selected options,
  out-of-order protection client-side, refused with 409 past the deadline). Authoritative server
  timer with a status poll; expiry finalises as EXPIRED (deadline-pinned) opportunistically on
  show/status/result and via the every-minute `attempts:finalize-expired` sweep. Result page shows
  the server-computed score only once `resultsReleasedAt()`; IDOR blocked by session-derived
  ownership. `ExamAttemptPresenter` allow-lists the browser payload — `is_correct`/`marks`/
  `explanation` never leave the server. Live screen structured so Practice Mode can reuse it.

- **Post-exam & practice ecosystem (Phase 8):**
  - **Student `/results`** — own official history grouped released / expired / pending / legacy,
    with an overall-standing strip; release enforced server-side on every path. **Answer sheet**
    (`/results/{attempt}`) is release-gated and IDOR-guarded, shows the *current* corrected key with
    a regrade note, and shows "answers not preserved" for legacy attempts (never fabricated).
  - **Practice Mode** — `Quiz::practiceAvailableAt()` opens practice only once the official key is
    safe (window closed AND results released); free, untimed, unranked, repeatable, reviewed
    immediately. Reuses the live screen + autosave.
  - **Leaderboards** — `LeaderboardService` is the single owner of ranking (per-quiz + overall,
    competition ties, best-attempt selection, live from `final_score`). Per-quiz board gated by
    `leaderboardVisibleAt()`; roll/name/score only (no contact data).
  - **Admin** — filterable results index + attempt detail (answers revealed to the authorized
    admin), CSV export; `ScoreAdjustmentService` (validated, audited manual adjustment);
    `QuizRegradeService` (transactional preview/apply, preserves manual adjustment + terminal
    metadata, changes only key/marks/type, records run + entries + audit). Builder exposes a
    Regrade action; the question editor stays locked.
  - **Historical integrity** — no snapshot columns; stored `option_id` selections + the builder
    text-freeze keep every answer sheet faithful (see §DATABASE_SCHEMA).

- **Public knowledge platform (Phase 9):**
  - **Homepage** — hero, the calendar date widget, active public notices, course overview (no
    protected material), recent articles, and Zakat/Ask-Ustaz/login CTAs. Full public nav.
  - **CMS** — Markdown posts (rendered with raw HTML stripped, `javascript:` links neutralised),
    admin-managed categories with safe archive, draft/published/archived + future-scheduling, real
    Bengali slugs. Public index (published only, category filter, search, pagination) + detail with
    SEO meta/OG/canonical, a dynamic `sitemap.xml` and `robots.txt` that block the private areas.
  - **Notices** — admin CRUD with a server-time active window (no cron); homepage shows public/all,
    student dashboard shows students/all.
  - **Ask Ustaz** — `/ask-ustaz`, email only via a Mailable to `USTAZ_EMAIL`; **never persisted**,
    audited or logged. Honeypot + min-fill-time + rate limit; a failed send never claims success.
  - **Zakat** — `ZakatCalculatorService` (BCMath, decimal-safe): assets − eligible liabilities vs
    gold/silver Nisab from admin rates, 2.5%, documented constants (87.48 g / 612.36 g / 11.664 g
    per ভরি). Public page (no login, no persistence) with an Alpine preview mirroring the server.
  - **Calendar** — `CalendarService`: Gregorian (Dhaka), the revised Bangladesh Bangla calendar, and
    the tabular Hijri calendar with a **sunset** rollover (`date_sun_info`, Dhaka) + `hijri_offset_days`
    (−1/0/+1). Operates on the JDN so month/year boundaries stay valid.
  - **Settings** — `SettingService` (typed, cached, invalidated) + admin general/zakat/calendar UI
    and a mail diagnostic that never reveals secrets.
  - **Error pages** — themed 403/404/419/429/500/503.

**Tests: see the latest reconciliation report for the current MySQL count.** Frontend build clean. Coverage includes calendar
(sunset boundary, midnight non-transition, offset across year boundary, Pohela Boishakh, leap
Choitro), Zakat (below/at/above Nisab, liabilities, gold vs silver, decimal safety, zero-rate),
CMS (draft/archived/future hidden, Bengali slug, duplicate slug, filter/search, sanitisation, SEO,
authorization), Ask Ustaz (email to recipient, validation, honeypot, rate limit, safe failure, no
DB/audit record, no submission table), notices (window/audience/priority/permission), and public
access boundaries. Manual browser QA: homepage desktop + 375px, live date widget (sunset rollover),
Zakat live preview matching the server, dark mode.

**Student self sign-up, email codes and Email setup (2026-12-04, built and tested locally; NOT yet deployed)**
- Email sign-up with a 6-digit verification code (nothing stored before the code), Google sign-in
  (Socialite; hidden until GOOGLE_CLIENT_ID/SECRET are set), automatic next roll, bilingual names
  (Bengali + English, guardian too) shown per interface language, required email + phone.
- Password reset by an emailed 6-digit code (replaces the reset link).
- Self sign-ups open a course's lessons/official exams only after an approved enrolment request
  (student apply → admin approve/reject, bell + email both ways); practice stays open; every
  existing/admin-created student keeps every course open.
- Super admin → Email setup (SMTP, sender, staff notice recipients; password encrypted, write-only,
  test-mail button). Live sending still needs: the deploy, the mailbox password typed into this
  page, and SPF/DKIM DNS records for masudalimi.com.
- Feature tests: SelfSignupTest, GoogleSignupTest, PasswordResetTest, CourseEnrollmentGateTest,
  MailSettingsTest, BilingualNamesTest (full suite green on MySQL); browser-checked locally
  (sign-up → code from the log mailer → dashboard → apply → admin approve; English UI names).

**খেলাঘর — daily games, phase 1 (2026-12-11, built and tested locally; NOT yet deployed)**
- Engine (`GameService`, `game_puzzles` / `game_plays`): one puzzle per game per Dhaka day, built on first visit,
  answered round by round with a server check per round, streaks derived from finished plays, shareable 🟩🟥 result.
- দৈনিক ৫ প্রশ্ন (students): five questions from closed + released exams only. আয়াত চেনো (anyone, guests too):
  pick the surah of a verse fetched from Al Quran Cloud. Admin → খেলাঘর shows today's puzzles and 14 days of play.
- Feature switch `games`. Feature tests: `tests/Feature/Games/GamesTest.php`.
- Not built yet: সীরাত টাইমলাইন and কে আমি? (need a source-checked content bank), weekly leagues, push reminders.

**Live classes, phase 1 (2026-12-23, built and tested locally; NOT yet deployed)**
- Schedule (single or weekly), join button, automatic bell / push / email reminders for classes on Google Meet, Zoom or YouTube Live; YouTube plays
  on the site, also as the recording. Feature switch `live_classes`. Feature tests: `tests/Feature/LiveClassTest.php`.
- Deploying needs the migration `2026_12_24_000100` and the existing every-minute `schedule:run` cron.
- Phase 2 (2026-12-24, built and tested locally, NOT deployed): live option inside every course's class (audio | video), our own live audio over Cloudflare
  Realtime with a public no-account page, setup page. Tried in a browser against a stand-in for Cloudflare (sound reached a guest, reconnect, mute, end);
  NOT yet tried with a real Cloudflare Realtime app or a real microphone.
- Phase 3 (2026-12-24, built and tested locally, NOT deployed): classes without a time limit / allowed to run over / ending on time, and recording of audio
  classes in the ustaz's browser with an upload to R2, listen-then-publish, quality setting. Migration `2026_12_24_000300`. Tests:
  `tests/Feature/LiveTimingAndRecordingTest.php`, `tests/js/m4a.test.mjs`. Tried in Chrome with a generated sound and stand-ins for Cloudflare and R2 (refresh
  mid-class, failed upload + retry, takeover, sharp end, publish; the file checked with ffmpeg and Apple's decoder). NOT yet tried: real microphone, real R2
  upload, iPhone / Safari / Firefox, an hour-long class.
- Phase 4 (2026-12-29): live classes on course pages, list of listeners with remove, sound that starts by itself, countdown for staff, sound bars. Tests:
  `tests/Feature/LiveListenerTest.php`, `tests/js/live-level.test.mjs`. Tried in a browser with generated sound; not yet on a real iPhone or against Cloudflare.
- Phase 3 (2026-12-27, built and tested locally, NOT deployed): comments, replies and likes beside audio and YouTube classes. Tests: `tests/Feature/LiveCommentTest.php`,
  `tests/js/live-comments.test.mjs`. Not tried yet with a full class writing at once.
- Not tried yet: a real Meet / Zoom / YouTube Live class on the live site.

### Not executed in production

Phase 10 student/result tooling, exact quiz reconciliation, provenance, preflight and integrity
verification are built and locally tested. Phase 10B found and inspected a partial quiz export plus
an 856-row legacy result SQL export in an isolated MySQL scratch database. One archived quiz was
staged as `draft`; the `Live` sheet and all result rows remained unimported. Actual production imports
and cPanel cutover require the current student export, complete archived quiz content, explicit
mapping decisions, hosting details, and production authority. The original source remains untouched
and no Tafsir lessons or legacy answers are fabricated.

---

**New student entry and paper admission form (2026-12-25)**: printable two-per-A4 form, and ONE staff page for a new student (account, and if
wanted course + fee), with a typed roll checked while typing. Built and tested locally. Phone/SMS verification is not built, by decision.

## 12. Decisions taken and still open

**D1 — Local PHP runtime. Resolved.** Side-by-side PHP 8.3 is installed at
`C:\Users\mdark\tools\php83`; XAMPP and
its PHP 8.0 are untouched and still provide MariaDB. Reversible by deleting the folder.

**D3 — Legacy results in the cumulative leaderboard. Resolved:** reliable mapped attempts remain
flagged as legacy with no answer sheet. Imported quizzes default to
`counts_toward_overall = false`; an admin must explicitly include each reviewed historical quiz.

**D2 — Production database export. Still needed.** Resolving the `quiz_id` ambiguity (§4.1) and
sizing the legacy result migration needs a dump of `quiz_submissions` (structure + data). No
credentials required — a phpMyAdmin export placed in `legacy/db/` is enough (gitignored).
**This blocks migration #4 only**; everything else can proceed without it.

**D4 — Missing Tafsir content** (§4.2). The course exists as a homepage filter with zero lessons.
Needed from the site owner; it will not be fabricated.

**D6 — cPanel PHP version.** Laravel 13 requires PHP 8.3+. Confirm the host offers it
(`DEPLOYMENT.md` §1) before the first deploy.

**D5 — Environment values** at deployment: rotated MySQL credentials, SMTP settings, `USTAZ_EMAIL`,
production domain. Placeholders are in `.env.example`; development is not blocked on these.
