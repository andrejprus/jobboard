# Job Board Application

A modern, full-stack Job Board application built with **Laravel 11** and **Vue.js 3** (Composition API). This platform connects job seekers with employers, offering features like job posting, searching, application management, and company profiles.

![Job Board Overview](https://via.placeholder.com/800x400?text=Job+Board+Application)

## 🚀 Features

*   **User Authentication**: Secure login and registration for Job Seekers and Employers using Laravel Sanctum.
*   **Job Listings**: Advanced search, filtering, and detailed job views.
*   **Employer Dashboard**: Manage company profiles, post new jobs, and track applications.
*   **Job Seekers**: Apply for jobs with resume uploads and track application status.
*   **Modern UI/UX**: Built with Vue 3, Tailwind CSS, and headless UI components for a responsive and accessible design.
*   **RESTful API**: Robust backend API serving data to the frontend.
*   **Advanced Employer Tools**:
    *   **Boolean Search**: Find candidates using complex keyword combinations (e.g., "PHP AND Laravel").
    *   **Smart Talent Search**: Filter and rank candidates based on skill matches.
    *   **Candidate Matching**: Automatically see best-fit candidates for each job posting.
    *   **Resume Alerts**: Get notified when new candidates match your specific criteria.
    *   **Email Notifications**: Employers receive instant email alerts when a new candidate applies for a job.
    *   **Live Chat**: Direct messaging between employers and job seekers (initiated by employers).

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

Seeded employer account: `employer@example.com` / `password`. Mail goes to EnvKit's Mailpit.

## 📄 License
This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---
*Built for the modern web.*
