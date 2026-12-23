<?php
/**
 * FreshSupply Admin Vegetables
 * Full CRUD for vegetable inventory. Full_admin only.
 * Mobile-first: cards on mobile, table on desktop.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once BASEPATH . '/includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once BASEPATH . '/includes/stock.php';
require_once __DIR__ . '/chrome.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdminLogin('prices');

if (isset($_GET['logout'])) { logoutAdmin(); header('Location: login.php'); exit; }

$admin = currentAdmin();
fs_ensure_stock_columns();
$lowDefault = fs_low_stock_default();
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>FreshSupply Admin: Vegetables</title>
  <?= fs_brand_icons() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-app.css">
  <style>
    .app-content { max-width: 1200px; margin: 0 auto; padding: 24px; }
    .card { background: var(--fs-surface); border-radius: 14px; padding: 24px; }
    .card h2 { font-size: 16px; font-weight: 700; margin-bottom: 18px; color: var(--fs-ink); }
    .btn-green { background: var(--fs-leaf); color: var(--fs-on-leaf); border: none; padding: 10px 18px; border-radius: 9px; font-family: inherit; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; min-height: 40px; }
    .btn-green:hover { background: var(--fs-leaf-dark); }
    .btn-outline { background: transparent; color: var(--fs-ink-2); border: 1.5px solid var(--fs-line-strong); padding: 10px 18px; border-radius: 9px; font-family: inherit; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; min-height: 40px; }
    .btn-outline:hover { border-color: var(--fs-leaf); color: var(--fs-leaf); }
    .btn-danger { background: var(--fs-danger); color: var(--fs-on-leaf); border: none; padding: 10px 18px; border-radius: 9px; font-family: inherit; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; min-height: 40px; }
    .btn-danger:hover { background: var(--fs-danger); }
    .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; cursor: pointer; border: none; font-family: inherit; min-height: 30px; }
    
    .veg-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .veg-table th { font-size: 11px; font-weight: 700; color: var(--fs-ink-2); text-transform: uppercase; letter-spacing: 0.5px; padding: 10px 12px; border-bottom: 2px solid var(--fs-line); text-align: left; white-space: nowrap; background: var(--fs-surface-2); }
    .veg-table td { padding: 12px; border-bottom: 1px solid var(--fs-surface-2); vertical-align: middle; }
    .veg-table input, .veg-table select { padding: 6px 10px; border: 1.5px solid var(--fs-line); border-radius: 7px; font-family: inherit; font-size: 13px; outline: none; background: var(--fs-surface); transition: border-color 0.2s; min-height: 34px; }
    .veg-table input:focus, .veg-table select:focus { border-color: var(--fs-leaf); }
    
    .stock-alerts { margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; background: var(--st-failed-bg); color: var(--st-failed-fg); font-size: 13px; }
    .stock-alerts ul { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 4px; }
    .stock-alerts li { display: flex; justify-content: space-between; gap: 10px; }
    .stock-alerts li.low { color: var(--st-pending-fg); }
    .vt-stock { min-width: 96px; }
    .vt-stock-in { width: 100%; height: 32px; padding: 0 8px; margin-bottom: 4px; border: 1.5px solid var(--fs-line-strong); border-radius: 8px; font: inherit; font-size: 12.5px; background: var(--fs-surface); color: var(--fs-ink); }
    .vt-stock-in.alert { height: 28px; font-size: 11.5px; color: var(--fs-ink-3); }
    .vt-stock-in.out { border-color: var(--fs-danger); } .vt-stock-in.low { border-color: #C77A1E; }
    .stock-note { display: inline-block; font-size: 11.5px; font-weight: 800; }
    .stock-note.out { color: var(--fs-danger); } .stock-note.low { color: #B4650F; }
    .veg-cards { display: none; }
    .veg-card { background: var(--fs-surface); border-radius: 14px; padding: 14px; margin-bottom: 12px; border: 1px solid var(--fs-surface-2); }
    .veg-card-header { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .veg-card-img { width: 48px; height: 48px; border-radius: 10px; overflow: hidden; flex-shrink: 0; background: var(--fs-leaf-tint); }
    .veg-card-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .veg-card-info { flex: 1; min-width: 0; }
    .veg-card-name { font-size: 14px; font-weight: 700; color: var(--fs-ink); }
    .veg-card-meta { font-size: 12px; color: var(--fs-ink-2); margin-top: 2px; }
    .veg-card-field { margin-bottom: 10px; }
    .veg-card-field label { display: block; font-size: 11px; font-weight: 600; color: var(--fs-ink-3); text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 3px; }
    .veg-card-field input, .veg-card-field select { width: 100%; height: 40px; padding: 0 12px; border: 1.5px solid var(--fs-line-strong); border-radius: 8px; font-family: inherit; font-size: 13px; outline: none; background: var(--fs-surface); }
    .veg-card-field input:focus, .veg-card-field select:focus { border-color: var(--fs-leaf); }
    .veg-card-actions { display: flex; gap: 8px; margin-top: 12px; }
    .veg-card.inactive { opacity: 0.55; }
    
    #addVegForm { display: none; background: var(--fs-surface-2); border-radius: 12px; padding: 20px; margin-bottom: 20px; border: 1px solid var(--fs-line); }
    .add-grid { display: grid; grid-template-columns: 1.6fr 1fr 1fr 1fr; gap: 12px 16px; }
    .add-grid .full-width { grid-column: 1/-1; }
    .add-grid label { display: block; font-size: 12px; font-weight: 500; color: var(--fs-ink-2); margin-bottom: 5px; }
    .add-grid input, .add-grid select { width: 100%; height: 40px; padding: 0 12px; border: 1.5px solid var(--fs-line-strong); border-radius: 8px; font-family: inherit; font-size: 13px; outline: none; }
    .add-grid input:focus, .add-grid select:focus { border-color: var(--fs-leaf); }
    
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
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/fs-admin.css', true)) ?>">
</head>
<body>
<?php adminThemeInit(); ?>
<?php adminChrome('vegetables', 'Prices', $admin, null); ?>

<?php if (!adminCan('stock')): ?><style>.vt-stock{display:none !important}</style><?php endif; ?>
<div class="app-content">
  <?php adminHelp('vegetables'); ?>
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
      <h2 style="margin:0;">Vegetables</h2>
      <button onclick="toggleAddForm()" class="btn-green"><span id="addFormToggleIcon">+</span> Add vegetable</button>
    </div>

    <!-- Add form -->
    <div id="addVegForm">
      <h3 style="font-size:14px;font-weight:700;margin:0 0 16px;color:var(--fs-ink);">Add New Vegetable</h3>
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
        <div><label for="newVegMax">Max per order</label><input type="number" id="newVegMax" value="10" min="1" max="100" step="1" title="The most a customer can order of this vegetable in one order"></div>
        <div class="full-width">
          <label for="newVegFile">Photo</label>
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <span class="veg-thumb no-photo" id="newVegPreview" style="width:56px;height:56px;"><span class="veg-thumb-initial" aria-hidden="true">+</span></span>
            <label class="btn-outline vt-upload"><input type="file" accept="image/jpeg,image/png,image/webp" id="newVegFile" onchange="previewNewPhoto(this)" hidden><?= adminIcon('camera', 16) ?> Choose photo</label>
            <span id="newVegFileName" style="font-size:13px;color:var(--fs-ink-3);">JPG, PNG or WebP</span>
          </div>
        </div>
        <div class="full-width"><label for="newVegImageUrl">Or paste an image link (optional)</label><input type="text" id="newVegImageUrl" placeholder="https://..."></div>
      </div>
      <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <button id="addVegBtn" onclick="addVegetable()" class="btn-green">Add Vegetable</button>
        <button onclick="toggleAddForm()" class="btn-outline">Cancel</button>
        <span id="addVegMsg" style="font-size:13px;color:var(--fs-leaf);font-weight:500;"></span>
      </div>
    </div>

    <div class="stock-alerts" id="stockAlerts" role="status" hidden></div>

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
            <th style="width:64px;" title="The most a customer can order of this vegetable in one order">Max</th>
            <th class="vt-stock" style="width:96px;" title="Leave empty if you do not count this vegetable. The second box is the level that raises the low-stock alert.">Stock</th>
            <th style="width:60px;">Status</th>
            <th style="width:180px;">Image URL</th>
            <th style="width:100px;">Actions</th>
          </tr>
        </thead>
        <tbody id="vegTableBody">
          <tr><td colspan="10" style="text-align:center;padding:30px;color:var(--fs-ink-3);">Loading...</td></tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Cards -->
    <div class="veg-cards" id="vegCardsContainer">
      <div style="text-align:center;padding:30px;color:var(--fs-ink-3);">Loading...</div>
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
const openVegCards = new Set();   // phone cards left open stay open after a save
loadInventory();

async function loadInventory() {
  try {
    const res  = await fetch('../api/vegetables.php?action=list&raw=1');
    const data = await res.json();
    if (!data.success) throw new Error(data.message);
    vegData = data.vegetables;
    renderStockAlerts();
    renderTable();
    renderCards();
  } catch(e) {
    document.getElementById('vegTableBody').innerHTML = `<tr><td colspan="10" style="text-align:center;padding:20px;color:var(--fs-danger);">${e.message}</td></tr>`;
    document.getElementById('vegCardsContainer').innerHTML = `<div style="text-align:center;padding:20px;color:var(--fs-danger);">${e.message}</div>`;
  }
}

function esc(s) { return (s||'').replace(/"/g,'&quot;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

/** Same photo rule as the shop: saved image, else the photo that ships with the site, else a letter tile. */
const BUNDLED_PHOTOS = ['cabbage', 'capsicum', 'carrot', 'cauliflower', 'onion', 'potato', 'spinach', 'tomato'];
function vegPhotoSrc(v) {
  if (v.image_url && !/placeholder/i.test(v.image_url)) return /^(https?:|data:|\/|\.\.\/)/i.test(v.image_url) ? v.image_url : '../' + v.image_url;
  const first = String(v.name || '').toLowerCase().split(/[^a-z]+/)[0];
  return BUNDLED_PHOTOS.indexOf(first) === -1 ? '' : '../assets/images/vegetables/' + first + '.jpg';
}
function vegThumb(v) {
  const src = vegPhotoSrc(v);
  const initial = esc(String(v.name || '?').trim().charAt(0).toUpperCase());
  return '<span class="veg-thumb' + (src ? '' : ' no-photo') + '">'
    + (src ? '<img src="' + esc(src) + '" alt="" loading="lazy" onerror="this.parentElement.classList.add(&quot;no-photo&quot;);this.remove()">' : '')
    + '<span class="veg-thumb-initial" aria-hidden="true">' + initial + '</span></span>';
}
const UNITS = ['Kg', 'Bunch', 'Piece', 'Gram', 'Dozen', '250g'];
const ICON_UPLOAD = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4"/><polyline points="7 9 12 4 17 9"/><path d="M4 20h16"/></svg>';
const ICON_TRASH = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/></svg>';
const LOW_DEFAULT = <?= json_encode($lowDefault) ?>;
function stockState(v) {
  if (v.stock_qty === null || v.stock_qty === undefined || v.stock_qty === '') return '';
  const q = parseFloat(v.stock_qty), line = (v.low_stock_at === null || v.low_stock_at === undefined || v.low_stock_at === '') ? LOW_DEFAULT : parseFloat(v.low_stock_at);
  return q <= 0 ? 'out' : (q <= line ? 'low' : 'ok');
}
function stockNote(v) { const s = stockState(v); return s === 'out' ? '<div class="stock-note out">Out of stock. Switched off until you add stock.</div>' : (s === 'low' ? '<div class="stock-note low">Running low</div>' : ''); }
function stockCell(v, p) {
  const s = stockState(v);
  return '<input type="number" inputmode="decimal" min="0" step="0.25" id="' + p + 'stock-' + v.id + '" class="vt-stock-in ' + s + '" placeholder="Not counted" aria-label="Stock count" value="' + (v.stock_qty === null || v.stock_qty === undefined ? '' : v.stock_qty) + '">'
    + '<input type="number" inputmode="decimal" min="0" step="0.25" id="' + p + 'alert-' + v.id + '" class="vt-stock-in alert" placeholder="Alert ' + LOW_DEFAULT + '" aria-label="Alert when stock reaches" value="' + (v.low_stock_at === null || v.low_stock_at === undefined ? '' : v.low_stock_at) + '">'
    + (s === 'out' ? '<span class="stock-note out">Out</span>' : (s === 'low' ? '<span class="stock-note low">Low</span>' : ''));
}
function renderStockAlerts() {
  const box = document.getElementById('stockAlerts'); if (!box) return;
  const rows = vegData.filter(v => stockState(v) === 'out' || stockState(v) === 'low').sort((a, b) => parseFloat(a.stock_qty) - parseFloat(b.stock_qty));
  box.hidden = !rows.length;
  box.innerHTML = rows.length ? '<strong>Stock alerts (' + rows.length + ')</strong><ul>' + rows.map(v => '<li class="' + stockState(v) + '"><span>' + esc(v.name) + '</span><b>' + (stockState(v) === 'out' ? 'Out of stock' : v.stock_qty + ' ' + esc(v.unit).toLowerCase() + ' left') + '</b></li>').join('') + '</ul>' : '';
}
function maxOf(v) { const n = parseInt(v.max_qty, 10); return n > 0 ? n : 10; }
function unitOptions(sel) { return UNITS.map(u => '<option value="' + u + '"' + (sel === u ? ' selected' : '') + '>' + u + '</option>').join(''); }

