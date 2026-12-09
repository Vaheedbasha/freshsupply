<?php
/**
 * FreshSupply — Admin Vegetables (MD3 Redesign)
 * Full CRUD for vegetable inventory. Full_admin only.
 * Mobile-first: cards on mobile, table on desktop.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('full_admin');

if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply — Vegetables</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 1200px; margin: 0 auto; padding: 24px; }
    .card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: #1F2937; }
    .btn-green { background: #2E7D32; color: #fff; border: none; padding: 10px 18px; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; min-height: 40px; }
    .btn-green:hover { background: #43A047; }
    .btn-outline { background: transparent; color: #6B7280; border: 1.5px solid #D1D5DB; padding: 10px 18px; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; min-height: 40px; }
    .btn-outline:hover { border-color: #4CAF50; color: #2E7D32; }
    .btn-danger { background: #DC2626; color: #fff; border: none; padding: 10px 18px; border-radius: 9px; font-family: 'Poppins', sans-serif; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; min-height: 40px; }
    .btn-danger:hover { background: #B91C1C; }
    .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; cursor: pointer; border: none; font-family: 'Poppins', sans-serif; min-height: 30px; }
    
    .veg-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .veg-table th { font-size: 11px; font-weight: 700; color: #6B7280; text-transform: uppercase; letter-spacing: 0.5px; padding: 10px 12px; border-bottom: 2px solid #E5E7EB; text-align: left; white-space: nowrap; background: #FAFAFA; }
    .veg-table td { padding: 12px; border-bottom: 1px solid #F3F4F6; vertical-align: middle; }
    .veg-table input, .veg-table select { padding: 6px 10px; border: 1.5px solid #E5E7EB; border-radius: 7px; font-family: 'Poppins', sans-serif; font-size: 13px; outline: none; background: #fff; transition: border-color 0.2s; min-height: 34px; }
    .veg-table input:focus, .veg-table select:focus { border-color: #4CAF50; }
    
    .veg-cards { display: none; }
    .veg-card { background: #fff; border-radius: 14px; padding: 14px; margin-bottom: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border: 1px solid #F3F4F6; }
    .veg-card-header { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .veg-card-img { width: 48px; height: 48px; border-radius: 10px; overflow: hidden; flex-shrink: 0; background: #E8F5E9; }
    .veg-card-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .veg-card-info { flex: 1; min-width: 0; }
    .veg-card-name { font-size: 14px; font-weight: 700; color: #1F2937; }
    .veg-card-meta { font-size: 12px; color: #6B7280; margin-top: 2px; }
    .veg-card-field { margin-bottom: 10px; }
    .veg-card-field label { display: block; font-size: 11px; font-weight: 600; color: #9CA3AF; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 3px; }
    .veg-card-field input, .veg-card-field select { width: 100%; height: 40px; padding: 0 12px; border: 1.5px solid #D1D5DB; border-radius: 8px; font-family: 'Poppins', sans-serif; font-size: 13px; outline: none; background: #fff; }
    .veg-card-field input:focus, .veg-card-field select:focus { border-color: #4CAF50; }
    .veg-card-actions { display: flex; gap: 8px; margin-top: 12px; }
    .veg-card.inactive { opacity: 0.55; }
    
    #addVegForm { display: none; background: #F9FAFB; border-radius: 12px; padding: 20px; margin-bottom: 20px; border: 1px solid #E5E7EB; }
    .add-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px 16px; }
    .add-grid .full-width { grid-column: 1/-1; }
    .add-grid label { display: block; font-size: 12px; font-weight: 500; color: #6B7280; margin-bottom: 5px; }
    .add-grid input, .add-grid select { width: 100%; height: 40px; padding: 0 12px; border: 1.5px solid #D1D5DB; border-radius: 8px; font-family: 'Poppins', sans-serif; font-size: 13px; outline: none; }
    .add-grid input:focus, .add-grid select:focus { border-color: #4CAF50; }
    
    @media (max-width: 768px) {
      .card { padding: 14px; border-radius: 12px; }
      .card h2 { font-size: 14px; }
      .veg-table-wrap { display: none; }
      .veg-cards { display: block; }
      .add-grid { grid-template-columns: 1fr; gap: 10px; }
      .add-grid .full-width { grid-column: 1; }
    }
    @media (max-width: 480px) { .card { padding: 12px; } .veg-card { padding: 12px; } }
    @media (min-width: 769px) { .veg-cards { display: none; } .scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; } }
  </style>
</head>
<body>

<!-- Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="app-bar">
  <div class="app-bar-left">
    <button class="app-bar-hamburger" onclick="toggleSidebar()" aria-label="Toggle sidebar">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
      </svg>
    </button>
    <div class="app-bar-logo">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 22V12"/><path d="M12 12C12 12 6 9 4 3c4 0 8 3 8 9z"/>
        <path d="M12 12c0 0 6-3 8-9-4 0-8 3-8 9z"/>
      </svg>
    </div>
    <div>
      <div class="app-bar-title">Vegetables</div>
    </div>
  </div>
  <div class="app-bar-actions">
    <span style="font-size:12px;opacity:0.85;"><?= htmlspecialchars($admin['username']) ?></span>
    <a href="?logout=1" class="app-bar-btn">Logout</a>
  </div>
</div>

<!-- Sidebar Drawer -->
<div class="sidebar-drawer" id="sidebarDrawer">
  <div class="sidebar-header">
    <div class="sidebar-avatar">👤</div>
    <div class="sidebar-user-info">
      <div class="sidebar-user-name"><?= htmlspecialchars($admin['username']) ?></div>
      <div class="sidebar-user-role">Full Admin</div>
    </div>
  </div>
  <nav class="sidebar-nav">
    <a href="index.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📊</span>
      <span class="sidebar-nav-label">Dashboard</span>
    </a>
    <a href="orders.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">📋</span>
      <span class="sidebar-nav-label">Orders</span>
      <span class="sidebar-nav-badge" id="sidebarPendingBadge"></span>
    </a>
    <a href="vegetables.php" class="sidebar-nav-item active">
      <span class="sidebar-nav-icon">🥦</span>
      <span class="sidebar-nav-label">Vegetables</span>
    </a>
    <a href="settings.php" class="sidebar-nav-item">
      <span class="sidebar-nav-icon">⚙️</span>
      <span class="sidebar-nav-label">Settings</span>
    </a>
  </nav>
  <div class="sidebar-footer">
    <a href="?logout=1" class="sidebar-logout-btn">🚪 Logout</a>
  </div>
</div>

<!-- Bottom Tab Bar (Mobile) -->
<div class="tab-bar">
  <a href="index.php" class="tab-item"><span class="tab-icon">📊</span><span class="tab-label">Dashboard</span></a>
  <a href="orders.php" class="tab-item"><span class="tab-icon">📋</span><span class="tab-label">Orders</span></a>
  <a href="vegetables.php" class="tab-item active"><span class="tab-icon">🥦</span><span class="tab-label">Vegetables</span></a>
  <a href="settings.php" class="tab-item"><span class="tab-icon">⚙️</span><span class="tab-label">Settings</span></a>
</div>

<div class="app-content">
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
      <h2 style="margin:0;">🥦 Vegetable Inventory</h2>
      <button onclick="toggleAddForm()" class="btn-green"><span id="addFormToggleIcon">+</span> Add Vegetable</button>
    </div>

    <!-- Add form -->
    <div id="addVegForm">
      <h3 style="font-size:14px;font-weight:700;margin:0 0 16px;color:#1F2937;">Add New Vegetable</h3>
      <div class="add-grid">
        <div><label>Name *</label><input type="text" id="newVegName" placeholder="e.g. Drumstick"></div>
        <div><label>Price (₹) *</label><input type="number" id="newVegPrice" placeholder="0" min="0" step="0.5"></div>
        <div><label>Unit *</label>
          <select id="newVegUnit" style="cursor:pointer;">
            <?php foreach (['Kg','Bunch','Piece','Gram','Dozen','250g'] as $u): ?>
              <option value="<?= $u ?>"><?= $u ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="full-width"><label>Image URL</label><input type="text" id="newVegImageUrl" placeholder="https://..."></div>
      </div>
      <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <button onclick="addVegetable()" class="btn-green">Add Vegetable</button>
        <button onclick="toggleAddForm()" class="btn-outline">Cancel</button>
        <span id="addVegMsg" style="font-size:13px;color:#2E7D32;font-weight:500;"></span>
      </div>
    </div>

    <!-- Desktop Table -->
    <div class="scroll-x veg-table-wrap">
      <table class="veg-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="width:48px;">Image</th>
            <th>Name</th>
            <th style="width:80px;">Price</th>
            <th style="width:70px;">Unit</th>
            <th style="width:60px;">Status</th>
            <th style="width:180px;">Image URL</th>
            <th style="width:100px;">Actions</th>
          </tr>
        </thead>
        <tbody id="vegTableBody">
          <tr><td colspan="8" style="text-align:center;padding:30px;color:#9CA3AF;">Loading...</td></tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Cards -->
    <div class="veg-cards" id="vegCardsContainer">
      <div style="text-align:center;padding:30px;color:#9CA3AF;">Loading...</div>
    </div>
  </div>
</div>

<script>
// ── Sidebar Toggle ──
function toggleSidebar() {
  document.getElementById('sidebarDrawer').classList.toggle('open');
  document.getElementById('sidebarOverlay').classList.toggle('show');
}
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.getElementById('sidebarDrawer').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
  }
});

// ── Update sidebar badge ──
(function() {
  async function updateBadge() {
    try {
      const res = await fetch('../api/admin-orders.php?action=dashboard_stats');
      const data = await res.json();
      if (!data.success) return;
      const badge = document.getElementById('sidebarPendingBadge');
      if (badge) {
        const pending = data.pending || 0;
        if (pending > 0) { badge.textContent = pending; badge.classList.add('show'); }
        else { badge.classList.remove('show'); }
      }
    } catch(e) {}
    setTimeout(updateBadge, 15000);
  }
  updateBadge();
})();

let vegData = [];
loadInventory();

async function loadInventory() {
  try {
    const res  = await fetch('../api/vegetables.php?action=list');
    const data = await res.json();
    if (!data.success) throw new Error(data.message);
    vegData = data.vegetables;
    renderTable();
    renderCards();
  } catch(e) {
    document.getElementById('vegTableBody').innerHTML = `<tr><td colspan="8" style="text-align:center;padding:20px;color:#E53935;">${e.message}</td></tr>`;
    document.getElementById('vegCardsContainer').innerHTML = `<div style="text-align:center;padding:20px;color:#E53935;">${e.message}</div>`;
  }
}

function esc(s) { return (s||'').replace(/"/g,'&quot;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

function renderTable() {
  const tbody = document.getElementById('vegTableBody');
  if (!vegData.length) { tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:20px;color:#9CA3AF;">No vegetables yet.</td></tr>'; return; }
  tbody.innerHTML = vegData.map((v, i) => `<tr id="vrow-${v.id}" style="opacity:${v.is_available?'1':'0.55'};">
    <td style="color:#9CA3AF;font-size:12px;">${i+1}</td>
    <td><div style="width:40px;height:40px;border-radius:8px;overflow:hidden;background:#E8F5E9;">${v.image_url?`<img src="${v.image_url}" alt="" style="width:100%;height:100%;object-fit:cover;display:block;" onerror="this.style.display='none'">`:''}</div></td>
    <td><input type="text" value="${esc(v.name)}" id="vname-${v.id}" style="width:120px;font-weight:600;"></td>
    <td><input type="number" value="${v.price}" id="vprice-${v.id}" min="0" step="0.5" style="width:70px;"></td>
    <td><select id="vunit-${v.id}" style="width:70px;">${['Kg','Bunch','Piece','Gram','Dozen','250g'].map(u => `<option value="${u}" ${v.unit===u?'selected':''}>${u}</option>`).join('')}</select></td>
    <td><button onclick="toggleVeg(${v.id})" id="vtoggle-${v.id}" class="badge" style="background:${v.is_available?'#E8F5E9':'#FEF2F2'};color:${v.is_available?'#2E7D32':'#E53935'};">${v.is_available?'✓ Active':'✗ Off'}</button></td>
    <td><div style="display:flex;gap:5px;"><input type="text" id="vimg-${v.id}" value="${esc(v.image_url||'')}" placeholder="URL" style="width:100%;font-size:11px;"><label style="flex-shrink:0;cursor:pointer;"><input type="file" accept="image/*" id="vfile-${v.id}" onchange="uploadVegImage(${v.id}, this)" style="display:none;"><span onclick="document.getElementById('vfile-${v.id}').click()" class="btn-outline" style="padding:4px 8px;font-size:11px;">📁</span></label><span id="vupload-status-${v.id}" style="font-size:10px;color:#2E7D32;"></span></div></td>
    <td><div style="display:flex;gap:5px;"><button onclick="saveVeg(${v.id})" class="btn-green" style="padding:5px 10px;font-size:11px;">Save</button><button onclick="deleteVeg(${v.id}, '${esc(v.name)}')" style="background:#FEF2F2;color:#E53935;border:none;padding:5px 10px;border-radius:7px;cursor:pointer;font-size:13px;">✕</button></div><div id="vsave-${v.id}" style="font-size:11px;color:#2E7D32;margin-top:3px;"></div></td>
  </tr>`).join('');
}

function renderCards() {
  const container = document.getElementById('vegCardsContainer');
  if (!vegData.length) { container.innerHTML = '<div style="text-align:center;padding:20px;color:#9CA3AF;">No vegetables yet.</div>'; return; }
  container.innerHTML = vegData.map((v, i) => `<div class="veg-card ${v.is_available?'':'inactive'}" id="vcard-${v.id}">
    <div class="veg-card-header"><div class="veg-card-img">${v.image_url?`<img src="${v.image_url}" alt="" onerror="this.style.display='none'">`:''}</div><div class="veg-card-info"><div class="veg-card-name">${esc(v.name)}</div><div class="veg-card-meta">₹${v.price} / ${v.unit}</div></div><span class="badge" style="background:${v.is_available?'#E8F5E9':'#FEF2F2'};color:${v.is_available?'#2E7D32':'#E53935'};">${v.is_available?'Active':'Off'}</span></div>
    <div class="veg-card-field"><label>Name</label><input type="text" value="${esc(v.name)}" id="cname-${v.id}"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <div class="veg-card-field"><label>Price (₹)</label><input type="number" value="${v.price}" id="cprice-${v.id}" min="0" step="0.5"></div>
      <div class="veg-card-field"><label>Unit</label><select id="cunit-${v.id}">${['Kg','Bunch','Piece','Gram','Dozen','250g'].map(u => `<option value="${u}" ${v.unit===u?'selected':''}>${u}</option>`).join('')}</select></div>
    </div>
    <div class="veg-card-field"><label>Image URL</label><div style="display:flex;gap:6px;"><input type="text" value="${esc(v.image_url||'')}" id="cimg-${v.id}" placeholder="Image URL" style="flex:1;"><label style="flex-shrink:0;cursor:pointer;"><input type="file" accept="image/*" id="cfile-${v.id}" onchange="uploadCardVegImage(${v.id}, this)" style="display:none;"><span onclick="document.getElementById('cfile-${v.id}').click()" class="btn-outline" style="padding:0 12px;font-size:13px;display:inline-flex;align-items:center;height:40px;">📁</span></label></div><span id="cupload-status-${v.id}" style="font-size:10px;color:#2E7D32;"></span></div>
    <div class="veg-card-actions"><button onclick="toggleVeg(${v.id})" class="btn-outline" style="flex:0.5;">${v.is_available?'Deactivate':'Activate'}</button><button onclick="saveCardVeg(${v.id})" class="btn-green">💾 Save</button><button onclick="deleteVeg(${v.id}, '${esc(v.name)}')" class="btn-danger">✕ Delete</button></div>
    <div id="csave-${v.id}" style="font-size:11px;color:#2E7D32;margin-top:6px;text-align:center;"></div>
  </div>`).join('');
}

function toggleAddForm() { const f=document.getElementById('addVegForm'); const o=f.style.display==='none'; f.style.display=o?'block':'none'; document.getElementById('addFormToggleIcon').textContent=o?'−':'+'; }

async function addVegetable() {
  const n=document.getElementById('newVegName').value.trim(); const p=parseFloat(document.getElementById('newVegPrice').value);
  const u=document.getElementById('newVegUnit').value; const i=document.getElementById('newVegImageUrl').value.trim();
  const m=document.getElementById('addVegMsg'); if(!n||!p){m.style.color='#E53935';m.textContent='Name and price required.';return;}
  try { const r=await fetch('../api/vegetables.php?action=add',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:n,price:p,unit:u,image_url:i,is_available:1})}); const d=await r.json();
    if(d.success){m.style.color='#2E7D32';m.textContent='✓ '+n+' added!';document.getElementById('newVegName').value='';document.getElementById('newVegPrice').value='';document.getElementById('newVegImageUrl').value='';loadInventory();setTimeout(()=>{m.textContent='';},3000);}
    else{m.style.color='#E53935';m.textContent=d.message;} }catch(e){m.style.color='#E53935';m.textContent='Network error.';}
}

async function saveVeg(id) {
  const n=document.getElementById('vname-'+id).value.trim(); const p=parseFloat(document.getElementById('vprice-'+id).value);
  const u=document.getElementById('vunit-'+id).value; const i=document.getElementById('vimg-'+id).value.trim();
  const s=document.getElementById('vsave-'+id);
  try { const r=await fetch('../api/vegetables.php?action=update',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:id,name:n,price:p,unit:u,image_url:i})}); const d=await r.json();
    if(d.success){s.textContent='✓ Saved';setTimeout(()=>{s.textContent='';},2000);loadInventory();}else{s.style.color='#E53935';s.textContent=d.message;} }catch(e){s.style.color='#E53935';s.textContent='Error';}
}

async function saveCardVeg(id) {
  const csave=document.getElementById('csave-'+id); csave.textContent='Saving…';csave.style.color='#6B7280';
  document.getElementById('vname-'+id).value=document.getElementById('cname-'+id).value;
  document.getElementById('vprice-'+id).value=document.getElementById('cprice-'+id).value;
  document.getElementById('vunit-'+id).value=document.getElementById('cunit-'+id).value;
  document.getElementById('vimg-'+id).value=document.getElementById('cimg-'+id).value;
  await saveVeg(id);
  setTimeout(()=>{const vsave=document.getElementById('vsave-'+id);if(vsave)csave.textContent=vsave.textContent;},50);
}

async function toggleVeg(id) {
  try { const r=await fetch('../api/vegetables.php?action=toggle',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})}); const d=await r.json(); if(d.success)loadInventory(); }
  catch(e){showAdminToast('Network error.');}
}

async function uploadVegImage(id, input) {
  const f=input.files[0]; const s=document.getElementById('vupload-status-'+id); if(!f)return;
  s.textContent='Uploading…'; const fd=new FormData(); fd.append('image',f); fd.append('veg_db_id',id);
  try { const r=await fetch('../api/vegetables.php?action=upload_image',{method:'POST',body:fd}); const d=await r.json();
    if(d.success){document.getElementById('vimg-'+id).value=d.image_url;s.textContent='✓ Uploaded';loadInventory();setTimeout(()=>{s.textContent='';},3000);}
    else{s.style.color='#E53935';s.textContent=d.message;} }catch(e){s.style.color='#E53935';s.textContent='Failed';}
}

async function uploadCardVegImage(id, input) {
  const s=document.getElementById('cupload-status-'+id); if(!input.files[0])return;
  const fakeInput={files:input.files}; s.textContent=''; await uploadVegImage(id,fakeInput);
}

function showAdminToast(msg) {
  let t=document.getElementById('adminToast');
  if(!t){t=document.createElement('div');t.id='adminToast';t.style.cssText='position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#1F2937;color:#fff;padding:10px 20px;border-radius:50px;font-size:13px;font-weight:500;z-index:99999;opacity:0;transition:opacity 0.2s;font-family:Poppins,sans-serif;';document.body.appendChild(t);}
  t.textContent=msg;t.style.opacity='1';setTimeout(()=>t.style.opacity='0',2200);
}

async function deleteVeg(id, name) {
  showDeleteDialog(name, async () => {
    try { const r=await fetch('../api/vegetables.php?action=delete',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})}); const d=await r.json();
      if(d.success){loadInventory();showAdminToast(name+' deleted.');}else showAdminToast('Error: '+d.message); }catch(e){showAdminToast('Network error.');}
  });
}

function showDeleteDialog(name, callback) {
  let backdrop=document.getElementById('fsGlobalDialogBackdrop');
  if(backdrop&&typeof closeFsDialog==='function'){showFsDialog('🗑️ Delete Vegetable','Delete "'+name+'" permanently? This cannot be undone.',callback,'confirm');}
  else{if(confirm('Delete "'+name+'" permanently? This cannot be undone.'))callback();}
}
</script>

</body>
</html>
