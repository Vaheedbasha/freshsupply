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

const FS_DAY_START = '06:30';            // deliveries start
const FS_DEFAULT_LAST_ORDER = '19:00';   // orders placed by this time are delivered the same day

// One-hour slots from 6:30 AM; for today the customer sees only the ones still to come
const FS_DEFAULT_SLOTS = "06:30-07:30\n07:30-08:30\n08:30-09:30\n09:30-10:30\n10:30-11:30\n11:30-12:30\n12:30-13:30\n13:30-14:30\n14:30-15:30\n15:30-16:30\n16:30-17:30\n17:30-18:30\n18:30-19:30\n19:30-20:30";

const FS_DEFAULT_MINUTES = '30-60';   // how long a delivery takes from the order, over all areas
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

/** Minutes from the order to the door: about 30 for the closest areas, 60 for the farthest, 45 if not known. */
function fs_eta_minutes(?float $km): int {
    if ($km === null) return 45;
    return (int)min(60, 30 + 5 * round($km / FS_FAR_KM * 6));
}

/** The latest time of day an order is still delivered the same day, as "19:00". */
function fs_last_order_time(): string {
    $t = trim(getStoreSetting('same_day_last_order', ''));
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : FS_DEFAULT_LAST_ORDER;
}

/** When an order placed now should arrive: the area's travel time from the order, never counted before deliveries start. */
function fs_promise_eta(string $deliveryDate, ?float $km, DateTimeInterface $now): string {
    $start = new DateTimeImmutable($deliveryDate . ' ' . FS_DAY_START, $now->getTimezone());
    $from = $now > $start ? DateTimeImmutable::createFromInterface($now) : $start;
    return $from->modify('+' . fs_eta_minutes($km) . ' minutes')->format('Y-m-d H:i:s');
}

/** "4:45 PM" for a stored arrival time, or ''. */
function fs_eta_label(?string $etaAt): string {
    $t = $etaAt ? strtotime($etaAt) : false;
    return $t ? date('g:i A', $t) : '';
}

/** The arrival time promised for an open order, while that time is still ahead; otherwise ''. */
function fs_order_eta(string $orderId): string {
    try {
        $q = db()->prepare("SELECT eta_at FROM orders WHERE order_id = ? AND status IN ('pending','confirmed','processing','out_for_delivery')");
        $q->execute([$orderId]);
        $at = (string)$q->fetchColumn();   // the site's own clock (India)
        return $at !== '' && strtotime($at) > time() ? fs_eta_label($at) : '';
    } catch (Throwable $e) {
        return '';   // the column appears with the first order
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
