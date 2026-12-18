<?php
/** Small text helpers for admin pages: "500g", "2kg", "3 piece", "2 h ago". */

function fsQtyText($qty, string $unit): string {
    $q = (float)$qty;
    if (strcasecmp($unit, 'Kg') === 0) {
        return $q < 1 ? (int)round($q * 1000) . 'g' : rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.') . 'kg';
    }
    return rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.') . ' ' . strtolower($unit);
}

function fsAgo(int $mins): string {
    if ($mins < 1) return 'just now';
    if ($mins < 60) return $mins . ' min ago';
    if ($mins < 1440) return floor($mins / 60) . ' h ago';
    return floor($mins / 1440) . ' d ago';
}
