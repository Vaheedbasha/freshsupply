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
?><?php adminHead('Vegetables'); ?>
<?php adminThemeInit(); ?>
<?php adminChrome('vegetables', 'Prices', $admin, null); ?>

<?php if (!adminCan('stock')): ?><style>.vt-stock{display:none !important}</style><?php endif; ?>
<div class="app-content">
  <?php adminHelp('vegetables'); ?>
  <div class="veg-head">
    <h2>Vegetables <span class="order-count" id="vegCount"></span></h2>
    <button type="button" onclick="toggleAddForm()" class="btn-green"><span id="addFormToggleIcon">+</span> Add vegetable</button>
  </div>

    <!-- Add form -->
    <div id="addVegForm">
      <h3>Add a vegetable</h3>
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
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span class="veg-thumb no-photo" id="newVegPreview" style="width:56px;height:56px;"><span class="veg-thumb-initial" aria-hidden="true">+</span></span>
            <label class="btn-outline vt-upload"><input type="file" accept="image/jpeg,image/png,image/webp" id="newVegFile" onchange="previewNewPhoto(this)" hidden><?= adminIcon('camera', 16) ?> Choose photo</label>
            <span id="newVegFileName" style="font-size:13px;color:var(--fs-ink-3);">JPG, PNG or WebP</span>
          </div>
        </div>
        <div class="full-width"><label for="newVegImageUrl">Or paste an image link (optional)</label><input type="text" id="newVegImageUrl" placeholder="https://..."></div>
      </div>
      <div class="add-actions">
        <button id="addVegBtn" onclick="addVegetable()" class="btn-green">Add Vegetable</button>
        <button onclick="toggleAddForm()" class="btn-outline">Cancel</button>
        <span id="addVegMsg" style="font-size:13px;color:var(--fs-leaf);font-weight:500;"></span>
      </div>
    </div>

  <div class="stock-alerts" id="stockAlerts" role="status" hidden></div>
  <input type="search" class="veg-search" id="vegSearch" placeholder="Search vegetables" aria-label="Search vegetables" autocomplete="off">

  <div class="veg-cards" id="vegCardsContainer">
    <div class="veg-empty">Loading...</div>
  </div>
</div>

