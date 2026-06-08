<?php
require_once __DIR__ . '/auth.php';

$authUser = requireLogin(false);
logAccess('dashboard_view', [], $authUser);
$isAdmin = ($authUser['role'] ?? 'member') === 'admin';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring PPPoE MikroTik</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .card-stat { border-left: 5px solid #0d6efd; }
        .card-active { border-left: 5px solid #198754; }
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
        .settings-dialog,
        .users-dialog,
        .access-logs-dialog {
            max-width: 980px;
            margin: 0 auto;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
        }
    </style>
</head>
<body>

<div class="container my-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="mb-0">Dashboard Monitoring PPPoE</h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted">Login: <?= htmlspecialchars($authUser['username']) ?></span>
            <select id="instanceSelect" class="form-select form-select-sm" style="min-width: 240px;">
                <option value="">Loading MikroTik...</option>
            </select>
            <button id="settingsButton" type="button" class="btn btn-sm btn-outline-dark">Settings</button>
            <?php if ($isAdmin): ?>
                <button id="usersButton" type="button" class="btn btn-sm btn-outline-dark">Users</button>
                <button id="accessLogsButton" type="button" class="btn btn-sm btn-outline-dark">Access Log</button>
            <?php endif; ?>
            <a href="logout.php" class="btn btn-sm btn-outline-danger">Logout</a>
        </div>
    </div>

    <div id="connectionStatus" class="alert alert-secondary d-flex align-items-center justify-content-between gap-3" role="status">
        <span><span id="statusDot" class="status-dot me-2"></span><span id="statusText">Frontend siap. Menghubungkan ke MikroTik...</span></span>
        <span id="lastUpdated" class="small text-muted"></span>
    </div>

    <div class="row mb-4">
        <div class="col-md-6 mb-3">
            <div class="card card-stat shadow-sm p-3">
                <div class="text-muted small text-uppercase font-weight-bold">Total User Terdaftar</div>
                <div class="h3 font-weight-bold text-dark"><span id="totalSecrets">0</span> <span class="fs-6 text-muted">Client</span></div>
            </div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card card-active shadow-sm p-3">
                <div class="text-muted small text-uppercase font-weight-bold">User Aktif Terkoneksi</div>
                <div class="h3 font-weight-bold text-success"><span id="totalActive">0</span> <span class="fs-6 text-muted">Online</span></div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Daftar Koneksi PPPoE Aktif</h5>
            <button id="refreshButton" type="button" class="btn btn-sm btn-primary">Refresh Data</button>
        </div>
        <div class="card-body border-bottom">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="searchInput" class="form-label">Search</label>
                    <input id="searchInput" class="form-control" placeholder="ex: username, IP, caller ID">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Rows per page</label>
                    <div class="form-control bg-light">30</div>
                </div>
                <div class="col-md-3">
                    <div class="d-flex gap-2">
                        <button id="searchButton" type="button" class="btn btn-primary w-50">Search</button>
                        <button id="clearSearchButton" type="button" class="btn btn-outline-secondary w-50">Clear</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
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
                            <th>Host</th>
                            <th>Port</th>
                            <th>User</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="instancesRows">
                        <tr><td colspan="6" class="text-center text-muted py-4">Loading config...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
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
                        <option value="admin">Admin</option>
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
                    <button id="resetUserFormButton" type="button" class="btn btn-sm btn-outline-secondary">New User</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Created</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="usersRows">
                        <tr><td colspan="6" class="text-center text-muted py-4">Loading users...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isAdmin): ?>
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

<script>
const currentUserRole = <?= json_encode($authUser['role'] ?? 'member') ?>;
const canManageUsers = currentUserRole === 'admin';
const statusBox = document.getElementById('connectionStatus');
const statusDot = document.getElementById('statusDot');
const statusText = document.getElementById('statusText');
const lastUpdated = document.getElementById('lastUpdated');
const totalSecrets = document.getElementById('totalSecrets');
const totalActive = document.getElementById('totalActive');
const pppoeRows = document.getElementById('pppoeRows');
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
const instanceForm = document.getElementById('instanceForm');
const instancesRows = document.getElementById('instancesRows');
const resetFormButton = document.getElementById('resetFormButton');
const refreshLogsButton = document.getElementById('refreshLogsButton');
const accessLogRows = document.getElementById('accessLogRows');
const instancePassword = document.getElementById('instancePassword');
const toggleInstancePasswordButton = document.getElementById('toggleInstancePasswordButton');

let instances = [];
let dashboardUsers = [];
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
    if (!clients.length) {
        pppoeRows.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Tidak ada pengguna PPPoE yang aktif saat ini.</td></tr>';
        return;
    }

    pppoeRows.innerHTML = clients.map((client, index) => `
        <tr>
            <td>${((page - 1) * perPage) + index + 1}</td>
            <td><strong>${escapeHtml(client.name)}</strong></td>
            <td><span class="badge bg-secondary">${escapeHtml(client.address)}</span></td>
            <td><code>${escapeHtml(client.caller_id)}</code></td>
            <td>${escapeHtml(client.uptime)}</td>
        </tr>
    `).join('');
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
            <td><span class="badge text-bg-${user.role === 'admin' ? 'primary' : 'secondary'}">${escapeHtml(user.role)}</span></td>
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
        usersRows.innerHTML = `<tr><td colspan="5" class="text-danger py-4">${escapeHtml(error.message)}</td></tr>`;
    }
}

