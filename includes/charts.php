<?php
/**
 * Dashboard charts drawn as inline SVG on the server: no chart library and no internet needed.
 * Colors follow the design system: Red = B2C, Charcoal = B2B. Hover a bar or point to see its value.
 */

const CHART_COLORS = ['B2C' => '#c8102e', 'B2B' => '#1e293b', 'Retail' => '#c8102e', 'Business' => '#1e293b'];
const CHART_FALLBACK = ['#c8102e', '#1e293b', '#94a3b8', '#f59e0b'];

function chart_color(string $key, int $i): string
{
    return CHART_COLORS[$key] ?? CHART_FALLBACK[$i % count(CHART_FALLBACK)];
}

function chart_fmt($v, bool $money): string
{
    return $money ? money0($v) : number_format((float) $v);
}

function chart_axis_fmt($v, bool $money): string
{
    return $money ? money_short($v) : (abs($v) >= 1000 ? number_format($v / 1000, 1) . 'k' : (string) round($v));
}

function nice_max(float $max): float
{
    if ($max <= 0) {
        return 1;
    }
    $exp = pow(10, floor(log10($max)));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($max <= $m * $exp) {
            return $m * $exp;
        }
    }
    return 10 * $exp;
}

function chart_legend(array $keys): string
{
    if (count($keys) < 2) {
        return '';
    }
    $html = '<div class="chart-legend">';
    foreach ($keys as $i => $k) {
        $html .= '<span><i style="background:' . chart_color($k, $i) . '"></i>' . e($k) . '</span>';
    }
    return $html . '</div>';
}

/** Vertical bars. $rows = [['label' => 'Jan', 'B2C' => 1, 'B2B' => 2], ...] */
function bar_chart(array $rows, array $keys = ['B2C', 'B2B'], bool $money = true, int $height = 260, bool $stacked = false): void
{
    if (!$rows) {
        echo '<p class="empty">No data for this period.</p>';
        return;
    }
    $w = 760;
    $padL = 58;
    $padB = 28;
    $padT = 10;
    $plotW = $w - $padL - 10;
    $plotH = $height - $padB - $padT;
    $max = 0;
    foreach ($rows as $r) {
        $vals = array_map(fn ($k) => (float) ($r[$k] ?? 0), $keys);
        $max = max($max, $stacked ? array_sum($vals) : max($vals));
    }
    $max = nice_max($max);
    $n = count($rows);
    $slot = $plotW / $n;
    $groupW = min($slot * 0.7, $stacked ? 36 : 36 * count($keys));
    $barW = $stacked ? $groupW : $groupW / count($keys);

    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $height . '" class="chart" role="img">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - $plotH * $i / 4;
        $svg .= '<line x1="' . $padL . '" x2="' . ($w - 10) . '" y1="' . $y . '" y2="' . $y . '" class="grid-line"/>'
            . '<text x="' . ($padL - 8) . '" y="' . ($y + 4) . '" class="axis" text-anchor="end">' . e(chart_axis_fmt($max * $i / 4, $money)) . '</text>';
    }
    $labelEvery = (int) ceil($n / 14);
    foreach ($rows as $i => $r) {
        $x0 = $padL + $slot * $i + ($slot - $groupW) / 2;
        $acc = 0;
        foreach ($keys as $k => $key) {
            $v = (float) ($r[$key] ?? 0);
            $h = $plotH * $v / $max;
            $x = $stacked ? $x0 : $x0 + $barW * $k;
            $y = $padT + $plotH - $h - ($stacked ? $plotH * $acc / $max : 0);
            $acc += $v;
            $svg .= '<rect x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round(max($barW - 2, 1), 1) . '" height="' . round(max($h, 0), 1) . '" rx="3" fill="' . chart_color($key, $k) . '">'
                . '<title>' . e($r['label'] . ' • ' . $key . ': ' . chart_fmt($v, $money)) . '</title></rect>';
        }
        if ($i % $labelEvery === 0) {
            $svg .= '<text x="' . round($padL + $slot * $i + $slot / 2, 1) . '" y="' . ($height - 8) . '" class="axis" text-anchor="middle">' . e($r['label']) . '</text>';
        }
    }
    echo '<div class="chart-box">' . $svg . '</svg>' . chart_legend($keys) . '</div>';
}

