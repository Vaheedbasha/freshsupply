/**
 * FreshSupply — map-pick.js
 * The map on the cart page: the customer sees where the pin is, and moves the map until the pin is on their door.
 * The map library (Leaflet) and the map pictures (OpenStreetMap) are fetched only when the map is opened.
 * Uses fsGeo, pinOff, pinAt and kmBetween from cart-page.js.
 */
const LEAFLET = 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet';
const MAP_PIN_ZOOM = 17;   // closer than this, a pin means a building and not a neighbourhood
let _leaflet = null;       // the promise of the library
let _map = null;

function loadLeaflet() {
  if (window.L) return Promise.resolve();
  if (!_leaflet) {
    const add = (tag, props) => new Promise((ok, fail) => {
      const el = Object.assign(document.createElement(tag), props);
      el.onload = ok;
      el.onerror = () => { el.remove(); fail(new Error('map')); };
      document.head.appendChild(el);
    });
    _leaflet = Promise.all([
      add('link', { rel: 'stylesheet', href: LEAFLET + '.css', crossOrigin: 'anonymous', integrity: 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=' }),
      add('script', { src: LEAFLET + '.js', crossOrigin: 'anonymous', integrity: 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=' }),
    ]).catch(e => { _leaflet = null; throw e; });
  }
  return _leaflet;
}

function mapHint(text, warn) {
  const hint = document.getElementById('mapHint');
  if (!hint) return;
  hint.textContent = text;
  hint.classList.toggle('warn', !!warn);
}

/** "Use this spot" works only close up and inside the town. */
function mapCheck() {
  if (!_map || !_map._loaded) return;
  const c = _map.getCenter(), town = window.FS_TOWN;
  const outside = kmBetween(c.lat, c.lng, town.lat, town.lng) > town.km;
  const far = _map.getZoom() < MAP_PIN_ZOOM;
  document.getElementById('mapSaveBtn').disabled = outside || far;
  mapHint(outside ? 'That spot is outside Guntakal.' : far ? 'Zoom in closer to place the pin.' : 'Move the map until the pin is on your door.', outside);
}

async function openMapPicker() {
  const sheet = document.getElementById('mapSheet');
  if (!sheet || !sheet.hidden) return;
  // Outside <main>, so nothing on the page can put the header or bottom bar over it.
  if (sheet.parentNode !== document.body) document.body.appendChild(sheet);
  sheet.hidden = false;
  document.body.classList.add('map-open');
  history.pushState({ fsMap: true }, '');   // the phone's Back button closes the map
  document.getElementById('mapSaveBtn').disabled = true;
  mapHint('Loading the map\u2026');
  try { await loadLeaflet(); }
  catch (e) { mapHint('The map could not load. Check your connection and try again.', true); return; }
  if (sheet.hidden) return;   // closed while it was loading

  const town = window.FS_TOWN;
  const spot = fsGeo || (window.fsLastLocation ? window.fsLastLocation(30 * 60 * 1000) : null);
  const start = spot && kmBetween(spot.lat, spot.lng, town.lat, town.lng) <= town.km ? spot : town;
  if (!_map) {
    _map = L.map('mapCanvas', { zoomControl: false });
    L.control.zoom({ position: 'bottomleft' }).addTo(_map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(_map);
    _map.on('moveend zoomend', mapCheck);
  }
  _map.invalidateSize();
  _map.setView([start.lat, start.lng], start === town ? 15 : 18, { animate: false });
  mapCheck();
}

function closeMapPicker(fromBack) {
  const sheet = document.getElementById('mapSheet');
  if (!sheet || sheet.hidden) return;
  sheet.hidden = true;
  document.body.classList.remove('map-open');
  if (fromBack !== true && history.state && history.state.fsMap) history.back();
}

/** The place under the pin becomes the location: exact, because the customer put it there. */
async function mapUseSpot() {
  if (!_map) return;
  const c = _map.getCenter();
  closeMapPicker();
  pinOff = false;
  await pinAt({ lat: c.lat, lng: c.lng, acc: 0 }, false);
}

/** Jump the map to where the phone is; nothing is saved until "Use this spot". */
function mapGps() {
  const btn = document.getElementById('mapGpsBtn');
  if (!('geolocation' in navigator) || !window.isSecureContext) { mapHint('This browser cannot share your location here.', true); return; }
  btn.disabled = true;
  window.fsGetPosition({ precise: true, maxAge: 0 })
    .then(c => { if (_map) _map.setView([c.lat, c.lng], 18); })
    .catch(() => mapHint('Your location is not available right now.', true))
    .then(() => { btn.disabled = false; });
}

window.addEventListener('popstate', () => closeMapPicker(true));
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMapPicker(); });
