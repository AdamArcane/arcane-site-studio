# Arcane Sites

Arcane Sites is Arcane Tech’s website builder for small businesses. The first release increment provides a verified-account dashboard, website and page management, a section-based Puck editor, saved drafts, and private previews. AI-assisted creation and editing are upcoming milestones.

## Local setup

Use PHP 8.3 or later with Laravel’s required extensions and `iconv`, Composer 2, Node.js 24, and npm. The example configuration uses SQLite for local development, which requires `pdo_sqlite`. For MySQL, enable `pdo_mysql`, create an empty `arcane_sites` database, and set the `DB_*` entries in `.env` before migrating.

Run these commands from a fresh checkout.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

Open [the app](http://localhost:8000). Register and verify your email. The default local mailer writes verification and password-reset links to `storage/logs/laravel.log`. When using Vite hot reload, run `npm run dev` in a second terminal.

From **Your websites**, create a site. It starts with a Home page. Open **Edit design**, add or rearrange sections, and select **Save draft**. **Preview saved draft** opens the persisted draft in a separate tab. The signed-in owner can access it.

## Checks

```sh
npm run build
composer ci:check
```

The check command runs frontend formatting, linting, TypeScript and Vitest, followed by PHP formatting, Larastan and Pest. Pest defaults to an in-memory SQLite database. To test with MySQL, set the connection variables in the command environment and use a dedicated empty test database. The test suite can migrate or drop its tables. CI uses MySQL 8.4.

## Repository guide

| Document                             | Contents                                      |
| ------------------------------------ | --------------------------------------------- |
| [AGENTS.md](AGENTS.md)               | Contribution and handoff conventions          |
| [Product](docs/PRODUCT.md)           | Audience, workflows, and release scope        |
| [Architecture](docs/ARCHITECTURE.md) | Runtime boundaries and deployment direction   |
| [Roadmap](docs/ROADMAP.md)           | Implementation order and acceptance criteria  |
| [Data model](docs/DATA-MODEL.md)     | Tables, invariants, and draft lifecycle       |
| [AI engine](docs/AI-ENGINE.md)       | Proposed generation and editing contracts     |
| [Components](docs/COMPONENTS.md)     | Supported sections and stored data rules      |
| [Progress](docs/PROGRESS.md)         | Implemented work, verification, and next step |

The application is based on the [official Laravel React starter kit](https://github.com/laravel/react-starter-kit) at `528c23be248f19a316048a1f8fbe3f74d6c73807`.
