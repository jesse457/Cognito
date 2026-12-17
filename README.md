# Cognita

Cognita is a small live-classroom app for courses that meet in real time.

An instructor builds a course and a class, a student joins with a short class key, and everyone
meets in one group call with a shared board, live polls and an attendance register that fills
itself. Between lessons, learners work through free and paid courses at their own pace,
with an AI tutor on every lesson.

Built with **Laravel 13**, **Inertia 3**, **React 19** and **Tailwind 4**. **LiveKit** carries
voice, screen share and board strokes; **PostgreSQL** keeps the record; **Redis** keeps live room
state; PDFs, photos and lesson files live in **private object storage**.

<img src="docs/screenshots/call-room.png" alt="A live Cognita class: three participants on the call stage, a comments panel, and the call toolbar with board, polls, record and end class controls." width="100%">

## At a glance

![Three role lanes — administrator, instructor and student — above the live room.](docs/diagrams/product-map.svg)

One account has one role: **administrator**, **instructor** or **student**. Signing up always
creates a student; an administrator can promote an instructor. Every page is guarded by role
middleware, so each person sees only the surface built for them.

## Screens

| Lobby | Live room |
| --- | --- |
| <img src="docs/screenshots/call-lobby.png" alt="The call lobby: class name, instructor, the three rules of the room and a Join the call button." width="100%"> | <img src="docs/screenshots/call-room.png" alt="A live class with three participant tiles, a raised hand and a comments panel." width="100%"> |
| **Lobby.** Who you are in the class, what the room expects, and one way in. | **Live room.** Participants, hand raising, comments and every call control. |
| <img src="docs/screenshots/call-board.png" alt="The shared board with a momentum diagram, board tools and the draw permission toggle." width="100%"> | <img src="docs/screenshots/call-polls.png" alt="A live multiple-choice poll with two responses split 50/50 and the countdown." width="100%"> |
| **Shared board.** Canvas or PDF, handed to students from inside the room. | **Live polls.** Timed multiple-choice or open answers, counted live. |
| <img src="docs/screenshots/call-people.png" alt="The participants panel: a raised hand waiting, drawing access checkboxes and the board state." width="100%"> | <img src="docs/screenshots/call-lobby-student.png" alt="The student lobby: joining muted, raising a hand explained, and one way in." width="100%"> |
| **Participants.** Hands, microphones, drawing access and removal in one panel. | **Student lobby.** The same room, with the student's own rules. |

| Teaching | Learning |
| --- | --- |
| <img src="docs/screenshots/instructor-dashboard.png" alt="The teaching overview: open rooms, students enrolled, rooms held, tasks and course progress." width="100%"> | <img src="docs/screenshots/student-dashboard.png" alt="The student overview: live rooms, tasks, course progress and the class key box." width="100%"> |
| **Teaching overview.** Open rooms, the roster and progress for every course you teach. | **Student overview.** Live rooms, tasks and progress, plus the class-key box. |
| <img src="docs/screenshots/instructor-class.png" alt="The class page: a session scheduler, the class key, attendance and class settings." width="100%"> | <img src="docs/screenshots/attendance.png" alt="The daily register: present and absent counts, first joined, last seen and time in class." width="100%"> |
| **Class page.** Announce a session, rotate the key, open the room, read the register. | **Attendance.** Present, absent, first joined, last seen and time in class. |

| <img src="docs/screenshots/courses.png" alt="The course library: your courses first, progress, and the explore catalogue." width="100%"> |
| --- |
| **Courses.** Your courses first, then the free and paid catalogue. |

## What you can do

### Teach

- **Build a course.** Add sections and lessons (article, video or quiz), publish or keep the
  course in draft, and attach files to individual lessons. A course can be free, or paid with a
  price and payment instructions.
- **Run classes.** Create a class under a course — or with no course at all. Each class gets a
  six-character join key you can rotate at any time. The roster, join dates and payment state sit
  on one page.
- **Open the room.** Announce a session with a title, start time and window, join to open it, and
  press **End class** when it is over.
- **See who attended.** One row per student per session, with first joined, last seen, session
  count and time in class. Download the day's register as Excel or PDF.
- **Confirm payments.** In a paid course, a student reports that they have paid; you confirm it
  from the roster. Only your confirmation unlocks the live room and the course content.

### Learn

- **Join with a key.** Type the class key on the welcome page or under **My classes** — before or
  after signing in.
- **Work through a course.** Open lessons, watch uploaded videos or embeds, read notes, view PDFs
  and images, and mark lessons in progress or complete.