function renderTable() {
  const tbody = document.getElementById('vegTableBody');
  if (!vegData.length) { tbody.innerHTML = '<tr><td colspan="10" class="veg-empty">No vegetables yet.</td></tr>'; return; }
  tbody.innerHTML = vegData.map((v, i) => `<tr id="vrow-${v.id}" class="${v.is_available ? '' : 'is-off'}">
    <td class="vt-num">${i + 1}</td>
    <td>${vegThumb(v)}</td>
    <td><input type="text" value="${esc(v.name)}" id="vname-${v.id}" class="vt-name" aria-label="Name"></td>
    <td><input type="number" value="${v.price}" id="vprice-${v.id}" min="0" step="0.5" class="vt-price" aria-label="Price in rupees"></td>
    <td><select id="vunit-${v.id}" class="vt-unit" aria-label="Unit">${unitOptions(v.unit)}</select></td>
    <td><input type="number" value="${maxOf(v)}" id="vmax-${v.id}" min="1" max="100" step="1" class="vt-max" aria-label="Most a customer can order at once"></td>
    <td class="vt-stock">${stockCell(v, 'v')}</td>
    <td><button type="button" onclick="toggleVeg(${v.id})" id="vtoggle-${v.id}" class="badge ${v.is_available ? 'status-confirmed' : 'status-failed'}" aria-label="${v.is_available ? 'Active, tap to turn off' : 'Off, tap to turn on'}">${v.is_available ? 'Active' : 'Off'}</button></td>
    <td>
      <div class="vt-img">
        <input type="text" id="vimg-${v.id}" value="${esc(v.image_url || '')}" placeholder="Image URL" aria-label="Image URL">
        <label class="btn-outline vt-upload" title="Upload a photo"><input type="file" accept="image/*" id="vfile-${v.id}" onchange="uploadVegImage(${v.id}, this)" hidden>${ICON_UPLOAD} Upload</label>
      </div>
      <span id="vupload-status-${v.id}" class="vt-msg"></span>
    </td>
    <td>
      <div class="vt-actions">
        <button type="button" onclick="saveVeg(${v.id})" class="btn-green">Save</button>
        <button type="button" onclick="deleteVeg(${v.id}, '${esc(v.name)}')" class="btn-outline btn-icon" aria-label="Delete ${esc(v.name)}" title="Delete">${ICON_TRASH}</button>
      </div>
      <div id="vsave-${v.id}" class="vt-msg"></div>
    </td>
  </tr>`).join('');
}

