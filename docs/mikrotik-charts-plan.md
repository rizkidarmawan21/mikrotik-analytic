# Interactive Charts MikroTik Analytics

## Summary

Add interactive dashboard charts without changing current summary cards/table design. Charts use existing RouterOS API data plus interface counters for richer visual analytics.

## Key Changes

- Add `api.php?resource=charts`.
- Add `MikrotikService::getCharts($instance)`.
- Add Chart.js via CDN.
- Add chart section below summary cards and above PPPoE table.
- Poll charts every 10 seconds, paused when tab hidden.

## Chart V1

- Health trend line:
  - CPU load
  - memory usage
  - disk usage
- PPPoE donut:
  - online users
  - offline users
- Top interface traffic bar:
  - RX Mbps
  - TX Mbps
  - calculated in browser from `/interface/print` byte counter deltas

## Safety

- Use `/interface/print` counters for v1; avoid streaming `/interface/monitor-traffic`.
- Exclude dynamic `<pppoe-*>` and PPP tunnel interfaces from top interface chart.
- Keep backend cache/rate guard so polling does not spam RouterOS.
- No database migration for v1; trend history lives in browser memory only.

## Test Plan

- Confirm implementation branch is not `main`.
- Run `php -l` on changed PHP files.
- Smoke `api.php?resource=charts` with logged-in session.
- Verify mobile chart layout has no horizontal scroll.
- Verify charts update without refresh button.
- Verify chart polling pauses when tab hidden.
