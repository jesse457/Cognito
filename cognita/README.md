# Cognita (application)

The Laravel + Inertia application for Cognita. Setup, features, architecture, roles and tests
are documented once, in the repository root README: [../README.md](../README.md).

<img src="../docs/screenshots/call-board.png" alt="The shared board inside a live Cognita class." width="100%">

## Quick reference

From the repository root, the whole stack (app, nginx, PostgreSQL, Redis, MinIO, LiveKit)
runs with Docker Compose — see the root README for the full setup:

```bash
cp cognita/.env.example cognita/.env        # repository root
docker compose up -d --build                # app at http://localhost:8080
docker compose exec app php artisan key:generate        # first boot only
docker compose exec app php artisan migrate:fresh --seed # demo accounts + PHY101 class
docker compose exec app php artisan test --compact      # PHPUnit in the container
```

Natively (PHP 8.5 + Node on the host, infra still from Compose):

```bash
docker compose up -d db redis minio minio-mc livekit   # repository root
cd cognita
composer install && npm install
php artisan migrate:fresh --seed
php artisan serve --port=8000      # app
npm run dev                        # Vite dev server (second terminal)
npm run typecheck                  # tsc --noEmit
npm run build                      # production assets
php artisan test --compact         # PHPUnit
```

## Layout

- `app/Models`, `app/Http/Controllers`, `app/Http/Requests`, `app/Services`, `app/Policies`,
  `app/Enums` — the conventional Laravel layout; controllers are grouped in `Instructor/`,
  `Student/` and `Admin/` subfolders
- `resources/js/layouts` — `DashboardShell` (all signed-in surfaces) and `EditorShell` (the
  curriculum editor); `GuestShell` serves sign-in, and the live call is deliberately bare
- `resources/js/pages` — `Student`, `Instructor`, `Admin`, `LiveCall`, `Profile`, `Auth`
  and `Welcome`
- `resources/js` — `components/`, `hooks/`, `lib/`, `realtime/`, `types/`
- `routes/` — `web.php` plus one file per surface: `admin.php`, `instructor.php`, `student.php`
- `tests/` — `Unit` + `Feature`
