<?php
require_once __DIR__ . '/auth.php';

$authUser = hydrateAuthUser(requireLogin(false));
logAccess('dashboard_view', [], $authUser);
$isFullAccess = in_array($authUser['role'] ?? 'member', ['superadmin', 'tenant_admin'], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring PPPoE MikroTik</title>
    <meta name="theme-color" content="#0f172a">
    <meta name="application-name" content="MikroTik Analytics">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="MikroTik">
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .dashboard-stats .card { min-height: 118px; }
        .dashboard-stats .stat-label {
            color: #6c757d;
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
        }
        .dashboard-stats .stat-value {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.1;
        }
        .dashboard-stats .stat-meta {
            color: #6c757d;
            font-size: 0.875rem;
        }
        .realtime-note {
            color: #6c757d;
            font-size: 9px;
            line-height: 1.3;
        }
        #connectionStatus {
            padding: 0.55rem 0.75rem;
            font-size: 0.85rem;
        }
        #connectionStatus .status-dot {
            width: 8px;
            height: 8px;
        }
        #lastUpdated {
            font-size: 0.75rem;
            white-space: nowrap;
        }
        .card-stat { border-left: 5px solid #0d6efd; }
        .card-active { border-left: 5px solid #198754; }
        .card-router { border-left: 5px solid #0f172a; }
        .card-warning { border-left: 5px solid #ffc107; }
        .card-danger { border-left: 5px solid #dc3545; }
        .status-dot {
            width: 10px;
            height: 10px;
            display: inline-block;
            border-radius: 50%;
            background: #6c757d;
        }
        .status-dot.connected { background: #198754; }
        .status-dot.failed { background: #dc3545; }
        .settings-panel,
        .users-panel,
        .access-logs-panel {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            z-index: 1050;
            overflow-y: auto;
            padding: 32px 16px;
        }
        .settings-panel.open { display: block; }
        .users-panel.open { display: block; }
        .access-logs-panel.open { display: block; }
        .client-detail-panel.open { display: block; }
        .settings-dialog,
        .users-dialog,
        .access-logs-dialog,
        .client-detail-dialog {
            max-width: 980px;
            margin: 0 auto;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
        }
        .install-help {
            position: fixed;
            right: 16px;
            bottom: 16px;
            max-width: min(360px, calc(100vw - 32px));
            z-index: 1040;
            display: none;
        }
        .install-help.show { display: block; }
        .client-row { cursor: pointer; }
        .client-row:hover { --bs-table-bg: #e9f2ff; }
        .detail-table th {
            width: 220px;
            color: #6c757d;
            text-transform: uppercase;
            font-size: 0.78rem;
        }
        .detail-table td { font-weight: 600; }
        @media (max-width: 767.98px) {
            .dashboard-stats { --bs-gutter-x: 0.55rem; --bs-gutter-y: 0.55rem; }
            .dashboard-stats > [class*="col-"] { width: 33.333333%; flex: 0 0 auto; margin-bottom: 0 !important; }
            .dashboard-stats > [class*="col-"]:nth-last-child(2):nth-child(3n + 1) { margin-left: 16.666667%; }
            .dashboard-stats .card { min-height: 94px; padding: 0.6rem !important; border-left-width: 4px; }
            .dashboard-stats .stat-label { font-size: 0.52rem; line-height: 1.15; }
            .dashboard-stats .stat-value { font-size: 1.2rem; line-height: 1.05; }
            .dashboard-stats .stat-value .fs-6 { font-size: 0.62rem !important; }
            .dashboard-stats .stat-meta { font-size: 0.6rem; line-height: 1.2; }
            #routerIdentity {
                max-width: 100%;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: 0.85rem;
            }
            .pppoe-table table,
            .pppoe-table thead,
            .pppoe-table tbody,
            .pppoe-table tr,
            .pppoe-table th,
            .pppoe-table td {
                display: block;
                width: 100%;
            }
            .pppoe-table table { min-width: 0; }
            .pppoe-table thead { display: none; }
            .pppoe-table tr {
                padding: 0.85rem;
                border-bottom: 1px solid #dee2e6;
                background: #fff;
            }
            .pppoe-table tr:nth-child(odd) { background: #f8f9fa; }
            .pppoe-table td {
                border: 0;
                padding: 0.2rem 0;
                font-size: 0.88rem;
                display: flex;
                justify-content: space-between;
                gap: 1rem;
                align-items: flex-start;
            }
            .pppoe-table td::before {
                content: attr(data-label);
                color: #6c757d;
                font-weight: 700;
                flex: 0 0 38%;
            }
            .pppoe-table td > * {
                max-width: 62%;
                overflow-wrap: anywhere;
                text-align: right;
            }
            .pppoe-table td[colspan] {
                display: block;
                text-align: center;
            }
            .pppoe-table td[colspan]::before { display: none; }
            .pppoe-table td[colspan] > * {
                max-width: 100%;
                text-align: center;
            }
            .detail-table th { width: 42%; }
            .detail-table th,
            .detail-table td { font-size: 0.78rem; }
            #connectionStatus {
                padding: 0.5rem 0.65rem;
                font-size: 0.76rem;
                gap: 0.5rem !important;
            }
            #connectionStatus .status-dot {
                width: 8px;
                height: 8px;
                margin-right: 0.35rem !important;
            }
            #lastUpdated {
                font-size: 0.68rem;
                white-space: nowrap;
            }
            .pppoe-card .card-header {
                padding: 0.75rem 0.85rem;
                gap: 0.75rem;
            }
            .pppoe-card .card-header h5 {
                font-size: 1rem;
                line-height: 1.2;
            }
            #refreshButton {
                padding: 0.35rem 0.55rem;
                font-size: 0.8rem;
                line-height: 1.15;
                min-width: 86px;
            }
            .pppoe-card .card-body.border-bottom {
                padding: 0.85rem;
            }
            .pppoe-card .form-label {
                font-size: 0.75rem;
                margin-bottom: 0.25rem;
            }
        }
    </style>
</head>
<body>

<div class="container my-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="mb-0">Dashboard Monitoring PPPoE</h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted">Login: <?= htmlspecialchars($authUser['username']) ?></span>
            <span class="badge text-bg-<?= ($authUser['role'] ?? 'member') === 'superadmin' ? 'primary' : (($authUser['role'] ?? 'member') === 'tenant_admin' ? 'info' : 'secondary') ?>"><?= htmlspecialchars($authUser['role'] ?? 'member') ?></span>
            <span class="badge text-bg-success">Live</span>
            <select id="instanceSelect" class="form-select form-select-sm" style="min-width: 240px;">
                <option value="">Loading MikroTik...</option>
            </select>
            <?php if (in_array($authUser['role'] ?? 'member', ['superadmin', 'tenant_admin'], true)): ?>
                <button id="settingsButton" type="button" class="btn btn-sm btn-outline-dark">Settings</button>
            <?php endif; ?>
            <?php if ($isFullAccess): ?>
                <button id="usersButton" type="button" class="btn btn-sm btn-outline-dark">Users</button>
                <button id="accessLogsButton" type="button" class="btn btn-sm btn-outline-dark">Access Log</button>
            <?php endif; ?>
            <button id="installAppButton" type="button" class="btn btn-sm btn-success d-none">Add to Home Screen</button>
            <a href="logout.php" class="btn btn-sm btn-outline-danger">Logout</a>
        </div>
    </div>

    <div id="connectionStatus" class="alert alert-secondary d-flex align-items-center justify-content-between gap-3" role="status">
        <span><span id="statusDot" class="status-dot me-2"></span><span id="statusText">Frontend siap. Menghubungkan ke MikroTik...</span></span>
        <span id="lastUpdated" class="small text-muted"></span>
    </div>
    <div class="realtime-note mb-3">
        * Data diperbarui otomatis secara berkala untuk menjaga dashboard tetap responsif tanpa membebani RouterOS; angka bisa sedikit berbeda dari kondisi server pada detik yang sama.
    </div>

    <div class="row dashboard-stats mb-4">
        <div class="col-md-3 mb-3">
            <div class="card card-router shadow-sm p-3 h-100">
                <div class="stat-label">Router</div>
                <div class="stat-value text-dark mb-1" id="routerIdentity">-</div>
                <div class="stat-meta"><span id="routerBoard">-</span> | <span id="routerVersion">-</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card card-warning shadow-sm p-3 h-100">
                <div class="stat-label">CPU Load</div>
                <div class="stat-value text-dark"><span id="cpuLoad">0</span><span class="fs-6 text-muted">%</span></div>
                <div class="stat-meta">Uptime: <span id="routerUptime">-</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card card-active shadow-sm p-3 h-100">
                <div class="stat-label">Memory Usage</div>
                <div class="stat-value text-success"><span id="memoryUsage">0</span><span class="fs-6 text-muted">%</span></div>
                <div class="stat-meta"><span id="memoryUsed">-</span> / <span id="memoryTotal">-</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm p-3 h-100">
                <div class="stat-label">Disk Usage</div>
                <div class="stat-value text-dark"><span id="diskUsage">0</span><span class="fs-6 text-muted">%</span></div>
                <div class="stat-meta"><span id="diskUsed">-</span> / <span id="diskTotal">-</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card card-danger shadow-sm p-3 h-100">
                <div class="stat-label">Offline User</div>
                <div class="stat-value text-danger"><span id="totalOffline">0</span> <span class="fs-6 text-muted">Client</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card shadow-sm p-3 h-100">
                <div class="stat-label">Online Ratio</div>
                <div class="stat-value text-dark"><span id="onlineRatio">0</span><span class="fs-6 text-muted">%</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card card-stat shadow-sm p-3 h-100">
                <div class="stat-label">Total User Terdaftar</div>
                <div class="stat-value text-dark"><span id="totalSecrets">0</span> <span class="fs-6 text-muted">Client</span></div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card card-active shadow-sm p-3 h-100">
                <div class="stat-label">User Aktif Terkoneksi</div>
                <div class="stat-value text-success"><span id="totalActive">0</span> <span class="fs-6 text-muted">Online</span></div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm pppoe-card">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Daftar Koneksi PPPoE Aktif</h5>
            <button id="refreshButton" type="button" class="btn btn-sm btn-primary">Refresh Data</button>
        </div>
        <div class="card-body border-bottom">
            <div class="row g-3 align-items-end">
                <div class="col-md-8">
                    <label for="searchInput" class="form-label">Search</label>
                    <input id="searchInput" class="form-control" placeholder="ex: username, IP, caller ID">
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <button id="searchButton" type="button" class="btn btn-primary w-50">Search</button>
                        <button id="clearSearchButton" type="button" class="btn btn-outline-secondary w-50">Clear</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive pppoe-table">
                <table class="table table-hover table-striped mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No</th>
                            <th>Username</th>
                            <th>IP Address (Client)</th>
                            <th>Caller ID (MAC)</th>
                            <th>Uptime</th>
                        </tr>
                    </thead>
                    <tbody id="pppoeRows">
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Data belum dimuat. Frontend tetap bisa diakses.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div id="paginationInfo" class="small text-muted">Showing 0 data</div>
            <div class="btn-group">
                <button id="prevPageButton" type="button" class="btn btn-sm btn-outline-secondary">Prev</button>
                <button id="nextPageButton" type="button" class="btn btn-sm btn-outline-secondary">Next</button>
            </div>
        </div>
    </div>
</div>

<div id="settingsPanel" class="settings-panel" aria-hidden="true">
    <div class="settings-dialog">
        <div class="d-flex justify-content-between align-items-center border-bottom px-4 py-3">
            <h5 class="mb-0">MikroTik Settings</h5>
            <button id="closeSettingsButton" type="button" class="btn btn-sm btn-outline-secondary">Close</button>
        </div>
        <div class="p-4">
            <div id="settingsMessage" class="alert d-none" role="status"></div>

            <form id="instanceForm" class="row g-3 mb-4">
                <input type="hidden" id="instanceId">
                <input type="hidden" id="instanceTenant">
                <div class="col-md-4">
                    <label for="instanceName" class="form-label">Name</label>
                    <input id="instanceName" class="form-control" required placeholder="ex: Router Kantor">
                </div>
                <div class="col-md-4">
                    <label for="instanceHost" class="form-label">Host / IP</label>
                    <input id="instanceHost" class="form-control" required placeholder="ex: 192.168.1.1">
                </div>
                <div class="col-md-2">
                    <label for="instancePort" class="form-label">Port</label>
                    <input id="instancePort" type="number" min="1" max="65535" class="form-control" required value="8728">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="form-check">
                        <input id="instanceDefault" class="form-check-input" type="checkbox">
                        <label for="instanceDefault" class="form-check-label">Default</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <label for="instanceUsername" class="form-label">Username</label>
                    <input id="instanceUsername" class="form-control" required placeholder="ex: api-readonly">
                </div>
                <div class="col-md-4">
                    <label for="instancePassword" class="form-label">Password</label>
                    <div class="input-group">
                        <input id="instancePassword" type="password" class="form-control" placeholder="ex: kosongkan saat edit jika tidak diganti">
                        <button id="toggleInstancePasswordButton" class="btn btn-outline-secondary" type="button" aria-label="Show password">Show</button>
                    </div>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="form-check">
                        <input id="instanceActive" class="form-check-input" type="checkbox" checked>
                        <label for="instanceActive" class="form-check-label">Active</label>
                    </div>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button id="saveInstanceButton" type="submit" class="btn btn-primary w-100">Save</button>
                </div>
                <div class="col-12">
                    <button id="resetFormButton" type="button" class="btn btn-sm btn-outline-secondary">New Config</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Tenant</th>
                            <th>Host</th>
                            <th>Port</th>
                            <th>User</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="instancesRows">
                        <tr><td colspan="7" class="text-center text-muted py-4">Loading config...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($isFullAccess): ?>
<div id="usersPanel" class="users-panel" aria-hidden="true">
    <div class="users-dialog">
        <div class="d-flex justify-content-between align-items-center border-bottom px-4 py-3">
            <h5 class="mb-0">Users Management</h5>
            <button id="closeUsersButton" type="button" class="btn btn-sm btn-outline-secondary">Close</button>
        </div>
        <div class="p-4">
            <div id="usersMessage" class="alert d-none" role="status"></div>

            <form id="userForm" class="row g-3 mb-4">
                <input type="hidden" id="userId">
                <input type="hidden" id="userTenant">
                <div class="col-md-4">
                    <label for="userUsername" class="form-label">Username</label>
                    <input id="userUsername" class="form-control" required placeholder="ex: admin-monitoring">
                </div>
                <div class="col-md-4">
                    <label for="userPassword" class="form-label">Password</label>
                    <div class="input-group">
                        <input id="userPassword" type="password" class="form-control" placeholder="ex: kosongkan saat edit jika tidak diganti">
                        <button id="toggleUserPasswordButton" class="btn btn-outline-secondary" type="button" aria-label="Show password">Show</button>
                    </div>
                </div>
                <div class="col-md-2">
                    <label for="userRole" class="form-label">Role</label>
                    <select id="userRole" class="form-select">
                        <option value="member">Member</option>
                        <option value="tenant_admin">Tenant Admin</option>
                        <option value="superadmin">Superadmin</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="form-check">
                        <input id="userActive" class="form-check-input" type="checkbox" checked>
                        <label for="userActive" class="form-check-label">Active</label>
                    </div>
                </div>
                <div class="col-md-12 col-lg-2 d-flex align-items-end">
                    <button id="saveUserButton" type="submit" class="btn btn-primary w-100">Save</button>
                </div>
                <div class="col-12">
                    <label class="form-label">Akses MikroTik</label>
                    <div id="userPermissions" class="border rounded p-2 small"></div>
                </div>
                <div class="col-12">
                    <button id="resetUserFormButton" type="button" class="btn btn-sm btn-outline-secondary">New User</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Tenant</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Created</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="usersRows">
                        <tr><td colspan="7" class="text-center text-muted py-4">Loading users...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isFullAccess): ?>
<div id="accessLogsPanel" class="access-logs-panel" aria-hidden="true">
    <div class="access-logs-dialog">
        <div class="d-flex justify-content-between align-items-center border-bottom px-4 py-3">
            <h5 class="mb-0">Access Log</h5>
            <button id="closeAccessLogsButton" type="button" class="btn btn-sm btn-outline-secondary">Close</button>
        </div>
        <div class="p-4">
            <div class="d-flex justify-content-end mb-3">
                <button id="refreshLogsButton" type="button" class="btn btn-sm btn-outline-secondary">Refresh Logs</button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>User</th>
                            <th>Event</th>
                            <th>Method</th>
                            <th>Path</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody id="accessLogRows">
                        <tr><td colspan="6" class="text-center text-muted py-4">Loading logs...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div id="clientDetailPanel" class="settings-panel client-detail-panel" aria-hidden="true">
    <div class="client-detail-dialog">
        <div class="d-flex justify-content-between align-items-center border-bottom px-4 py-3">
            <h5 id="clientDetailHeader" class="mb-0">Detail Client</h5>
            <button id="closeClientDetailButton" type="button" class="btn btn-sm btn-outline-secondary">Close</button>
        </div>
        <div class="p-4">
            <div class="table-responsive">
                <table class="table table-sm detail-table mb-0">
                    <tbody id="clientDetailBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="installHelp" class="install-help">
    <div class="alert alert-info shadow-sm mb-0">
        <div class="d-flex justify-content-between gap-3">
            <div>
                <strong>Add to Home Screen</strong>
                <div id="installHelpText" class="small mt-1">Buka menu browser, lalu pilih Add to Home Screen / Install App.</div>
            </div>
            <button id="closeInstallHelpButton" type="button" class="btn-close" aria-label="Close"></button>
        </div>
    </div>
</div>

<script>
const currentUserRole = <?= json_encode($authUser['role'] ?? 'member') ?>;
const currentUserTenantId = <?= json_encode($authUser['tenant_id'] ?? null) ?>;
const canManageUsers = ['superadmin', 'tenant_admin'].includes(currentUserRole);
const statusBox = document.getElementById('connectionStatus');
const statusDot = document.getElementById('statusDot');
const statusText = document.getElementById('statusText');
const lastUpdated = document.getElementById('lastUpdated');
const totalSecrets = document.getElementById('totalSecrets');
const totalActive = document.getElementById('totalActive');
const totalOffline = document.getElementById('totalOffline');
const onlineRatio = document.getElementById('onlineRatio');
const routerIdentity = document.getElementById('routerIdentity');
const routerBoard = document.getElementById('routerBoard');
const routerVersion = document.getElementById('routerVersion');
const routerUptime = document.getElementById('routerUptime');
const cpuLoad = document.getElementById('cpuLoad');
const memoryUsage = document.getElementById('memoryUsage');
const memoryUsed = document.getElementById('memoryUsed');
const memoryTotal = document.getElementById('memoryTotal');
const diskUsage = document.getElementById('diskUsage');
const diskUsed = document.getElementById('diskUsed');
const diskTotal = document.getElementById('diskTotal');
const pppoeRows = document.getElementById('pppoeRows');
const clientDetailPanel = document.getElementById('clientDetailPanel');
const closeClientDetailButton = document.getElementById('closeClientDetailButton');
const clientDetailHeader = document.getElementById('clientDetailHeader');
const clientDetailBody = document.getElementById('clientDetailBody');
const refreshButton = document.getElementById('refreshButton');
const searchInput = document.getElementById('searchInput');
const searchButton = document.getElementById('searchButton');
const clearSearchButton = document.getElementById('clearSearchButton');
const paginationInfo = document.getElementById('paginationInfo');
const prevPageButton = document.getElementById('prevPageButton');
const nextPageButton = document.getElementById('nextPageButton');
const instanceSelect = document.getElementById('instanceSelect');
const settingsPanel = document.getElementById('settingsPanel');
const settingsButton = document.getElementById('settingsButton');
const closeSettingsButton = document.getElementById('closeSettingsButton');
const settingsMessage = document.getElementById('settingsMessage');
const usersPanel = document.getElementById('usersPanel');
const usersButton = document.getElementById('usersButton');
const closeUsersButton = document.getElementById('closeUsersButton');
const accessLogsPanel = document.getElementById('accessLogsPanel');
const accessLogsButton = document.getElementById('accessLogsButton');
const closeAccessLogsButton = document.getElementById('closeAccessLogsButton');
const usersMessage = document.getElementById('usersMessage');
const userForm = document.getElementById('userForm');
const usersRows = document.getElementById('usersRows');
const resetUserFormButton = document.getElementById('resetUserFormButton');
const userPassword = document.getElementById('userPassword');
const toggleUserPasswordButton = document.getElementById('toggleUserPasswordButton');
const userPermissions = document.getElementById('userPermissions');
const instanceForm = document.getElementById('instanceForm');
const instancesRows = document.getElementById('instancesRows');
const resetFormButton = document.getElementById('resetFormButton');
const refreshLogsButton = document.getElementById('refreshLogsButton');
const accessLogRows = document.getElementById('accessLogRows');
const instancePassword = document.getElementById('instancePassword');
const toggleInstancePasswordButton = document.getElementById('toggleInstancePasswordButton');
const userTenant = document.getElementById('userTenant');
const installAppButton = document.getElementById('installAppButton');
const installHelp = document.getElementById('installHelp');
const installHelpText = document.getElementById('installHelpText');
const closeInstallHelpButton = document.getElementById('closeInstallHelpButton');

let instances = [];
let dashboardUsers = [];
let tenants = [];
let currentClients = [];
let deferredInstallPrompt = null;
let overviewTimer = null;
let pppoeTimer = null;
let currentPage = 1;
let latestMeta = {
    total_active: 0,
    filtered_active: 0,
    page: 1,
    per_page: 30,
    total_pages: 0,
};

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function setStatus(type, message) {
    statusBox.className = `alert alert-${type} d-flex align-items-center justify-content-between gap-3`;
    statusDot.className = `status-dot me-2 ${type === 'success' ? 'connected' : type === 'danger' ? 'failed' : ''}`;
    statusText.textContent = message;
}

function setSettingsMessage(type, message) {
    settingsMessage.className = `alert alert-${type}`;
    settingsMessage.textContent = message;
}

function clearSettingsMessage() {
    settingsMessage.className = 'alert d-none';
    settingsMessage.textContent = '';
}

function setUsersMessage(type, message) {
    if (!usersMessage) return;
    usersMessage.className = `alert alert-${type}`;
    usersMessage.textContent = message;
}

function clearUsersMessage() {
    if (!usersMessage) return;
    usersMessage.className = 'alert d-none';
    usersMessage.textContent = '';
}

function renderRows(clients, page, perPage) {
    currentClients = clients;

    if (!clients.length) {
        pppoeRows.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Tidak ada pengguna PPPoE yang aktif saat ini.</td></tr>';
        return;
    }

    pppoeRows.innerHTML = clients.map((client, index) => `
        <tr class="client-row" data-client-index="${index}" title="Klik untuk lihat detail">
            <td data-label="No"><span>${((page - 1) * perPage) + index + 1}</span></td>
            <td data-label="Username"><strong>${escapeHtml(client.name)}</strong></td>
            <td data-label="IP Address"><span class="badge bg-secondary">${escapeHtml(client.address)}</span></td>
            <td data-label="Caller ID"><code>${escapeHtml(client.caller_id)}</code></td>
            <td data-label="Uptime"><span>${escapeHtml(client.uptime)}</span></td>
        </tr>
    `).join('');
}

function renderClientDetail(client) {
    const items = [
        ['Username', client.name],
        ['IP Address', client.address],
        ['Caller ID', client.caller_id],
        ['Service', client.service],
        ['Profile', client.profile],
        ['Local Address', client.local_address],
        ['Remote Address', client.remote_address],
        ['Routes', client.routes],
        ['IPv6 Routes', client.ipv6_routes],
        ['Uptime', client.uptime],
        ['Raw Uptime', client.raw_uptime],
        ['Session ID', client.session_id],
        ['Encoding', client.encoding],
        ['Radius', client.radius],
        ['Active Limit In', client.limit_bytes_in],
        ['Active Limit Out', client.limit_bytes_out],
        ['Secret Limit In', client.secret_limit_bytes_in],
        ['Secret Limit Out', client.secret_limit_bytes_out],
        ['Disabled', client.disabled],
        ['Last Logged Out', client.last_logged_out],
        ['Last Caller ID', client.last_caller_id],
        ['Last Disconnect Reason', client.last_disconnect_reason],
        ['Comment', client.comment],
        ['Active ID', client.id],
    ];

    clientDetailHeader.textContent = `Detail ${client.name || '-'}`;
    clientDetailBody.innerHTML = items.map(([label, value]) => `
        <tr>
            <th>${escapeHtml(label)}</th>
            <td class="text-break">${escapeHtml(value || '-')}</td>
        </tr>
    `).join('');
}

function openClientDetail(client) {
    renderClientDetail(client);
    clientDetailPanel.classList.add('open');
    clientDetailPanel.setAttribute('aria-hidden', 'false');
}

function setTableLoading() {
    pppoeRows.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Loading data PPPoE...</td></tr>';
}

function setPaginationLoading(isLoading) {
    searchButton.disabled = isLoading;
    clearSearchButton.disabled = isLoading;
    if (isLoading) {
        prevPageButton.disabled = true;
        nextPageButton.disabled = true;
        prevPageButton.dataset.originalText = prevPageButton.textContent;
        nextPageButton.dataset.originalText = nextPageButton.textContent;
        paginationInfo.textContent = 'Loading data...';
        prevPageButton.textContent = 'Loading...';
        nextPageButton.textContent = 'Loading...';
        return;
    }

    prevPageButton.textContent = prevPageButton.dataset.originalText || 'Prev';
    nextPageButton.textContent = nextPageButton.dataset.originalText || 'Next';
}

function renderPagination(meta) {
    latestMeta = meta;
    const search = searchInput.value.trim();
    const totalPages = meta.total_pages || 0;
    const page = meta.page || 1;
    const filtered = meta.filtered_active || 0;
    const total = meta.total_active || 0;
    const start = filtered > 0 ? ((page - 1) * meta.per_page) + 1 : 0;
    const end = filtered > 0 ? Math.min(page * meta.per_page, filtered) : 0;

    paginationInfo.textContent = search
        ? `Showing ${start}-${end} of ${filtered} filtered from ${total} active users`
        : `Showing ${start}-${end} of ${total} active users`;
    prevPageButton.disabled = page <= 1;
    nextPageButton.disabled = totalPages === 0 || page >= totalPages;
}

function selectedInstanceId() {
    return instanceSelect.value || '';
}

function selectedInstanceTenantId() {
    return Number(currentUserTenantId || 0);
}

function renderTenantSelect(select, selectedId = '') {
    if (!select) return;
    if (!tenants.length) {
        select.innerHTML = '<option value="">Default</option>';
        return;
    }

    select.innerHTML = tenants.map((tenant) => `
        <option value="${tenant.id}" ${String(tenant.id) === String(selectedId) ? 'selected' : ''}>${escapeHtml(tenant.name)}</option>
    `).join('');
}

function renderInstanceSelect() {
    if (!instances.length) {
        instanceSelect.innerHTML = '<option value="">Belum ada MikroTik</option>';
        return;
    }

    instanceSelect.innerHTML = instances.map((item) => `
        <option value="${item.id}" ${item.is_default ? 'selected' : ''}>
            ${escapeHtml(item.name)} (${escapeHtml(item.host)}:${item.port})
        </option>
    `).join('');
    if (userTenant) userTenant.value = selectedInstanceTenantId();
}

function renderInstancesTable() {
    if (!instances.length) {
        instancesRows.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Belum ada config MikroTik.</td></tr>';
        return;
    }

    instancesRows.innerHTML = instances.map((item) => `
        <tr>
            <td>
                <strong>${escapeHtml(item.name)}</strong>
                ${item.is_default ? '<span class="badge text-bg-primary ms-1">Default</span>' : ''}
            </td>
            <td>${escapeHtml(item.tenant_name || item.tenant_id || '-')}</td>
            <td>${escapeHtml(item.host)}</td>
            <td>${item.port}</td>
            <td>${escapeHtml(item.username)}</td>
            <td><span class="badge text-bg-${item.last_status === 'connected' ? 'success' : item.last_status === 'failed' ? 'danger' : 'secondary'}">${escapeHtml(item.last_status || 'unknown')}</span></td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-success" data-action="test" data-id="${item.id}">Test</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-action="edit" data-id="${item.id}">Edit</button>
                <button type="button" class="btn btn-sm btn-outline-dark" data-action="default" data-id="${item.id}">Set Default</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-action="delete" data-id="${item.id}">Delete</button>
            </td>
        </tr>
    `).join('');
}

function renderAccessLogs(rows) {
    if (!rows.length) {
        accessLogRows.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Belum ada access log.</td></tr>';
        return;
    }

    accessLogRows.innerHTML = rows.map((row) => `
        <tr>
            <td>${escapeHtml(row.created_at)}</td>
            <td>${escapeHtml(row.username || '-')}</td>
            <td><span class="badge text-bg-secondary">${escapeHtml(row.event)}</span></td>
            <td>${escapeHtml(row.method || '-')}</td>
            <td><code>${escapeHtml(row.path || '-')}</code></td>
            <td>${escapeHtml(row.ip_address || '-')}</td>
        </tr>
    `).join('');
}

function renderUsersTable() {
    if (!usersRows) return;

    if (!dashboardUsers.length) {
        usersRows.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Belum ada user.</td></tr>';
        return;
    }

    usersRows.innerHTML = dashboardUsers.map((user) => `
        <tr>
            <td><strong>${escapeHtml(user.username)}</strong></td>
            <td>${escapeHtml(user.tenant_name || '-')}</td>
            <td><span class="badge text-bg-${user.role === 'superadmin' ? 'primary' : user.role === 'tenant_admin' ? 'info' : 'secondary'}">${escapeHtml(user.role)}</span></td>
            <td><span class="badge text-bg-${user.is_active ? 'success' : 'secondary'}">${user.is_active ? 'Active' : 'Inactive'}</span></td>
            <td>${escapeHtml(user.last_login_at || '-')}</td>
            <td>${escapeHtml(user.created_at || '-')}</td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-primary" data-user-action="edit" data-id="${user.id}">Edit</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-user-action="delete" data-id="${user.id}">Delete</button>
            </td>
        </tr>
    `).join('');
}

function renderUserPermissions(selectedPermissions = []) {
    if (!userPermissions) return;
    if (!instances.length) {
        userPermissions.innerHTML = '<div class="text-muted">Belum ada MikroTik instance.</div>';
        return;
    }

    const byInstance = new Map((selectedPermissions || []).map((permission) => [String(permission.mikrotik_instance_id || permission.instance_id), permission]));
    userPermissions.innerHTML = instances.map((item) => {
        const permission = byInstance.get(String(item.id)) || {};
        const canView = Boolean(permission.can_view || permission.can_manage);
        const canManage = Boolean(permission.can_manage);
        return `
            <div class="d-flex flex-wrap align-items-center gap-3 border-bottom py-2">
                <div class="fw-semibold flex-grow-1">${escapeHtml(item.name)} <span class="text-muted">${escapeHtml(item.host)}</span></div>
                <label class="form-check-label"><input class="form-check-input me-1" type="checkbox" data-permission="view" data-instance-id="${item.id}" ${canView ? 'checked' : ''}> View</label>
                <label class="form-check-label"><input class="form-check-input me-1" type="checkbox" data-permission="manage" data-instance-id="${item.id}" ${canManage ? 'checked' : ''}> Manage</label>
            </div>
        `;
    }).join('');
}

function collectUserPermissions() {
    if (!userPermissions) return [];
    return instances.map((item) => {
        const view = userPermissions.querySelector(`input[data-permission="view"][data-instance-id="${item.id}"]`);
        const manage = userPermissions.querySelector(`input[data-permission="manage"][data-instance-id="${item.id}"]`);
        return {
            instance_id: item.id,
            can_view: Boolean(view?.checked || manage?.checked),
            can_manage: Boolean(manage?.checked),
        };
    });
}

async function apiFetch(url, options = {}) {
    const response = await fetch(url, {
        headers: { 'Content-Type': 'application/json' },
        cache: 'no-store',
        ...options,
    });
    const data = await response.json();
    if (!response.ok) {
        const details = data.errors
            ? Object.entries(data.errors).map(([field, message]) => `${field}: ${message}`).join(', ')
            : '';
        throw new Error(details ? `${data.message || 'Request gagal'} - ${details}` : (data.message || 'Request gagal'));
    }
    return data;
}

async function loadInstances() {
    try {
        const data = await apiFetch('api.php?resource=mikrotik_instances');
        instances = data.data || [];
        renderInstanceSelect();
        renderInstancesTable();
        renderUserPermissions();
    } catch (error) {
        instances = [];
        instanceSelect.innerHTML = '<option value="">Database belum siap</option>';
        instancesRows.innerHTML = `<tr><td colspan="6" class="text-danger py-4">${escapeHtml(error.message)}</td></tr>`;
        setStatus('danger', `Database belum siap: ${error.message}`);
    }
}

async function loadAccessLogs() {
    if (!canManageUsers || !accessLogRows) return;

    try {
        const data = await apiFetch('api.php?resource=access_logs');
        renderAccessLogs(data.data || []);
    } catch (error) {
        accessLogRows.innerHTML = `<tr><td colspan="6" class="text-danger py-4">${escapeHtml(error.message)}</td></tr>`;
    }
}

async function loadDashboardUsers() {
    if (!canManageUsers || !usersRows) return;

    try {
        const data = await apiFetch('api.php?resource=dashboard_users');
        dashboardUsers = data.data || [];
        renderUsersTable();
    } catch (error) {
        dashboardUsers = [];
        usersRows.innerHTML = `<tr><td colspan="7" class="text-danger py-4">${escapeHtml(error.message)}</td></tr>`;
    }
}

function resetOverview() {
    routerIdentity.textContent = '-';
    routerBoard.textContent = '-';
    routerVersion.textContent = '-';
    routerUptime.textContent = '-';
    cpuLoad.textContent = '0';
    memoryUsage.textContent = '0';
    memoryUsed.textContent = '-';
    memoryTotal.textContent = '-';
    diskUsage.textContent = '0';
    diskUsed.textContent = '-';
    diskTotal.textContent = '-';
}

async function loadOverview(forceRefresh = false) {
    const id = selectedInstanceId();
    const params = new URLSearchParams({ resource: 'overview' });
    if (id) {
        params.set('instance_id', id);
    }
    if (forceRefresh) {
        params.set('force', '1');
    }

    try {
        const data = await apiFetch(`api.php?${params.toString()}`);
        routerIdentity.textContent = data.identity || '-';
        routerBoard.textContent = data.board || '-';
        routerVersion.textContent = data.version || '-';
        routerUptime.textContent = data.uptime || '-';
        cpuLoad.textContent = data.cpu_load || 0;
        memoryUsage.textContent = data.memory_used_percent || 0;
        memoryUsed.textContent = data.memory_used || '-';
        memoryTotal.textContent = data.memory_total || '-';
        diskUsage.textContent = data.disk_used_percent || 0;
        diskUsed.textContent = data.disk_used || '-';
        diskTotal.textContent = data.disk_total || '-';
    } catch (error) {
        resetOverview();
    }
}

function startRealtimePolling() {
    stopRealtimePolling();

    overviewTimer = window.setInterval(() => {
        if (!document.hidden) {
            loadOverview(false);
        }
    }, 5000);

    pppoeTimer = window.setInterval(() => {
        if (!document.hidden) {
            loadPppoeData(false, true);
        }
    }, 30000);
}

function stopRealtimePolling() {
    if (overviewTimer) {
        window.clearInterval(overviewTimer);
        overviewTimer = null;
    }
    if (pppoeTimer) {
        window.clearInterval(pppoeTimer);
        pppoeTimer = null;
    }
}

async function loadPppoeData(forceRefresh = false, silent = false) {
    if (!silent) {
        refreshButton.disabled = true;
        refreshButton.textContent = 'Loading...';
        setPaginationLoading(true);
        setTableLoading();
        setStatus('secondary', 'Frontend siap. Menghubungkan ke MikroTik...');
    }

    const id = selectedInstanceId();
    const params = new URLSearchParams({
        resource: 'pppoe',
        page: currentPage,
        per_page: 30,
        search: searchInput.value.trim(),
    });
    if (id) {
        params.set('instance_id', id);
    }
    if (forceRefresh) {
        params.set('force', '1');
    }
    const url = `api.php?${params.toString()}`;

    try {
        const data = await apiFetch(url);
        totalSecrets.textContent = data.total_secrets || 0;
        totalActive.textContent = data.total_active || 0;
        const offline = Math.max(0, (data.total_secrets || 0) - (data.total_active || 0));
        totalOffline.textContent = offline;
        onlineRatio.textContent = data.total_secrets > 0 ? Math.round(((data.total_active || 0) / data.total_secrets) * 100) : 0;
        currentPage = data.page || 1;
        renderRows(data.pppoe_active || [], currentPage, data.per_page || 30);
        renderPagination({
            total_active: data.total_active || 0,
            filtered_active: data.filtered_active || 0,
            page: data.page || 1,
            per_page: data.per_page || 30,
            total_pages: data.total_pages || 0,
        });
        if (!silent) {
            setStatus(data.connected ? 'success' : 'warning', data.message);
        }
        lastUpdated.textContent = `Update: ${new Date().toLocaleTimeString('id-ID')}`;
    } catch (error) {
        totalSecrets.textContent = '0';
        totalActive.textContent = '0';
        totalOffline.textContent = '0';
        onlineRatio.textContent = '0';
        renderRows([], 1, 30);
        renderPagination({
            total_active: 0,
            filtered_active: 0,
            page: 1,
            per_page: 30,
            total_pages: 0,
        });
        if (!silent) {
            setStatus('danger', `Gagal ambil data: ${error.message}`);
        }
    } finally {
        if (!silent) {
            refreshButton.disabled = false;
            refreshButton.textContent = 'Refresh Data';
            setPaginationLoading(false);
        }
    }
}

function resetForm() {
    document.getElementById('instanceId').value = '';
    const instanceTenantInput = document.getElementById('instanceTenant');
    if (instanceTenantInput) instanceTenantInput.value = currentUserTenantId || '';
    document.getElementById('instanceName').value = '';
    document.getElementById('instanceHost').value = '';
    document.getElementById('instancePort').value = '8728';
    document.getElementById('instanceUsername').value = '';
    document.getElementById('instancePassword').value = '';
    document.getElementById('instanceDefault').checked = false;
    document.getElementById('instanceActive').checked = true;
    clearSettingsMessage();
}

function fillForm(item) {
    document.getElementById('instanceId').value = item.id;
    const instanceTenantInput = document.getElementById('instanceTenant');
    if (instanceTenantInput) instanceTenantInput.value = item.tenant_id || currentUserTenantId || '';
    document.getElementById('instanceName').value = item.name;
    document.getElementById('instanceHost').value = item.host;
    document.getElementById('instancePort').value = item.port;
    document.getElementById('instanceUsername').value = item.username;
    document.getElementById('instancePassword').value = '';
    document.getElementById('instanceDefault').checked = item.is_default;
    document.getElementById('instanceActive').checked = item.is_active;
}

function formPayload() {
    return {
        tenant_id: Number(currentUserTenantId || document.getElementById('instanceTenant')?.value || 0),
        name: document.getElementById('instanceName').value,
        host: document.getElementById('instanceHost').value,
        port: Number(document.getElementById('instancePort').value || 8728),
        username: document.getElementById('instanceUsername').value,
        password: document.getElementById('instancePassword').value,
        is_default: document.getElementById('instanceDefault').checked,
        is_active: document.getElementById('instanceActive').checked,
        use_ssl: false,
    };
}

function resetUserForm() {
    if (!userForm) return;

    document.getElementById('userId').value = '';
    if (userTenant) userTenant.value = selectedInstanceTenantId();
    document.getElementById('userUsername').value = '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userRole').value = 'member';
    document.getElementById('userActive').checked = true;
    renderUserPermissions();
    clearUsersMessage();
}

function fillUserForm(user) {
    if (!userForm) return;

    document.getElementById('userId').value = user.id;
    if (userTenant) userTenant.value = user.tenant_id || selectedInstanceTenantId();
    document.getElementById('userUsername').value = user.username;
    document.getElementById('userPassword').value = '';
    document.getElementById('userRole').value = user.role;
    document.getElementById('userActive').checked = user.is_active;
    renderUserPermissions(user.permissions || []);
}

function userFormPayload() {
    return {
        tenant_id: Number(userTenant?.value || selectedInstanceTenantId() || 0),
        username: document.getElementById('userUsername').value,
        password: document.getElementById('userPassword').value,
        role: document.getElementById('userRole').value,
        is_active: document.getElementById('userActive').checked,
        permissions: collectUserPermissions(),
    };
}

if (userPermissions) {
    userPermissions.addEventListener('change', (event) => {
        const checkbox = event.target.closest('input[type="checkbox"][data-permission]');
        if (!checkbox) return;
        if (checkbox.dataset.permission === 'manage' && checkbox.checked) {
            const view = userPermissions.querySelector(`input[data-permission="view"][data-instance-id="${checkbox.dataset.instanceId}"]`);
            if (view) view.checked = true;
        }
    });
}

function isStandalonePwa() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function isMobileDevice() {
    return /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) || window.innerWidth <= 768;
}

function showInstallButton() {
    if (!installAppButton || isStandalonePwa() || !isMobileDevice()) return;
    installAppButton.classList.remove('d-none');
}

function showInstallHelp() {
    if (!installHelp) return;

    if (/iPhone|iPad|iPod/i.test(navigator.userAgent)) {
        installHelpText.textContent = 'Di iPhone, tap icon Share, lalu pilih Add to Home Screen. Kalau dibuka dari WhatsApp, buka dulu di Safari/Chrome.';
    } else {
        installHelpText.textContent = 'Buka menu browser, lalu pilih Add to Home Screen / Install App.';
    }

    installHelp.classList.add('show');
}

if (settingsButton) {
    settingsButton.addEventListener('click', () => {
        settingsPanel.classList.add('open');
        settingsPanel.setAttribute('aria-hidden', 'false');
    });
}

if (usersButton) {
    usersButton.addEventListener('click', () => {
        usersPanel.classList.add('open');
        usersPanel.setAttribute('aria-hidden', 'false');
        loadDashboardUsers();
    });
}

if (accessLogsButton) {
    accessLogsButton.addEventListener('click', () => {
        accessLogsPanel.classList.add('open');
        accessLogsPanel.setAttribute('aria-hidden', 'false');
        loadAccessLogs();
    });
}

closeSettingsButton.addEventListener('click', () => {
    settingsPanel.classList.remove('open');
    settingsPanel.setAttribute('aria-hidden', 'true');
});

if (closeUsersButton) {
    closeUsersButton.addEventListener('click', () => {
        usersPanel.classList.remove('open');
        usersPanel.setAttribute('aria-hidden', 'true');
    });
}

if (closeAccessLogsButton) {
    closeAccessLogsButton.addEventListener('click', () => {
        accessLogsPanel.classList.remove('open');
        accessLogsPanel.setAttribute('aria-hidden', 'true');
    });
}

closeClientDetailButton.addEventListener('click', () => {
    clientDetailPanel.classList.remove('open');
    clientDetailPanel.setAttribute('aria-hidden', 'true');
});

resetFormButton.addEventListener('click', resetForm);
if (resetUserFormButton) {
    resetUserFormButton.addEventListener('click', resetUserForm);
}
if (refreshLogsButton) {
    refreshLogsButton.addEventListener('click', loadAccessLogs);
}
if (installAppButton) {
    installAppButton.addEventListener('click', async () => {
        if (deferredInstallPrompt) {
            deferredInstallPrompt.prompt();
            await deferredInstallPrompt.userChoice;
            deferredInstallPrompt = null;
            installAppButton.classList.add('d-none');
            return;
        }

        showInstallHelp();
    });
}
if (closeInstallHelpButton) {
    closeInstallHelpButton.addEventListener('click', () => {
        installHelp.classList.remove('show');
        sessionStorage.setItem('installHelpDismissed', '1');
    });
}
toggleInstancePasswordButton.addEventListener('click', () => {
    const isHidden = instancePassword.type === 'password';
    instancePassword.type = isHidden ? 'text' : 'password';
    toggleInstancePasswordButton.textContent = isHidden ? 'Hide' : 'Show';
    toggleInstancePasswordButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
});
if (toggleUserPasswordButton) {
    toggleUserPasswordButton.addEventListener('click', () => {
        const isHidden = userPassword.type === 'password';
        userPassword.type = isHidden ? 'text' : 'password';
        toggleUserPasswordButton.textContent = isHidden ? 'Hide' : 'Show';
        toggleUserPasswordButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });
}
refreshButton.addEventListener('click', async () => {
    await loadOverview(true);
    await loadPppoeData(true);
});
instanceSelect.addEventListener('change', () => {
    currentPage = 1;
    loadOverview();
    loadPppoeData();
    startRealtimePolling();
});
clearSearchButton.addEventListener('click', () => {
    searchInput.value = '';
    currentPage = 1;
    loadPppoeData();
});
searchButton.addEventListener('click', () => {
    currentPage = 1;
    loadPppoeData();
});
prevPageButton.addEventListener('click', () => {
    if (latestMeta.page > 1) {
        currentPage = latestMeta.page - 1;
        loadPppoeData();
    }
});
nextPageButton.addEventListener('click', () => {
    if (latestMeta.total_pages > latestMeta.page) {
        currentPage = latestMeta.page + 1;
        loadPppoeData();
    }
});
searchInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        currentPage = 1;
        loadPppoeData();
    }
});