<script>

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
    document.getElementById('vegCount').textContent = vegData.length;
    renderCards();
  } catch(e) {
    const box = document.getElementById('vegCardsContainer');
    box.innerHTML = '<div class="veg-empty"></div>';
    box.firstChild.textContent = e.message;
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

function renderCards() {
  const container = document.getElementById('vegCardsContainer');
  if (!vegData.length) { container.innerHTML = '<div class="veg-empty">No vegetables yet.</div>'; return; }
  const num = x => x === null || x === undefined ? '' : x;
  container.innerHTML = vegData.map(v => `<div class="veg-card ${v.is_available ? '' : 'inactive'}" id="vcard-${v.id}" data-name="${esc(String(v.name).toLowerCase())}">
    <div class="veg-card-header">
      ${vegThumb(v)}
      <div class="veg-card-info">
        <div class="veg-card-name">${esc(v.name)}</div>
        <div class="veg-card-meta">per ${esc(v.unit)} <button type="button" onclick="toggleVeg(${v.id})" id="vtoggle-${v.id}" class="badge badge-toggle ${v.is_available ? 'status-confirmed' : 'status-failed'}" aria-label="${v.is_available ? 'Active, tap to turn off' : 'Off, tap to turn on'}">${v.is_available ? 'Active' : 'Off'}</button></div>
      </div>
      <div class="veg-price">
        <label>&#8377;<input type="number" inputmode="decimal" value="${v.price}" id="vprice-${v.id}" min="0" step="0.5" aria-label="Price of ${esc(v.name)}"></label>
        <button type="button" onclick="saveVeg(${v.id})" class="btn-green">Save</button>
      </div>
    </div>
    ${stockNote(v)}
    <div id="vsave-${v.id}" class="vt-msg" role="status"></div>
    <details class="veg-more" data-veg="${v.id}"${openVegCards.has(v.id) ? ' open' : ''}>
      <summary>Edit details</summary>
      <div class="veg-card-field"><label for="vname-${v.id}">Name</label><input type="text" value="${esc(v.name)}" id="vname-${v.id}"></div>
      <div class="veg-card-two">
        <div class="veg-card-field"><label for="vunit-${v.id}">Unit</label><select id="vunit-${v.id}">${unitOptions(v.unit)}</select></div>
        <div class="veg-card-field"><label for="vmax-${v.id}">Max per order</label><input type="number" value="${maxOf(v)}" id="vmax-${v.id}" min="1" max="100" step="1"></div>
      </div>
      <div class="veg-card-two">
        <div class="veg-card-field vt-stock"><label for="vstock-${v.id}">Stock (${esc(v.unit)})</label><input type="number" inputmode="decimal" min="0" step="0.25" value="${num(v.stock_qty)}" id="vstock-${v.id}" placeholder="Not counted"></div>
        <div class="veg-card-field vt-stock"><label for="valert-${v.id}">Alert at</label><input type="number" inputmode="decimal" min="0" step="0.25" value="${num(v.low_stock_at)}" id="valert-${v.id}" placeholder="${LOW_DEFAULT}"></div>
      </div>
      <div class="veg-card-field"><label for="vimg-${v.id}">Photo link</label>
        <div class="vt-img">
          <input type="text" value="${esc(v.image_url || '')}" id="vimg-${v.id}" placeholder="Image URL">
          <label class="btn-outline vt-upload"><input type="file" accept="image/*" id="vfile-${v.id}" onchange="uploadVegImage(${v.id}, this)" hidden>${ICON_UPLOAD} Upload</label>
        </div>
        <span id="vupload-status-${v.id}" class="vt-msg"></span>
      </div>
      <div class="veg-card-actions">
        <button type="button" onclick="saveVeg(${v.id})" class="btn-green">Save changes</button>
        <button type="button" onclick="deleteVeg(${v.id}, '${esc(v.name)}')" class="btn-outline btn-icon" aria-label="Delete ${esc(v.name)}" title="Delete">${ICON_TRASH}</button>
      </div>
    </details>
  </div>`).join('');
  container.querySelectorAll('details.veg-more').forEach(d => d.addEventListener('toggle', () => { const id = Number(d.dataset.veg); if (d.open) openVegCards.add(id); else openVegCards.delete(id); }));
  filterVegs();
}

function filterVegs() {
  const term = document.getElementById('vegSearch').value.trim().toLowerCase();
  document.querySelectorAll('.veg-card').forEach(c => { c.hidden = term !== '' && c.dataset.name.indexOf(term) === -1; });
}
document.getElementById('vegSearch').addEventListener('input', filterVegs);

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
  if(!(mx>=1&&mx<=100)){adminToast('Max per order must be 1 to 100.','bad');return;}
  if(!n||!(p>0)){adminToast('Enter a name and a price above zero.','bad');return;}
  const body={id:id,name:n,price:p,unit:u,image_url:i,max_qty:mx};
  // only what was typed: the count on screen may be older than the orders placed since
  if(stockEl && stockEl.value!==stockEl.defaultValue) body.stock_qty=stockEl.value;
  if(alertEl && alertEl.value!==alertEl.defaultValue) body.low_stock_at=alertEl.value;
  s.textContent='';
  try { const r=await fetch('../api/vegetables.php?action=update',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}); const d=await r.json();
    if(d.success){adminToast(n+' saved');loadInventory();}else adminToast(d.message||'Not saved.','bad'); }catch(e){adminToast('Network problem. Not saved.','bad');}
}

async function toggleVeg(id) {
  try { const r=await fetch('../api/vegetables.php?action=toggle',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})}); const d=await r.json(); if(d.success)loadInventory(); }
  catch(e){adminToast('Network problem.','bad');}
}

async function uploadVegImage(id, input, statusId) {
  const f=input.files[0]; const s=document.getElementById(statusId||'vupload-status-'+id); if(!f)return;
  s.style.color=''; s.textContent='Uploading…';
  const d=await sendPhoto(f, id);
  input.value=''; // lets the same file be picked again
  if(d.success){adminToast('Photo uploaded');loadInventory();}
  else{s.style.color='var(--fs-danger)';s.textContent=d.message;}
}

async function deleteVeg(id, name) {
  const yes = await adminConfirm({ title: 'Delete ' + name + '?', text: 'It is removed for good. This cannot be undone.', ok: 'Delete', cancel: 'Keep it', danger: true });
  if (!yes) return;
  try { const r=await fetch('../api/vegetables.php?action=delete',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id})}); const d=await r.json();
    if(d.success){loadInventory();adminToast(name+' deleted.');}else adminToast(d.message||'Not deleted.','bad'); }catch(e){adminToast('Network problem.','bad');}
}
</script>

<?php adminThemeScript(); ?>
</body>
</html>