- **Know what is open.** Titles, descriptions and prices are visible to every signed-in learner.
  Lessons and files need a class membership; a paid course also needs the instructor's
  confirmation.
- **Keep your own record.** Your classes, recent sessions, attendance history and every file
  shared with your classes are collected in the dashboard.

### Ask your assistant

Each workspace has its own assistant, scoped to what that role may see:

- **Students** get a course assistant over their enrolled courses (plus their
  own assessment history), alongside the per-lesson tutor on every lesson page.
- **Instructors** get a subject-matter assistant that drafts course outlines,
  lesson material and assessment questions from their own courses. Drafts only —
  nothing is saved or published until it is added in the curriculum screens.
- **Administrators** get a read-only system informant that answers from a live
  snapshot of platform aggregates (users, courses, payments, moderation, live
  sessions) and points to the right console screen for anything record-level.

All three retrieve passages from lesson bodies and attached files (RAG), and
fall back to a deterministic local answer built from the same material when no
AI provider is configured.

### Meet in the room

- **One voice room per class.** The instructor opens it; students join muted and raise a hand to
  ask for the microphone. Screen sharing, short-lived comments and participant removal are built
  in. One account gets one live seat per class.
- **A shared board.** Present a PDF from the class library or a blank canvas. Pen, highlighter,
  laser, spotlight, eraser, line, arrow, rectangle, ellipse and text; personal undo/redo; pages;
  fullscreen. The instructor can hand the pen to individual students for that lesson only.
- **Polls that belong to the lesson.** Start a timed multiple-choice or open-answer poll from the
  call bar. Answers can change until the timer ends; counts and written answers update live.
- **Recording on your device.** The instructor can record the room — microphones plus the stage —
  to a local file. Nothing is uploaded.
- **Attendance that writes itself.** Joining starts a row, heartbeats keep it fresh, leaving
  closes it, and rejoining the same session adds to the same total instead of starting over.

## The life of a session

![A class session moves from scheduled to live to ended; only the instructor moves it forward.](docs/diagrams/session-lifecycle.svg)

| State | What it means | Who may enter |
| --- | --- | --- |
| **Scheduled** | The instructor announced a title, a start time and a window. | Students wait in the lobby; nothing is live or recorded. |
| **Live** | The instructor opened the room. Attendance, ink and the board belong to this session. | The instructor and enrolled students. |
| **Ended** | The instructor pressed **End class**, or the window passed unused. | Nobody. A finished session stays as history and cannot be rejoined. |

A network drop, a closed laptop or a rejoin lands in the same room, the same board and the same
attendance row. Only **End class** closes a session.

## What is kept, and what deliberately is not

| Kept | Only while the room is open |
| --- | --- |
| Accounts, courses, sections, lessons, classes and memberships | Drawings — the board is a period of time, never a row in the database |
| Sessions, attendance totals and class PDFs | Chat comments — they travel over the call's data channel and vanish with it |
| Poll results | Microphone and drawing permissions — granted for this lesson, never saved |
| Payment state and paid-at timestamps | Recordings — written to the instructor's device, never uploaded |

Files are just as private: every PDF, photo and lesson file lives on the media disk (S3 in
production, MinIO or local disk in development) and is served through an access-checked route.
Nothing is written under `public/` and no file gets a public URL.

## How it runs

![The browser and Laravel exchange Inertia pages; LiveKit carries live media; PostgreSQL, Redis and object storage hold state.](docs/diagrams/architecture.svg)

Laravel renders each page with Inertia, so the browser stays a single React app without a
separate API to maintain. For the call, Laravel mints a short-lived token and then gets out of
the way: voice, screen share and board strokes travel directly between browsers through LiveKit.

## Add a little class

1. Sign in as the instructor and create a course, then a class inside it — or create a class with
   no course at all.
2. Copy the six-character class key from the class page.
3. Sign in as a student in another browser and enter the key.
4. Join the call, open the board, upload a PDF or draw on the canvas, and hand the pen to a
   student from **Participants**.
5. Open a poll, ask a question in **Comments**, or press **Record** to keep a copy.
6. Press **End class** when the lesson is done, then read the register from the class page.

Handy shortcuts inside the call: `B` board, `F` fullscreen, `M` microphone, `H` hand, `P` polls,
`R` record (instructor), `Esc` leave fullscreen or close a panel.

## Run it locally