function renderCards() {
  const container = document.getElementById('vegCardsContainer');
  if (!vegData.length) { container.innerHTML = '<div class="veg-empty">No vegetables yet.</div>'; return; }
  container.innerHTML = vegData.map(v => `<div class="veg-card ${v.is_available ? '' : 'inactive'}" id="vcard-${v.id}">
    <div class="veg-card-header">
      ${vegThumb(v)}
      <div class="veg-card-info"><div class="veg-card-name">${esc(v.name)}</div><div class="veg-card-meta"><span class="veg-meta-price">&#8377;${v.price} / </span><span class="veg-meta-per">per </span>${esc(v.unit)}</div></div>
      <button type="button" onclick="toggleVeg(${v.id})" class="badge ${v.is_available ? 'status-confirmed' : 'status-failed'}">${v.is_available ? 'Active' : 'Off'}</button>
    </div>
    <div class="veg-quick">
      <div class="veg-card-field"><label for="cprice-${v.id}">Price (&#8377;) per ${esc(v.unit)}</label><input type="number" inputmode="decimal" value="${v.price}" id="cprice-${v.id}" min="0" step="0.5"></div>
      <button type="button" onclick="saveCardVeg(${v.id})" class="btn-green">Save</button>
    </div>
    ${stockNote(v)}
    <div id="csave-${v.id}" class="vt-msg" role="status"></div>
    <details class="veg-more" data-veg="${v.id}"${openVegCards.has(v.id) ? ' open' : ''}>
      <summary>Edit details</summary>
      <div class="veg-card-field"><label for="cname-${v.id}">Name</label><input type="text" value="${esc(v.name)}" id="cname-${v.id}"></div>
      <div class="veg-card-two">
        <div class="veg-card-field"><label for="cunit-${v.id}">Unit</label><select id="cunit-${v.id}">${unitOptions(v.unit)}</select></div>
        <div class="veg-card-field"><label for="cmax-${v.id}">Max per order</label><input type="number" value="${maxOf(v)}" id="cmax-${v.id}" min="1" max="100" step="1"></div>
      </div>
      <div class="veg-card-two">
        <div class="veg-card-field vt-stock"><label for="cstock-${v.id}">Stock (${esc(v.unit)})</label><input type="number" inputmode="decimal" min="0" step="0.25" value="${v.stock_qty === null || v.stock_qty === undefined ? '' : v.stock_qty}" id="cstock-${v.id}" placeholder="Not counted"></div>
        <div class="veg-card-field vt-stock"><label for="calert-${v.id}">Alert at</label><input type="number" inputmode="decimal" min="0" step="0.25" value="${v.low_stock_at === null || v.low_stock_at === undefined ? '' : v.low_stock_at}" id="calert-${v.id}" placeholder="${LOW_DEFAULT}"></div>
      </div>
      <div class="veg-card-field"><label for="cimg-${v.id}">Image URL</label>
        <div class="vt-img">
          <input type="text" value="${esc(v.image_url || '')}" id="cimg-${v.id}" placeholder="Image URL">
          <label class="btn-outline vt-upload"><input type="file" accept="image/*" id="cfile-${v.id}" onchange="uploadCardVegImage(${v.id}, this)" hidden>${ICON_UPLOAD} Upload</label>
        </div>
        <span id="cupload-status-${v.id}" class="vt-msg"></span>
      </div>
      <div class="veg-card-actions">
        <button type="button" onclick="saveCardVeg(${v.id})" class="btn-green">Save</button>
        <button type="button" onclick="deleteVeg(${v.id}, '${esc(v.name)}')" class="btn-outline btn-icon" aria-label="Delete ${esc(v.name)}" title="Delete">${ICON_TRASH}</button>
      </div>
    </details>
  </div>`).join('');
  container.querySelectorAll('details.veg-more').forEach(d => d.addEventListener('toggle', () => { const id = Number(d.dataset.veg); if (d.open) openVegCards.add(id); else openVegCards.delete(id); }));
}