async function loadPppoeData(forceRefresh = false) {
    refreshButton.disabled = true;
    refreshButton.textContent = 'Loading...';
    setStatus('secondary', 'Frontend siap. Menghubungkan ke MikroTik...');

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
        currentPage = data.page || 1;
        renderRows(data.pppoe_active || [], currentPage, data.per_page || 30);
        renderPagination({
            total_active: data.total_active || 0,
            filtered_active: data.filtered_active || 0,
            page: data.page || 1,
            per_page: data.per_page || 30,
            total_pages: data.total_pages || 0,
        });
        setStatus(data.connected ? 'success' : 'warning', data.cached ? `${data.message} (cached)` : data.message);
        lastUpdated.textContent = `Update: ${new Date().toLocaleTimeString('id-ID')}`;
    } catch (error) {
        totalSecrets.textContent = '0';
        totalActive.textContent = '0';
        renderRows([], 1, 30);
        renderPagination({
            total_active: 0,
            filtered_active: 0,
            page: 1,
            per_page: 30,
            total_pages: 0,
        });
        setStatus('danger', `Gagal ambil data: ${error.message}`);
    } finally {
        refreshButton.disabled = false;
        refreshButton.textContent = 'Refresh Data';
    }
}

function resetForm() {
    document.getElementById('instanceId').value = '';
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
    document.getElementById('userUsername').value = '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userRole').value = 'member';
    document.getElementById('userActive').checked = true;
    clearUsersMessage();
}

function fillUserForm(user) {
    if (!userForm) return;

    document.getElementById('userId').value = user.id;
    document.getElementById('userUsername').value = user.username;
    document.getElementById('userPassword').value = '';
    document.getElementById('userRole').value = user.role;
    document.getElementById('userActive').checked = user.is_active;
}

function userFormPayload() {
    return {
        username: document.getElementById('userUsername').value,
        password: document.getElementById('userPassword').value,
        role: document.getElementById('userRole').value,
        is_active: document.getElementById('userActive').checked,
    };
}

settingsButton.addEventListener('click', () => {
    settingsPanel.classList.add('open');
    settingsPanel.setAttribute('aria-hidden', 'false');
});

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

resetFormButton.addEventListener('click', resetForm);
if (resetUserFormButton) {
    resetUserFormButton.addEventListener('click', resetUserForm);
}
if (refreshLogsButton) {
    refreshLogsButton.addEventListener('click', loadAccessLogs);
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
refreshButton.addEventListener('click', () => loadPppoeData(true));
instanceSelect.addEventListener('change', () => {
    currentPage = 1;
    loadPppoeData();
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

if (userForm) {
    userForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const id = document.getElementById('userId').value;
        const method = id ? 'PUT' : 'POST';
        const url = id ? `api.php?resource=dashboard_users&id=${encodeURIComponent(id)}` : 'api.php?resource=dashboard_users';

        try {
            await apiFetch(url, { method, body: JSON.stringify(userFormPayload()) });
            setUsersMessage('success', 'User tersimpan.');
            resetUserForm();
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
    await loadPppoeData();
})();
</script>
</body>
</html>