Development Compose lives in `cognita/`. It runs the backing services in Docker (PostgreSQL,
Redis, MinIO and LiveKit) while the Laravel app runs natively on the host. The production
stack, including its nginx reverse proxy, lives in the separate
[`Cognito-prod`](https://github.com/jesse457/Cognito-prod) repository.

| Service | Image | Host port | What it does |
| --- | --- | --- | --- |
| db | `postgres:16-alpine` | 5432 (`DB_HOST_PORT`) | PostgreSQL |
| redis | `redis:7-alpine` | 6379 (`REDIS_HOST_PORT`) | live room state (draw access and presence helpers) |
| minio + minio-mc | `minio/minio`, `minio/mc` | 9000 API, 9001 console | private S3 storage for PDFs and uploads; `mc` creates the bucket on every start |
| livekit | `livekit/livekit-server:v1.13` | 7880 signal, 7881 TCP fallback, 7882/UDP media, 3478/UDP TURN | voice, screen share and board strokes |

```bash
cd cognita

# 1) environment
cp .env.example .env

# 2) install PHP and JS dependencies
composer install && npm install

# 3) start the backing services
docker compose up -d

# 4) first boot only: app key + demo data
php artisan key:generate
php artisan migrate:fresh --seed

# 5) run the app
php artisan serve
```

Open <http://localhost:8000>. A port in use? Override it for the run, e.g.
`DB_HOST_PORT=5434 docker compose up -d` (same pattern for `REDIS_HOST_PORT` and
`LIVEKIT_PORT`, or put them in `cognita/.env`).

Configuration notes:

- **LiveKit keys always match.** The Compose stacks interpolate `LIVEKIT_KEYS` from
  `LIVEKIT_API_KEY` / `LIVEKIT_API_SECRET` in the app environment, which is also where the app
  reads them. Change them there and restart the `livekit` service; server settings live in
  `cognita/docker/livekit/livekit.yaml` (development) or the `Cognito-prod` repository (production).
- **Native app, Docker services.** With the app on the host, `cognita/.env` keeps the
  published `127.0.0.1` host values. In production, the `Cognito-prod` stack runs the app
  in Docker and overrides `DB_HOST=db` and `REDIS_HOST=redis` inside the network.
- **Frontend changes.** Rebuild assets with `npm run build`, or run `npm run dev` in
  `cognita/` against the same backend.
- **Microphone needs a secure origin.** `localhost` counts as secure; a phone on a plain
  HTTP LAN address does not (the board works, voice capture is blocked by the browser).
  Put any HTTPS tunnel or reverse proxy in front for LAN testing — see
  [the call server](#the-call-server).
- **Firewall:** when testing from other devices, allow inbound TCP 7880/7881 and
  UDP 7882/3478 (plus your `APP_PORT`) on the host firewall.

### Seeded accounts

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@cognita.test` | `password` |
| Instructor | `instructor@cognita.test` | `password` |
| Student | `student1@cognita.test` | `password` |
| Student | `student2@cognita.test` | `password` |
| Student | `student3@cognita.test` | `password` |

The seed also creates the *Physics Cohort A* class (key **`PHY101`**), a mixed catalogue of free
and paid courses with sections and lessons, and course assignments.

## Deploy (Docker)

Production configuration lives in its own repository:
[`jesse457/Cognito-prod`](https://github.com/jesse457/Cognito-prod). It contains
`docker-compose.prod.yml`, the nginx reverse-proxy template, `livekit.prod.yaml` and a
production `.env.example`; the app image is built and published from this repository.

```bash
# 1) build and publish the app image from this repository
docker build -t ghcr.io/<you>/cognito:v1 cognita
docker push ghcr.io/<you>/cognito:v1

# 2) on the server: clone the production repository and configure it
git clone https://github.com/jesse457/Cognito-prod.git
cd Cognito-prod
cp .env.example .env   # fill production values
# place fullchain.pem + privkey.pem in certs/
docker compose --env-file .env up -d
```

The production stack pulls the app image; it never builds one. It runs one app container with
Octane/FrankenPHP plus the queue worker and scheduler under Supervisor, with nginx
terminating TLS, PostgreSQL, Redis, optional MinIO and LiveKit beside it. Set `APP_IMAGE`,
`APP_DOMAIN` and `LIVEKIT_DOMAIN`, pin `LIVEKIT_URL_MODE=fixed` with
`LIVEKIT_URL=wss://livekit.your-domain`, and configure storage (`MEDIA_DISK=s3` with AWS S3,
Cloudflare R2, or `--profile local-storage` for MinIO). See the production repository README
for the full checklist and the LiveKit TURN/TLS setup.

## The call server

Two connections must both work: the **signal** WebSocket on 7880 (TCP) and the **media** path on
7882 (UDP), with TURN on 3478 as the fallback. A page that says *Joining…* and then *Reconnecting*
is almost always the second one.

LiveKit is one service in both Compose stacks, configured by
`docker/livekit/livekit.yaml` (development, in this repository) or `livekit.prod.yaml`
(production, in `Cognito-prod`):

```bash
docker compose up -d livekit                       # from the repository root
docker compose logs -f livekit                     # follow its log
docker compose exec app php artisan realtime:check # signal, credentials, UDP media probe
```

The app itself never stores the call address: with `LIVEKIT_URL_MODE=auto` (the local
default) the provider derives it from the page the browser loaded, so the same build works
at `localhost`, on a LAN address and behind a tunnel. Production pins it instead —
`LIVEKIT_URL_MODE=fixed` with `LIVEKIT_URL=wss://…`.

| Where | Address | Microphone |
| --- | --- | --- |
| This machine | `http://localhost:8080` | yes (`localhost` is a secure origin) |
| Phone / other device via HTTPS proxy or tunnel | `https://<your-host>` | yes |
| Phone on plain HTTP LAN | `http://<lan-ip>:8080` | no — hears only, the browser blocks capture |

Verify a call without guessing: `php artisan realtime:check` (inside the app container as
above), or the **Check connection** button in the call lobby, which reports configuration,
signal, credentials, UDP media and the media path this browser actually chose.

The call server is replaceable. `App\Contracts\RealtimeProvider` is the whole contract — a driver
name, a signal URL, a grant, participant removal and a diagnostic report. LiveKit is one
implementation; to use another, write the class, register it in `config/services.php`, and set
`REALTIME_DRIVER`. The browser mirrors the idea with a `CallTransport` in `resources/js/realtime/`
and falls back to a tab-local preview when no server is configured.

### If the call will not start

1. **Signal fails** — LiveKit is not running. Start it with `docker compose up -d livekit`,
   check `docker compose logs livekit`, then run `php artisan realtime:check`.
2. **Media fails** — UDP 7882/3478 is being dropped. Allow inbound UDP 7882 and 3478 (and
   TCP 7880/7881) through the host firewall and router. Carrier-grade NAT on mobile data
   often blocks inbound UDP — test voice from the same machine or LAN first.
3. **The origin is not secure** — open the HTTPS address the call page links to. The board still
   works on plain HTTP; only capture needs a secure origin.
4. **Two tabs on one account** — each tab gets its own call identity, so they no longer kick each
   other out. One account still gets one live seat per class.

## Under the hood

| Layer | Choices |
| --- | --- |
| Backend | Laravel 13 · PHP 8.3+ · one migration for the whole schema · policies for every model |
| Frontend | React 19 · Inertia 3 · Tailwind 4 · Geist · TypeScript |
| Calls | LiveKit (swappable provider) · one seat per account · `LocalTransport` fallback for preview |
| Data | PostgreSQL · Redis for live room state · S3-compatible object storage for files |
| Quality | PHPUnit feature and unit tests · `tsc --noEmit` · Pint |

```
cognita/
├── app/
│   ├── Contracts/        RealtimeProvider — what a call server must do
│   ├── Ai/               agents (tutor, instructor SME, admin informant) and tools
│   ├── Enums/            every state machine: roles, statuses, payments, moderation, payouts
│   ├── Http/             controllers, form requests and policy wiring
│   ├── Models/           one model per table
│   ├── Policies/         one policy per model
│   ├── Services/         calls, board, attendance, payments, permissions, knowledge + assistants
│   └── Support/          small shared helpers
├── database/
│   ├── migrations/       one file: the whole schema
│   ├── factories/        one per model
│   └── seeders/          demo accounts, a class, courses and assignments
├── resources/js/
│   ├── components/       UI, call, board, editor and dashboard pieces
│   ├── hooks/            useCall, useBoard, usePolls, usePresence, useFullscreen
│   ├── layouts/          AppShell, DashboardShell, EditorShell, GuestShell
│   ├── pages/            Welcome, Auth, Student, Instructor, Admin (each with its Assistant), LiveCall, Profile
│   └── realtime/         transport contract plus LiveKit and local adapters
├── routes/               one file per surface
└── tests/                Unit + Feature
```

## Tests

```bash
docker compose exec app php artisan test --compact   # PHPUnit in the app container
php artisan test --compact                           # or natively, from cognita/
npm run typecheck                                    # from cognita/
npm run build                                        # production assets, from cognita/
```

The suite covers authentication and role boundaries, the class-key door, course and class
management, paid-access gating, curriculum and files, the board and call permissions, one-seat
call locking, polls, attendance, search-free media storage.