/** Line chart with one line per key. */
function line_chart(array $rows, array $keys = ['B2C', 'B2B'], bool $money = true, int $height = 260): void
{
    if (!$rows) {
        echo '<p class="empty">No data for this period.</p>';
        return;
    }
    $w = 760;
    $padL = 58;
    $padB = 28;
    $padT = 10;
    $plotW = $w - $padL - 16;
    $plotH = $height - $padB - $padT;
    $max = 0;
    foreach ($rows as $r) {
        foreach ($keys as $k) {
            $max = max($max, (float) ($r[$k] ?? 0));
        }
    }
    $max = nice_max($max);
    $n = count($rows);
    $step = $n > 1 ? $plotW / ($n - 1) : 0;
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $height . '" class="chart" role="img">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - $plotH * $i / 4;
        $svg .= '<line x1="' . $padL . '" x2="' . ($w - 10) . '" y1="' . $y . '" y2="' . $y . '" class="grid-line"/>'
            . '<text x="' . ($padL - 8) . '" y="' . ($y + 4) . '" class="axis" text-anchor="end">' . e(chart_axis_fmt($max * $i / 4, $money)) . '</text>';
    }
    foreach ($keys as $k => $key) {
        $pts = [];
        $dots = '';
        foreach ($rows as $i => $r) {
            $v = (float) ($r[$key] ?? 0);
            $x = round($padL + ($n > 1 ? $step * $i : $plotW / 2), 1);
            $y = round($padT + $plotH - $plotH * $v / $max, 1);
            $pts[] = "{$x},{$y}";
            $dots .= '<circle cx="' . $x . '" cy="' . $y . '" r="3.5" fill="' . chart_color($key, $k) . '"><title>' . e($r['label'] . ' • ' . $key . ': ' . chart_fmt($v, $money)) . '</title></circle>';
        }
        $svg .= '<polyline fill="none" stroke="' . chart_color($key, $k) . '" stroke-width="2.2" points="' . implode(' ', $pts) . '"/>' . $dots;
    }
    $labelEvery = (int) ceil($n / 12);
    foreach ($rows as $i => $r) {
        if ($i % $labelEvery === 0) {
            $svg .= '<text x="' . round($padL + ($n > 1 ? $step * $i : $plotW / 2), 1) . '" y="' . ($height - 8) . '" class="axis" text-anchor="middle">' . e($r['label']) . '</text>';
        }
    }
    echo '<div class="chart-box">' . $svg . '</svg>' . chart_legend($keys) . '</div>';
}

/** Horizontal ranked bars. $data = [[label, value], ...] or [['label' => ..., 'value' => ...], ...] */
function hbar_chart(array $data, bool $money = true, string $color = '#c8102e'): void
{
    $data = array_map(fn ($d) => isset($d['label']) ? $d : ['label' => $d[0], 'value' => $d[1]], $data);
    if (!$data) {
        echo '<p class="empty">No data yet.</p>';
        return;
    }
    $max = max(array_map(fn ($d) => (float) $d['value'], $data)) ?: 1;
    echo '<div class="hbars">';
    foreach ($data as $d) {
        $pct = max(1, round(100 * (float) $d['value'] / $max, 1));
        echo '<div class="hbar-row" title="' . e($d['label'] . ': ' . chart_fmt($d['value'], $money)) . '"><span class="hbar-label">' . e($d['label']) . '</span>'
            . '<span class="hbar-track"><span class="hbar-fill" style="width:' . $pct . '%;background:' . e($color) . '"></span></span>'
            . '<span class="hbar-value">' . e(chart_fmt($d['value'], $money)) . '</span></div>';
    }
    echo '</div>';
}

/** Horizontal share bar, e.g. B2C vs B2B revenue split. $parts = [[label, value, color], ...] */
function share_bar(array $parts): void
{
    $total = array_sum(array_map(fn ($p) => (float) $p[1], $parts)) ?: 1;
    echo '<div class="share"><div class="share-track">';
    foreach ($parts as [$label, $value, $color]) {
        echo '<span style="width:' . round(100 * $value / $total, 2) . '%;background:' . e($color) . '" title="' . e($label) . '"></span>';
    }
    echo '</div><div class="chart-legend">';
    foreach ($parts as [$label, $value, $color]) {
        echo '<span><i style="background:' . e($color) . '"></i>' . e($label) . ' • ' . round(100 * $value / $total) . '%</span>';
    }
    echo '</div></div>';
}
