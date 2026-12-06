<?php
/** Financial report for a date range, printable. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('finance.reports');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-01-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$r = financial_report($from, $to);
$s = $r['summary'];
layout_workspace_start('Financial Reports', 'finance');
page_header('Financial Report', e(fmt_date($from)) . ' to ' . e(fmt_date($to)), [], '<button class="btn btn-info" data-print>' . btn_text('Print / Save as PDF') . '</button>');
filter_bar(field('from', 'From', $from, 'date') . field('to', 'To', $to, 'date'), 'Run report');
grid_open(4, 'mt');
metric('Collected (verified)', money($s['collected'] ?? 0), num($s['verified_count'] ?? 0) . ' payments', 'ok');
metric('Uncollected', money($s['uncollected'] ?? 0), 'Awaiting or pending');
metric('Voided', money($s['voided'] ?? 0), 'Reversed after verification');
metric('Rejected', num($s['rejected_count'] ?? 0), 'Could not be verified');
grid_close();
card_open('Collections by month', 'mt');
bar_chart($r['monthly'], ['B2C', 'B2B'], true, 260, true);
card_close();
echo '<div class="two-col-wide mt">';
card_open('By channel');
data_table($r['byChannel'], ['Channel' => fn ($x) => channel_badge($x['channel']), 'Payments' => fn ($x) => num($x['n']), 'Collected' => fn ($x) => money($x['collected'])], null, 'No collections in this period.');
card_close();
card_open('By payment method');
data_table($r['byMethod'], ['Method' => fn ($x) => e($x['name']), 'Payments' => fn ($x) => num($x['n']), 'Collected' => fn ($x) => money($x['collected'])], null, 'No collections in this period.');
card_close();
echo '</div><p class="small muted mt">Generated ' . e(fmt_datetime(date('Y-m-d H:i:s'))) . ' by ' . e(current_user()['email']) . '.</p>';
layout_workspace_end();
