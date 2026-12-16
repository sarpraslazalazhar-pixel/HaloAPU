# Halo APU V2 🚀

Halo APU is a modern web application built with the robust Laravel framework on the backend and React + Inertia.js on the frontend. It features a beautiful, responsive user interface styled with Tailwind CSS and Shadcn UI components.

## 🛠️ Technology Stack

- **Backend:** [Laravel 13](https://laravel.com/) (PHP Framework, Reverb, Sanctum, Spatie Permission, Pulse)
- **Frontend:** [React 19](https://react.dev/) + [Inertia.js v3](https://inertiajs.com/) + TypeScript
- **Styling:** [Tailwind CSS v4](https://tailwindcss.com/)
- **UI Components:** [Shadcn UI](https://ui.shadcn.com/)
- **Icons:** [Lucide React](https://lucide.dev/)
- **Build Tool:** [Vite 8](https://vitejs.dev/)

## 🚀 Getting Started

Follow these steps to set up the project locally.

### Prerequisites

Ensure you have the following installed on your machine:
- PHP >= 8.3
- Composer
- Node.js & npm
- MySQL / PostgreSQL (or your preferred database)

### Installation

1. **Clone the repository** (if not already cloned)
   ```bash
   git clone https://github.com/sarpraslazalazhar-pixel/HaloAPU.git
   cd HaloAPU
   ```

2. **Install PHP Dependencies**
   ```bash
   composer install
   ```

3. **Install Node.js Dependencies**
   ```bash
   npm install
   ```

4. **Environment Setup**
   Copy the example environment file and configure your database settings:
   ```bash
   cp .env.example .env
   ```
   *Update the `.env` file with your database credentials.*

5. **Generate Application Key**
   ```bash
   php artisan key:generate
   ```

6. **Run Migrations** (Optional: with seeders)
   ```bash
   php artisan migrate --seed
   ```

7. **Start the Development Servers**

   You will need two terminal windows to run both the backend and frontend dev servers.

   Terminal 1 (Backend):
   ```bash
   php artisan serve
   ```

   Terminal 2 (Frontend):
   ```bash
   npm run dev
   ```

## 📁 Project Structure

- `app/` - Laravel backend logic (Controllers, Models, Services, Channels, Notifications, Commands)
- `resources/js/` - React frontend code (Pages, Components, Layouts, Hooks, Libs)
- `routes/` - Application routing (`web.php`, `api.php`, `channels.php`, `console.php`)
- `database/` - Migrations, factories, and seeders
- `docs/` - Dokumentasi teknis terpusat, arsitektur, panduan cPanel, changelog, dan spesifikasi 10 modul (`docs/modules/`)
- `AGENTS.md` & `CLAUDE.md` - Panduan proyek serta aturan pembaruan dokumentasi untuk coding agent

## 📚 Dokumentasi Lengkap

Seluruh spesifikasi fitur, alur hak akses, endpoint, serta riwayat perbaikan tercatat di direktori `docs/`:

- **Indeks & Peta 10 Modul**: [`docs/README.md`](docs/README.md)
- **Arsitektur Sistem & Multi-Guard**: [`docs/architecture.md`](docs/architecture.md)
- **Changelog Lintas Modul**: [`docs/CHANGELOG.md`](docs/CHANGELOG.md)
- **Panduan Deploy cPanel**: [`docs/deploy-cpanel.md`](docs/deploy-cpanel.md)
- **Panduan Coding Agent**: [`AGENTS.md`](AGENTS.md) & [`CLAUDE.md`](CLAUDE.md)

## Live Monitor

- Pengguna dapat membuka tiket miliknya dari kartu aset, jadwal reservasi, dan pemantauan alat; tiket pengguna lain tidak memiliki tautan.
- Admin dan superadmin dapat melihat semua detail tiket dan lampirannya. Perubahan tiket tetap dibatasi untuk tim yang berwenang.
- Operator dan koordinator tetap mengikuti batas akses tiket sesuai penugasan atau unitnya.

## 📝 License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
