<?php
require_once __DIR__ . '/../auth.php';
$authUser = requireLogin(false);
if (!isSuperadmin($authUser)) {
    header('Location: /index.php');
    exit;
}
logAccess('superadmin_view', [], $authUser);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Superadmin Tenant Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="h3 mb-1">Tenant Management</h1>
    <div class="text-muted">Login: <?= htmlspecialchars($authUser['username']) ?></div>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary" href="/index.php">Dashboard</a>
    <a class="btn btn-outline-secondary" href="/logout.php">Logout</a>
  </div>
  </div>
  <div class="card shadow-sm mb-4">
    <div class="card-body">
      <form id="tenantForm" class="row g-3">
        <input type="hidden" id="tenantId">
        <div class="col-md-4"><input id="tenantName" class="form-control" placeholder="Tenant name" required></div>
        <div class="col-md-4"><input id="tenantSlug" class="form-control" placeholder="tenant-slug" required></div>
        <div class="col-md-2"><input id="adminUsername" class="form-control" placeholder="admin username"></div>
        <div class="col-md-2"><input id="adminPassword" type="password" class="form-control" placeholder="admin password"></div>
        <div class="col-12 d-flex gap-2">
          <button class="btn btn-primary" type="submit">Save Tenant</button>
          <button class="btn btn-outline-secondary" type="button" id="resetBtn">New</button>
        </div>
      </form>
    </div>
  </div>
  <div class="card shadow-sm">
    <div class="card-body">
      <table class="table">
        <thead><tr><th>Name</th><th>Slug</th><th>Status</th><th class="text-end">Action</th></tr></thead>
        <tbody id="tenantRows"><tr><td colspan="4">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>
</div>
<script>
const tenantRows = document.getElementById('tenantRows');
const tenantForm = document.getElementById('tenantForm');
const tenantId = document.getElementById('tenantId');
const tenantName = document.getElementById('tenantName');
const tenantSlug = document.getElementById('tenantSlug');
const adminUsername = document.getElementById('adminUsername');
const adminPassword = document.getElementById('adminPassword');
const resetBtn = document.getElementById('resetBtn');
async function api(url, options = {}) { const r = await fetch(url, {headers:{'Content-Type':'application/json'}, ...options}); const d = await r.json(); if(!r.ok) throw new Error(d.message || 'Request gagal'); return d; }
function resetForm(){ tenantId.value=''; tenantName.value=''; tenantSlug.value=''; adminUsername.value=''; adminPassword.value=''; }
function fill(t){ tenantId.value=t.id; tenantName.value=t.name; tenantSlug.value=t.slug; }
async function load(){ const d = await api('/api.php?resource=tenants'); const rows = d.data || []; tenantRows.innerHTML = rows.length ? rows.map(t => `<tr><td>${t.name}</td><td>${t.slug}</td><td>${t.is_active ? 'Active' : 'Inactive'}</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" data-edit='${JSON.stringify(t).replace(/'/g,'&#39;')}'>Edit</button></td></tr>`).join('') : '<tr><td colspan="4">No tenant.</td></tr>'; }
async function load(){ try { const d = await api('/api.php?resource=tenants'); const rows = d.data || []; tenantRows.innerHTML = rows.length ? rows.map(t => `<tr><td>${t.name}</td><td>${t.slug}</td><td>${t.is_active ? 'Active' : 'Inactive'}</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" data-edit='${JSON.stringify(t).replace(/'/g,'&#39;')}'>Edit</button></td></tr>`).join('') : '<tr><td colspan="4">No tenant.</td></tr>'; } catch (error) { tenantRows.innerHTML = `<tr><td colspan="4" class="text-danger">${error.message}</td></tr>`; } }
tenantForm.addEventListener('submit', async (e)=>{ e.preventDefault(); const body={name:tenantName.value, slug:tenantSlug.value, is_active:true, admin_username:adminUsername.value, admin_password:adminPassword.value}; const url = tenantId.value ? `/api.php?resource=tenants&id=${tenantId.value}` : '/api.php?resource=tenants'; const method = tenantId.value ? 'PUT' : 'POST'; await api(url,{method, body:JSON.stringify(body)}); resetForm(); await load(); });
resetBtn.addEventListener('click', resetForm);
tenantRows.addEventListener('click', (e)=>{ const btn = e.target.closest('button[data-edit]'); if(!btn) return; fill(JSON.parse(btn.dataset.edit)); });
load();
</script>
</body>
</html>
