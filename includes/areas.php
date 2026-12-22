<?php
/**
 * FreshSupply - areas.php
 *
 * Delivery areas and time slots. For now the shop delivers only in Guntakal.
 * The owner edits the lists in Admin > Settings; the lists below are used while those boxes are empty.
 *
 * Area lines:  Area name | km from the shop | latitude,longitude   (only the name is required)
 * Slot lines:  07:00-08:00
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/store.php';

const FS_TOWN_LAT = 15.1674;        // middle of Guntakal
const FS_TOWN_LNG = 77.3735;
const FS_TOWN_RADIUS_KM = 12;       // the town and the villages around it

const FS_DEFAULT_PINS = '515801, 515803';   // India Post: Guntakal town, and Old Guntakal with the villages

// One-hour slots from 7 AM to 8 PM; for today the customer sees only the ones still to come
const FS_DEFAULT_SLOTS = "07:00-08:00\n08:00-09:00\n09:00-10:00\n10:00-11:00\n11:00-12:00\n12:00-13:00\n13:00-14:00\n14:00-15:00\n15:00-16:00\n16:00-17:00\n17:00-18:00\n18:00-19:00\n19:00-20:00";

const FS_DEFAULT_MINUTES = '30-60';   // how long a delivery takes once it is out, over all areas
const FS_FAR_KM = 3.3;                // the farthest listed area: it gets the full hour

// Coordinates are OpenStreetMap's points for the areas it knows.
const FS_DEFAULT_AREAS = <<<'TXT'
A.C.S. Mill Colony | 2.6
Acharamma Kottala | 1.8
Ambedkar Nagar | 0.6 | 15.1593,77.3917
Anjaman Colony | 0.6
Aravinda Nagar | 2.1 | 15.1729,77.3652
B.T. Pakirappa Colony | 1.9
Bank Colony | 1.3
Bhagya Nagar | 1.4 | 15.1683,77.3675
Hampaiah Colony | 2.4 | 15.1782,77.3726
Hanumesh Nagar | 1.7 | 15.1590,77.3774
Housing Board (APHB) Colony | 0.6
Indira Colony | 1.4
Kesava Colony | 0.5
Maniyars Colony | 3.3
Maruti Nagar | 1.1
Modinabad | 2.2
Rajendra Nagar | 1.8 | 15.1638,77.3871
S.N. Pet | 0.8 | 15.1743,77.3818
Shanti Nagar | 1.4
Sidheswar Nagar | 0.6
Tilak Nagar | 1.9 | 15.1609,77.3817
V.V. Nagar | 1.5
Valmiki Circle | 3.3
TXT;

/** An area name or address reduced to plain words, so "V.V. Nagar", "VV Nagar" and "v v nagar" are the same. */
function fs_area_key(string $text): string {
    $t = mb_strtolower((string)preg_replace('/\([^)]*\)/', ' ', $text));
    $t = str_replace('.', ' ', $t);
    $t = trim((string)preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $t));
    return (string)preg_replace('/\b(\p{L}) (?=\p{L}\b)/u', '$1', $t);   // single letters join: "s n pet" -> "sn pet"
}

/** The areas the owner set, or the built-in list. The same area written twice is kept once. */
function fs_area_list(?string $text = null): array {
    if ($text === null) $text = trim(getStoreSetting('delivery_areas', ''));
    if ($text === '') $text = FS_DEFAULT_AREAS;
    $out = []; $seen = [];
    foreach (preg_split('/\R/', $text) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $p = array_map('trim', explode('|', $line));
        $name = mb_substr($p[0], 0, 80);
        $key = fs_area_key($name);
        if ($key === '' || isset($seen[$key])) continue;
        $seen[$key] = true;
        $km = preg_match('/^\d{1,2}(?:\.\d+)?(?:\s*km)?$/i', $p[1] ?? '') ? (float)$p[1] : null;
        $lat = null; $lng = null;
        if (preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $p[2] ?? '', $m)) { $lat = (float)$m[1]; $lng = (float)$m[2]; }
        $out[] = ['name' => $name, 'km' => $km, 'lat' => $lat, 'lng' => $lng];
    }
    return $out;
}

/** The listed area with this name, or null. */
function fs_area_find(string $name): ?array {
    $key = fs_area_key($name);
    if ($key === '') return null;
    foreach (fs_area_list() as $a) if (fs_area_key($a['name']) === $key) return $a;
    return null;
}

/** The address with the area added at the end, unless the customer already wrote it. */
function fs_address_with_area(string $address, string $area): string {
    $address = trim($address);
    $key = fs_area_key($area);
    if ($key === '' || strpos(' ' . fs_area_key($address) . ' ', ' ' . $key . ' ') !== false) return $address;
    return rtrim($address, " ,\t\r\n") . ', ' . $area;
}

/** "7 AM" or "4:30 PM" for "07:00" or "16:30". */
function fs_clock(string $hm): string {
    [$h, $m] = array_map('intval', explode(':', $hm . ':0'));
    return (($h % 12) ?: 12) . ($m ? sprintf(':%02d', $m) : '') . ($h < 12 ? ' AM' : ' PM');
}

/** "7 AM – 10 AM" for a stored slot such as "07:00-10:00". Empty for anything else. */
function fs_slot_label(?string $slot): string {
    if (!preg_match('/^(\d\d:\d\d)-(\d\d:\d\d)$/', (string)$slot, $m)) return '';
    return fs_clock($m[1]) . ' – ' . fs_clock($m[2]);
}

