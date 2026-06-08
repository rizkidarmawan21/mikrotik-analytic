# MikroTik Analytics Plan

## Goal

Bangun dashboard monitoring MikroTik yang tetap bisa diakses walau koneksi API gagal. Data MikroTik dimuat async dari backend, dengan empty state dan status koneksi yang jelas.

## Current State

- Frontend render dulu, lalu fetch data lewat `api.php?resource=pppoe`.
- Koneksi MikroTik disimpan di PostgreSQL table `mikrotik_instances`.
- PostgreSQL development DB pakai existing Docker container `postgres-docker-db-pg-local-1` via host port `8011`.
- API RouterOS connect berhasil.
- Data PPPoE saat ini masih kosong: `total_secrets = 0`, `total_active = 0`.
- RouterOS API client sudah support login password mode dan fallback challenge mode.

## Phase 0: Dynamic MikroTik Settings

Simpan config MikroTik di database supaya dashboard bisa multi-instance.

Data:

- Instance name
- Host/IP
- API port
- Username
- Password
- Active flag
- Default flag
- Last connection status
- Last checked time

Files:

- `.env`
- `database.php`
- `api.php`
- `migrations/001_create_mikrotik_instances.sql`
- `services/MikrotikService.php`

UI:

- Header dropdown pilih MikroTik instance.
- Settings button.
- Settings panel untuk add/edit/delete/test/set default.
- Dashboard auto-fetch pakai selected/default instance.

## Phase 1: Core Monitoring

Tampilkan health router supaya dashboard langsung punya value meski PPPoE kosong.

Data:

- Router identity
- Router uptime
- RouterOS version
- Board/model
- CPU load
- RAM usage
- Disk usage

RouterOS API commands:

- `/system/resource/print`
- `/system/identity/print`
- `/system/routerboard/print`

UI:

- Summary card: Router Status
- Summary card: CPU Load
- Summary card: Memory Usage
- Summary card: Uptime

## Phase 2: PPPoE Analytics

Tambah insight user PPPoE.

Data:

- Total PPPoE secrets
- Active PPPoE sessions
- Offline PPPoE users
- Online ratio
- Active session list
- Client IP
- Caller ID / MAC
- Uptime

RouterOS API commands:

- `/ppp/secret/print`
- `/ppp/active/print`

UI:

- Summary card: Total Users
- Summary card: Online Users
- Summary card: Offline Users
- Summary card: Online Ratio
- Table: active PPPoE sessions

## Phase 3: Interface Traffic

Pantau interface dan traffic dasar.

Data:

- Interface name
- Type
- Running status
- Disabled status
- RX bytes
- TX bytes
- Optional live traffic sample

RouterOS API commands:

- `/interface/print`
- `/interface/monitor-traffic`

UI:

- Interface table
- Badge up/down
- RX/TX formatted bytes
- Optional refresh every 5-10 seconds

## Phase 4: Bandwidth / Queue

Pantau simple queue dan limit bandwidth.

Data:

- Queue name
- Target
- Max limit upload/download
- Disabled status
- Optional current usage if available

RouterOS API commands:

- `/queue/simple/print`
- `/ppp/profile/print`

UI:

- Queue table
- Limit upload/download columns
- Disabled indicator

## Phase 5: Logs & Events

Tampilkan event penting dari router.

Data:

- Recent logs
- PPPoE disconnect/connect logs
- Interface down/up logs
- Login failure logs
- Critical/error logs

RouterOS API commands:

- `/log/print`

UI:

- Log table
- Topic filter
- Severity badge
- Search by message/topic

## Phase 6: UI Structure

Layout dashboard:

- Overview
- PPPoE
- Interfaces
- Queues
- Logs

Behavior:

- Page always renders first.
- API calls run in background.
- Every section has loading, success, empty, and failed state.
- Failed section does not block other sections.
- Refresh button can reload all resources.

## Proposed Backend Structure

Keep files small and easier to maintain.

```text
index.php
api.php
database.php
routeros_api.class.php
services/MikrotikService.php
```

Endpoint plan:

```text
api.php?resource=overview
api.php?resource=pppoe
api.php?resource=interfaces
api.php?resource=queues
api.php?resource=logs
api.php?resource=mikrotik_instances
api.php?resource=test_connection&id=1
api.php?resource=set_default&id=1
```

Service methods:

```text
getOverview()
getPppoe()
getInterfaces()
getQueues()
getLogs()
```

## Recommended Build Order

1. Use existing PostgreSQL Docker on host port `8011`.
2. Create `mikrotik_instances` migration.
3. Split `api.php` from `index.php`.
4. Create `services/MikrotikService.php`.
5. Move existing PPPoE fetch into service.
6. Add Settings UI for MikroTik configs.
7. Add instance selector in dashboard header.
8. Add overview endpoint.
9. Update dashboard overview cards.
10. Add interface endpoint and table.
11. Add logs endpoint and table.
12. Add queues endpoint and table.

## Permission Checks

If data returns empty while connection succeeds, check RouterOS user permission.

Useful commands from MikroTik terminal:

```text
/user print
/user group print
/ppp/secret/print
/ppp/active/print
/system/resource/print
/interface/print
```

API user likely needs read permission for:

- PPP
- system resource
- interfaces
- queues
- logs

## MVP Scope

Start with Phase 1 + Phase 2.

Reason:

- Fastest visible value.
- Validates API permissions early.
- Keeps dashboard useful even when PPPoE data empty.
- Low risk before adding live traffic and logs.