function toggleAddForm() { const f=document.getElementById('addVegForm'); const o=f.style.display!=='block'; f.style.display=o?'block':'none'; document.getElementById('addFormToggleIcon').textContent=o?'−':'+'; }

/** Phone photos are often over the 2MB limit: scale them down to 800px before sending. */
async function shrinkPhoto(file) {
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return file; // the server explains why not
  try {
    const bmp = await createImageBitmap(file);
    const scale = Math.min(1, 800 / Math.max(bmp.width, bmp.height));
    if (scale === 1 && file.size <= 300 * 1024) return file;
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
    const x = c.getContext('2d');
    x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); // see-through PNG corners become white, not black
    x.drawImage(bmp, 0, 0, c.width, c.height);
    return (await new Promise(r => c.toBlob(r, 'image/jpeg', 0.85))) || file;
  } catch (e) { return file; }
}

async function sendPhoto(file, vegDbId) {
  const fd = new FormData();
  fd.append('image', await shrinkPhoto(file), 'photo.jpg');
  fd.append('veg_db_id', vegDbId);
  try { const r = await fetch('../api/vegetables.php?action=upload_image', { method: 'POST', body: fd }); return await r.json(); }
  catch (e) { return { success: false, message: 'Network error.' }; }
}

function previewNewPhoto(input) {
  const box = document.getElementById('newVegPreview');
  const label = document.getElementById('newVegFileName');
  const f = input.files[0];
  box.querySelectorAll('img').forEach(i => i.remove());
  box.classList.toggle('no-photo', !f);
  label.textContent = f ? f.name : 'JPG, PNG or WebP';
  if (!f) return;
  const img = document.createElement('img');
  img.alt = ''; img.src = URL.createObjectURL(f);
  box.prepend(img);
}