pppoeRows.addEventListener('click', (event) => {
    const row = event.target.closest('.client-row');
    if (!row) return;

    const client = currentClients[Number(row.dataset.clientIndex)];
    if (client) {
        openClientDetail(client);
    }
});

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    showInstallButton();
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    installAppButton.classList.add('d-none');
});

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        loadOverview(false);
    }
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

showInstallButton();
if (isMobileDevice() && !isStandalonePwa() && sessionStorage.getItem('installHelpDismissed') !== '1') {
    window.setTimeout(showInstallHelp, 1200);
}

if (instanceForm && ['superadmin', 'tenant_admin'].includes(currentUserRole)) {
    instanceForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const id = document.getElementById('instanceId').value;
        const method = id ? 'PUT' : 'POST';
        const url = id ? `api.php?resource=mikrotik_instances&id=${encodeURIComponent(id)}` : 'api.php?resource=mikrotik_instances';

        try {
            await apiFetch(url, { method, body: JSON.stringify(formPayload()) });
            setSettingsMessage('success', 'Config MikroTik tersimpan.');
            resetForm();
            await loadInstances();
            await loadAccessLogs();
            await loadPppoeData();
        } catch (error) {
            setSettingsMessage('danger', error.message);
        }
    });
}

if (userForm) {
    userForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const id = document.getElementById('userId').value;
        const method = id ? 'PUT' : 'POST';
        const url = id ? `api.php?resource=dashboard_users&id=${encodeURIComponent(id)}` : 'api.php?resource=dashboard_users';

        try {
            await apiFetch(url, { method, body: JSON.stringify(userFormPayload()) });
            resetUserForm();
            setUsersMessage('success', 'User tersimpan.');
            await loadDashboardUsers();
            await loadAccessLogs();
        } catch (error) {
            setUsersMessage('danger', error.message);
        }
    });
}