/** The delivery slots, earliest first: [['id' => '07:00-10:00', 'start' => '07:00', 'label' => '7 AM – 10 AM'], ...] */
function fs_slot_list(?string $text = null): array {
    if ($text === null) $text = trim(getStoreSetting('delivery_slots', ''));
    $read = function (string $t): array {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', $t) as $line) {
            if (!preg_match('/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-3]):([0-5]\d)\s*$/', $line, $m)) continue;
            $start = sprintf('%02d:%02d', $m[1], $m[2]); $end = sprintf('%02d:%02d', $m[3], $m[4]);
            if ($end <= $start) continue;
            $out[$start . '-' . $end] = ['id' => $start . '-' . $end, 'start' => $start, 'label' => fs_slot_label($start . '-' . $end)];
        }
        ksort($out);
        return array_values($out);
    };
    return $read($text) ?: $read(FS_DEFAULT_SLOTS);
}

/** The PIN codes the shop delivers to. */
function fs_allowed_pins(): array {
    preg_match_all('/\d{6}/', getStoreSetting('delivery_pins', ''), $m);
    if (!$m[0]) preg_match_all('/\d{6}/', FS_DEFAULT_PINS, $m);
    return $m[0];
}

/** A PIN code in this address that is outside the delivery area, or '' when the address is fine. */
function fs_foreign_pin(string $address): string {
    if (!preg_match_all('/(?<!\d)[1-9]\d{5}(?!\d)/', $address, $m)) return '';
    return array_intersect($m[0], fs_allowed_pins()) ? '' : $m[0][0];
}

function fs_outside_town_message(): string {
    return 'Sorry, we deliver only in Guntakal (PIN ' . implode(', ', fs_allowed_pins()) . ').';
}

/** Kilometres between two points (good enough for a town). */
function fs_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $x = deg2rad($lng2 - $lng1) * cos(deg2rad(($lat1 + $lat2) / 2));
    $y = deg2rad($lat2 - $lat1);
    return sqrt($x * $x + $y * $y) * 6371;
}

function fs_geo_in_town(float $lat, float $lng): bool {
    return fs_km($lat, $lng, FS_TOWN_LAT, FS_TOWN_LNG) <= FS_TOWN_RADIUS_KM;
}

/** The listed area whose point is within 350 m of the customer, or ''. */
function fs_nearest_area(float $lat, float $lng): string {
    $best = ''; $bestKm = 0.35;
    foreach (fs_area_list() as $a) {
        if ($a['lat'] === null) continue;
        $km = fs_km($lat, $lng, $a['lat'], $a['lng']);
        if ($km <= $bestKm) { $best = $a['name']; $bestKm = $km; }
    }
    return $best;
}

/** Minutes from "Start delivery" to the door: about 30 for the closest areas, 60 for the farthest, 45 if not known. */
function fs_eta_minutes(?float $km): int {
    if ($km === null) return 45;
    return (int)min(60, 30 + 5 * round($km / FS_FAR_KM * 6));
}

/** "4:45 PM" for a stored arrival time, or ''. */
function fs_eta_label(?string $etaAt): string {
    $t = $etaAt ? strtotime($etaAt) : false;
    return $t ? date('g:i A', $t) : '';
}

/**
 * Call just before an order is set to "out for delivery": works out when it should arrive and keeps it.
 * An order that is already out keeps the time the customer was told. Returns "4:45 PM" or ''.
 */
function fs_start_eta(string $orderId): string {
    if (!fs_ensure_order_area_columns()) return '';
    try {
        $q = db()->prepare('SELECT status, delivery_area, eta_at FROM orders WHERE order_id = ?');
        $q->execute([$orderId]);
        $o = $q->fetch(PDO::FETCH_ASSOC);
        if (!$o) return '';
        if ($o['status'] === 'out_for_delivery') return fs_eta_label($o['eta_at']);
        $area = fs_area_find((string)$o['delivery_area']);
        $etaAt = date('Y-m-d H:i:s', time() + 60 * fs_eta_minutes($area['km'] ?? null));   // the site's own clock (India)
        db()->prepare('UPDATE orders SET eta_at = ? WHERE order_id = ?')->execute([$etaAt, $orderId]);
        return fs_eta_label($etaAt);
    } catch (Throwable $e) {
        error_log('[FreshSupply] arrival time failed: ' . $e->getMessage());
        return '';
    }
}

/** The arrival time of an order that is on its way, or ''. */
function fs_order_eta(string $orderId): string {
    try {
        $q = db()->prepare("SELECT eta_at FROM orders WHERE order_id = ? AND status = 'out_for_delivery'");
        $q->execute([$orderId]);
        return fs_eta_label($q->fetchColumn() ?: null);
    } catch (Throwable $e) {
        return '';   // the column appears with the first delivery that is started
    }
}

/** Make sure orders has delivery_area, delivery_slot and eta_at (once per request). */
function fs_ensure_order_area_columns(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $have = [];
        foreach (db()->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN) as $c) $have[$c] = true;
        if (empty($have['delivery_area'])) db()->exec('ALTER TABLE orders ADD COLUMN delivery_area VARCHAR(80) NULL DEFAULT NULL');
        if (empty($have['delivery_slot'])) db()->exec('ALTER TABLE orders ADD COLUMN delivery_slot VARCHAR(11) NULL DEFAULT NULL');
        if (empty($have['eta_at'])) db()->exec('ALTER TABLE orders ADD COLUMN eta_at DATETIME NULL DEFAULT NULL');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('order area column check failed: ' . $e->getMessage());
        return $ok = false;
    }
}