async function addVegetable() {
  const n=document.getElementById('newVegName').value.trim(); const p=parseFloat(document.getElementById('newVegPrice').value);
  const u=document.getElementById('newVegUnit').value; const i=document.getElementById('newVegImageUrl').value.trim();
  const mx=parseInt(document.getElementById('newVegMax').value,10)||10;
  const fileInput=document.getElementById('newVegFile'); const file=fileInput.files[0];
  const m=document.getElementById('addVegMsg'); const say=(text,bad)=>{m.style.color=bad?'var(--fs-danger)':'var(--fs-leaf)';m.textContent=text;};
  if(!n||!p){say('Name and price required.',true);return;}
  if(mx<1||mx>100){say('Max per order must be 1 to 100.',true);return;}
  const btn=document.getElementById('addVegBtn'); btn.disabled=true; say('Saving…'); // one tap, one vegetable
  try {
    const r=await fetch('../api/vegetables.php?action=add',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:n,price:p,unit:u,image_url:i,is_available:1,max_qty:mx})}); const d=await r.json();
    if(!d.success){say(d.message,true);return;}
    const photo = file ? await sendPhoto(file, d.id) : null;
    document.getElementById('newVegName').value='';document.getElementById('newVegPrice').value='';document.getElementById('newVegMax').value='10';document.getElementById('newVegImageUrl').value='';
    fileInput.value='';previewNewPhoto(fileInput);
    if(photo && !photo.success) say(n+' added, but the photo was not saved: '+photo.message+' Use Upload next to it.',true);
    else { say(n+' added'); setTimeout(()=>{m.textContent='';},3000); }
    loadInventory();
  } catch(e){say('Network error.',true);}
  finally { btn.disabled=false; }
}

