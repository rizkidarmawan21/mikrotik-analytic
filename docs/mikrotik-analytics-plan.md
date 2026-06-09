# MikroTik Analytics Plan

## Goal

Bangun dashboard monitoring MikroTik yang tetap bisa diakses walau koneksi API gagal. Data MikroTik dimuat async dari backend, dengan empty state dan status koneksi yang jelas.

## Current State

- Frontend render dulu, lalu fetch data lewat `api.php?resource=pppoe`.
- Koneksi MikroTik disimpan di PostgreSQL table `mikrotik_instances`.
- PostgreSQL development DB pakai existing Docker container `postgres-docker-db-pg-local-1` via host port `8011`.
- API RouterOS connect berhasil.
- Data PPPoE sudah support pagination 30 rows, search username/IP/caller ID, dan cache singkat untuk anti-spam refresh.
- RouterOS API client sudah support login password mode dan fallback challenge mode.
- Dashboard sudah punya auth username/password, role `admin`/`member`, user CRUD admin-only, dan access log admin-only.

## Access Control Model

- Dashboard tenant-aware.
- `superadmin` akses semua tenant, user, access log, dan MikroTik instance.
- `tenant_admin` manage user dan MikroTik dalam tenant sendiri.
- `member` cuma view instance yang dipasangkan.
- Per-router permission hidup di `user_mikrotik_permissions` dengan `can_view` dan `can_manage`.
- API filter source of truth. UI hide cuma convenience.
- Dashboard sudah punya PWA manifest, service worker, icon, dan tombol Add to Home Screen.

## Plan Validation

Plan fase analitik di bawah masih valid. Yang perlu diverifikasi per router:

- Permission user API MikroTik. User butuh minimal read untuk `/system/*`, `/ppp/*`, `/interface/*`, `/queue/*`, dan `/log/print`.
- `/interface/monitor-traffic` lebih cocok untuk live sample, bukan cache lama. Pakai interval 5-10 detik dan endpoint terpisah supaya dashboard utama tidak berat.
- `/log/print` bisa besar. Batasi `.proplist`, limit dari backend, dan filter topic/message.
- Queue data beda-beda antar router. `/queue/simple/print` valid untuk simple queue, tapi instalasi yang pakai queue tree perlu endpoint tambahan nanti.
- PWA install butuh HTTPS di server production. Localhost tetap bisa untuk testing.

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

Status: implemented.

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

Official docs note:

- `/interface print stats` exposes interface counters.
- `/interface monitor-traffic` exposes live bits/packets per second.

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

Official docs note:

- `/queue simple` is valid for simple queue analytics.
- Installations that use queue tree need extra support later.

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

Official docs note:

- `/log/print` is valid, but must be limited/filtered because router logs can grow large.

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

## Phase 7: PWA

Goal:

- Dashboard bisa di-install ke Home Screen mobile.
- User non-tech punya tombol jelas `Add to Home Screen`.
- App tetap buka halaman offline sederhana kalau server/koneksi sedang putus.

Files:

- `manifest.json`
- `sw.js`
- `offline.html`
- `icons/icon-192.png`
- `icons/icon-512.png`

Behavior:

- Android Chrome: tombol memunculkan native install prompt kalau browser support.
- iOS Safari: tombol memunculkan instruksi manual Share -> Add to Home Screen.
- Service worker tidak cache endpoint `api.php`, supaya data MikroTik tetap fresh dan tidak tampil stale.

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