instancesRows.addEventListener('click', async (event) => {
    const button = event.target.closest('button[data-action]');
    if (!button) return;

    const action = button.dataset.action;
    const id = button.dataset.id;
    const item = instances.find((row) => String(row.id) === String(id));
    if (!item) return;

    try {
        if (action === 'edit') {
            fillForm(item);
            return;
        }

        if (action === 'test') {
            setSettingsMessage('secondary', `Testing ${item.name}...`);
            const result = await apiFetch(`api.php?resource=test_connection&id=${encodeURIComponent(id)}`, { method: 'POST' });
            setSettingsMessage(result.connected ? 'success' : 'warning', result.message);
        }

        if (action === 'default') {
            await apiFetch(`api.php?resource=set_default&id=${encodeURIComponent(id)}`, { method: 'POST' });
            setSettingsMessage('success', 'Default MikroTik diperbarui.');
        }

        if (action === 'delete') {
            await apiFetch(`api.php?resource=mikrotik_instances&id=${encodeURIComponent(id)}`, { method: 'DELETE' });
            setSettingsMessage('success', 'Config MikroTik dihapus.');
        }

        await loadInstances();
        await loadAccessLogs();
        await loadPppoeData();
    } catch (error) {
        setSettingsMessage('danger', error.message);
    }
});

if (usersRows) {
    usersRows.addEventListener('click', async (event) => {
        const button = event.target.closest('button[data-user-action]');
        if (!button) return;

        const action = button.dataset.userAction;
        const id = button.dataset.id;
        const user = dashboardUsers.find((row) => String(row.id) === String(id));
        if (!user) return;

        try {
            if (action === 'edit') {
                fillUserForm(user);
                return;
            }

            if (action === 'delete') {
                await apiFetch(`api.php?resource=dashboard_users&id=${encodeURIComponent(id)}`, { method: 'DELETE' });
                setUsersMessage('success', 'User dihapus.');
            }

            await loadDashboardUsers();
            await loadAccessLogs();
        } catch (error) {
            setUsersMessage('danger', error.message);
        }
    });
}

(async function init() {
    await loadInstances();
    await loadOverview();
    await loadPppoeData();
    startRealtimePolling();
})();
</script>
</body>
</html>