async function saveVeg(id) {
  const n=document.getElementById('vname-'+id).value.trim(); const p=parseFloat(document.getElementById('vprice-'+id).value);
  const u=document.getElementById('vunit-'+id).value; const i=document.getElementById('vimg-'+id).value.trim();
  const mx=parseInt(document.getElementById('vmax-'+id).value,10); const s=document.getElementById('vsave-'+id);
  const stockEl=document.getElementById('vstock-'+id), alertEl=document.getElementById('valert-'+id);
  if(!(mx>=1&&mx<=100)){s.style.color='var(--fs-danger)';s.textContent='Max per order must be 1 to 100.';return;}
  const body={id:id,name:n,price:p,unit:u,image_url:i,max_qty:mx};
  // only what was typed: the count on screen may be older than the orders placed since
  if(stockEl && stockEl.value!==stockEl.defaultValue) body.stock_qty=stockEl.value;
  if(alertEl && alertEl.value!==alertEl.defaultValue) body.low_stock_at=alertEl.value;
  try { const r=await fetch('../api/vegetables.php?action=update',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}); const d=await r.json();
    if(d.success){s.textContent='Saved';setTimeout(()=>{s.textContent='';},2000);loadInventory();}else{s.style.color='var(--fs-danger)';s.textContent=d.message;} }catch(e){s.style.color='var(--fs-danger)';s.textContent='Error';}
}

