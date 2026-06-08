# Deploy With Docker Compose

## 1. Prepare `.env`

Copy `.env.example` to `.env`, then set strong values.

```bash
cp .env.example .env
```

Required:

```text
APP_PORT=8000
DB_NAME=mikrotik_analytic
DB_USER=mikrotik
DB_PASSWORD=change_this_to_a_strong_password
DASHBOARD_ADMIN_USERNAME=admin
DASHBOARD_ADMIN_PASSWORD=change_this_to_a_strong_password
```

## 2. Start App

```bash
docker compose up -d --build
```

App runs on:

```text
http://SERVER_IP:APP_PORT
```

## 3. Persistent Database Data

PostgreSQL data is stored in Docker named volume:

```text
mikrotik_analytic_postgres_data
```

This volume survives:

```bash
docker compose down
docker compose up -d --build
```

Do not run this unless you want to delete database data:

```bash
docker compose down -v
```

Keep `DB_NAME`, `DB_USER`, and `DB_PASSWORD` stable after first deploy. PostgreSQL initializes them only when the database volume is empty.

## 4. Logs

```bash
docker compose logs -f app
docker compose logs -f db
```

## 5. Migrations

Migrations run automatically when app container starts:

```text
scripts/init_db.php
```

If no dashboard user exists, `DASHBOARD_ADMIN_USERNAME` and `DASHBOARD_ADMIN_PASSWORD` must be set.

## 6. PWA / Add to Home Screen

PWA files are included in the app image:

```text
manifest.json
sw.js
offline.html
icons/
```

For production install prompt on mobile, serve the app through HTTPS. Localhost can test PWA without HTTPS, but real server browsers require HTTPS.
