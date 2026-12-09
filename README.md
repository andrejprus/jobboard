# Job Board Application

A modern, full-stack Job Board application built with **Laravel 13** and **Vue.js 3** (Composition API). This platform connects job seekers with employers, offering features like job posting, searching, application management, and company profiles.

## Workspaces

- **Administration** at `/admin` manages platform metrics, accounts, catalog data, verification, moderation and system health.
- **Career** at `/candidate` manages the candidate's profile, résumés, search, applications, interviews and privacy.
- **Recruitment** at `/employer` manages the active company's vacancies, team, hiring pipeline, assessments, tasks and reports.
- **Public site** at `/jobs` shows published vacancies and links to company profiles.

Each cabinet has an audience-specific API under `/api/v1`. See [workspace behavior and access rules](docs/cabinets/overview.md) and the [implementation register](docs/cabinets/register.md).

## 🛠️ Technology Stack

*   **Backend**: Laravel 13, PHP 8.6, SQLite
*   **Frontend**: Vue.js 3, Pinia, Vue Router, Tailwind CSS 4, SCSS, Vite 8 (via `laravel-vite-plugin`)
*   **Authentication**: Laravel Sanctum (SPA cookie auth, same origin)
*   **Database**: SQLite (`database/database.sqlite`)

## 📁 Structure

One Laravel project; the Vue SPA lives inside it:

*   `app/`, `routes/api.php`: the REST API (`/api/*`)
*   `resources/js/`: the Vue app (`app.js` entry, `App.vue`, `views/`, `components/`, `stores/`, `router/`)
*   `resources/css/tailwind.css`: Tailwind CSS v4 entry (`@import 'tailwindcss'`, `@theme`, `@source`). Tailwind v4 does not run through Sass, so it stays plain CSS
*   `resources/scss/`: project styles in SCSS (`app.scss` + partials); Vue components can use `<style lang="scss">`
*   `resources/views/app.blade.php`: the page that mounts the SPA; `routes/web.php` sends every non-API path to it

## 📦 Local setup (EnvKit)

The project is the EnvKit site `jobboard` (pinned to PHP 8.6) and is served at **https://jobboard.test**.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
npm install
npm run build        # or let EnvKit run `npm run dev` (Laravel dev: Vite + queue worker)
```

The development fixture includes `employer@example.com`, `seeker@example.com` and `admin@example.com`. Each uses the fixture password `password`. Mail goes to EnvKit's Mailpit.

For an existing installation, run `php artisan migrate` followed by `php artisan resumes:privatize` to move prior uploads out of the web-accessible storage tree. Use `php artisan admin:create EMAIL` to provision an administrator without seeding demonstration data.

## 🧪 Testing

**Backend** (PHPUnit 13): tests live in `tests/Feature` and `tests/Unit` and use an in-memory SQLite database (set in `phpunit.xml`), so they never touch `database/database.sqlite`. They need PHP 8.6. EnvKit selects it for this project only when the shell's working directory is the lowercase path `~/Library/Application Support/envkit/projects/jobboard`; under the capitalised `EnvKit` path the shim picks the global default (8.5). Run `php -v` to confirm.

```bash
cd ~/"Library/Application Support/envkit/projects/jobboard"
php -v                # should report PHP 8.6
composer test         # php artisan config:clear, then php artisan test
# coverage (pcov ships with EnvKit's PHP 8.6)
php -d extension=pcov -d pcov.enabled=1 vendor/bin/phpunit --coverage-text
```

**Frontend** (Vitest 5 with jsdom and `@vue/test-utils`): tests live in `tests/js`. The config is `vitest.config.js`, separate from `vite.config.js` and without the Laravel and Tailwind plugins. Coverage uses the v8 provider and writes `coverage/`, which is git-ignored. Do not run `npm run dev` yourself while EnvKit serves the site: EnvKit runs its own Vite dev server (it writes `public/hot`).

```bash
npm test                  # vitest run
npm run test:coverage     # v8 coverage, writes coverage/
npm run build             # production build check
```

## 📄 License
This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---
*Built for the modern web.*