async function saveCardVeg(id) {
  const csave=document.getElementById('csave-'+id); csave.textContent='Saving…';csave.style.color='var(--fs-ink-2)';
  document.getElementById('vname-'+id).value=document.getElementById('cname-'+id).value;
  document.getElementById('vprice-'+id).value=document.getElementById('cprice-'+id).value;
  document.getElementById('vunit-'+id).value=document.getElementById('cunit-'+id).value;
  document.getElementById('vmax-'+id).value=document.getElementById('cmax-'+id).value;
  document.getElementById('vimg-'+id).value=document.getElementById('cimg-'+id).value;
  document.getElementById('vstock-'+id).value=document.getElementById('cstock-'+id).value;
  document.getElementById('valert-'+id).value=document.getElementById('calert-'+id).value;
  await saveVeg(id);
  setTimeout(()=>{const vsave=document.getElementById('vsave-'+id);if(vsave)csave.textContent=vsave.textContent;},50);
}

async function toggleVeg(id) {
  try { const r=await fetch('../api/vegetables.php?action=toggle',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})}); const d=await r.json(); if(d.success)loadInventory(); }
  catch(e){showAdminToast('Network error.');}
}

async function uploadVegImage(id, input, statusId) {
  const f=input.files[0]; const s=document.getElementById(statusId||'vupload-status-'+id); if(!f)return;
  s.style.color=''; s.textContent='Uploading…';
  const d=await sendPhoto(f, id);
  input.value=''; // lets the same file be picked again
  if(d.success){showAdminToast('Photo uploaded');loadInventory();}
  else{s.style.color='var(--fs-danger)';s.textContent=d.message;}
}

/* phone cards have their own status line: the table's one is hidden there */
function uploadCardVegImage(id, input) { return uploadVegImage(id, input, 'cupload-status-'+id); }

function showAdminToast(msg) {
  let t=document.getElementById('adminToast');
  if(!t){t=document.createElement('div');t.id='adminToast';t.style.cssText='position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:var(--fs-ink);color:var(--fs-on-leaf);padding:10px 20px;border-radius:6px;font-size:13px;font-weight:500;z-index:99999;opacity:0;transition:opacity 0.2s;font-family:inherit;';document.body.appendChild(t);}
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
  if(backdrop&&typeof closeFsDialog==='function'){showFsDialog('Delete Vegetable','Delete "'+name+'" permanently? This cannot be undone.',callback,'confirm');}
  else{if(confirm('Delete "'+name+'" permanently? This cannot be undone.'))callback();}
}
</script>

<?php adminThemeScript(); ?>
</body>
</html>
