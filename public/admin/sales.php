<?php
// ============================================================
// public/admin/sales.php
//
// Tab 1 of 4 (item 13). Replaces dashboard.php + reports.php.
// Shows today's numbers, a 7-day trend, and the latest 5-10
// transactions, with a button out to the full order history
// (admin/orders.php — kept as its own page, just not in the nav
// anymore since it's one click away from here).
// ============================================================

require_once __DIR__ . '/../../config/init.php';
requireRole(ROLE_ADMIN);
$db = Database::getInstance();

// ── KPI cards ────────────────────────────────────────────────
// Sales are recognized when payment is confirmed, using the payment date.
$todaySalesStmt = $db->query(
  "SELECT COALESCE(SUM(o.total_amount),0)
   FROM orders o JOIN payments p ON p.order_id = o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at >= CURDATE()
     AND p.paid_at < CURDATE() + INTERVAL 1 DAY"
);
$todaySales = (float) $todaySalesStmt->fetchColumn();

$todayCountStmt = $db->query(
  "SELECT COUNT(*)
   FROM orders o JOIN payments p ON p.order_id = o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at >= CURDATE()
     AND p.paid_at < CURDATE() + INTERVAL 1 DAY"
);
$todayCount = (int) $todayCountStmt->fetchColumn();

$pendingPaymentCount = (int) $db->query(
  "SELECT COUNT(*) FROM orders o JOIN payments p ON p.order_id = o.id
   WHERE p.payment_status = 'pending' AND o.status != 'cancelled'"
)->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE order_type='pre-order' AND status IN ('pending','preparing','ready')");
$stmt->execute();
$activePreorders = (int) $stmt->fetchColumn();

$stmt = $db->query("SELECT COUNT(*) FROM order_cancellation_requests WHERE status='refund_required'");
$pendingRefunds = (int) $stmt->fetchColumn();

// ── Period-based Sales Report + Best Sellers (item 1 & 2) ───
// One period selector drives both sections below, so "Monthly" always
// means the same date range in the totals card and the best-sellers list.
$period = $_GET['period'] ?? 'daily';
if (!in_array($period, ['daily', 'weekly', 'monthly', 'quarterly', 'yearly'], true)) $period = 'daily';

// How far back an admin can step through this period, so "view previous
// periods" stays a quick comparison tool rather than an unbounded
// historical report browser: 2 weeks of days, 12 weeks, 6 months,
// 4 quarters (a year), or 3 years back.
$maxOffset = ['daily' => 14, 'weekly' => 12, 'monthly' => 6, 'quarterly' => 4, 'yearly' => 3][$period];
$offset    = max(0, min((int) ($_GET['offset'] ?? 0), $maxOffset));

$now = new DateTime();
switch ($period) {
  case 'weekly':
    $now->modify('monday this week')->setTime(0, 0, 0);
    $now->modify("-{$offset} weeks");
    break;
  case 'monthly':
    $now->setDate((int) $now->format('Y'), (int) $now->format('n'), 1)->setTime(0, 0, 0)->modify("-{$offset} months");
    break;
  case 'quarterly':
    $quarterStartMonth = ((int) floor(((int) $now->format('n') - 1) / 3) * 3) + 1;
    $now->setDate((int) $now->format('Y'), $quarterStartMonth, 1)->setTime(0, 0, 0)->modify('-' . ($offset * 3) . ' months');
    break;
  case 'yearly':
    $now->setDate((int) $now->format('Y'), 1, 1)->setTime(0, 0, 0)->modify("-{$offset} years");
    break;
  default:
    $now->setTime(0, 0, 0)->modify("-{$offset} days");
    break; // daily
}

$qStartMonth = ((int) ceil(((int) $now->format('n')) / 3) - 1) * 3 + 1;

switch ($period) {
  case 'weekly':
    $weekEnd = (clone $now)->modify('+6 days');
    $rangeStart = $now->format('Y-m-d 00:00:00');
    $rangeEnd = $weekEnd->format('Y-m-d 23:59:59');
    $periodLabel = $now->format('Y') === $weekEnd->format('Y')
      ? $now->format('M j') . ' – ' . $weekEnd->format('M j, Y')
      : $now->format('M j, Y') . ' – ' . $weekEnd->format('M j, Y');
    break;
  case 'monthly':
    $rangeStart  = $now->format('Y-m-01 00:00:00');
    $rangeEnd    = $now->format('Y-m-t 23:59:59');
    $periodLabel = $now->format('F Y');
    break;
  case 'quarterly':
    $qNum        = (int) (($qStartMonth - 1) / 3) + 1;
    $rangeStart  = $now->format('Y') . '-' . str_pad((string)$qStartMonth, 2, '0', STR_PAD_LEFT) . '-01 00:00:00';
    $rangeEnd    = date('Y-m-t 23:59:59', mktime(0, 0, 0, $qStartMonth + 2, 1, (int) $now->format('Y')));
    $periodLabel = "Q{$qNum} " . $now->format('Y');
    break;
  case 'yearly':
    $rangeStart  = $now->format('Y-01-01 00:00:00');
    $rangeEnd    = $now->format('Y-12-31 23:59:59');
    $periodLabel = $now->format('Y');
    break;
  default: // daily
    $rangeStart  = $now->format('Y-m-d 00:00:00');
    $rangeEnd    = $now->format('Y-m-d 23:59:59');
    $periodLabel = $now->format('F j, Y');
}

$stmt = $db->prepare(
  "SELECT COALESCE(SUM(o.total_amount),0) AS total, COUNT(*) AS cnt
   FROM orders o JOIN payments p ON p.order_id = o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ?"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$periodRow   = $stmt->fetch();
$periodTotal = (float) $periodRow['total'];
$periodCount = (int) $periodRow['cnt'];
$periodAvg   = $periodCount > 0 ? $periodTotal / $periodCount : 0;

$stmt = $db->prepare(
  "SELECT COALESCE(SUM(p.amount_paid - p.change_given),0)
   FROM order_cancellation_requests cr
   JOIN orders o ON o.id = cr.order_id
   JOIN payments p ON p.order_id = o.id
   WHERE cr.status = 'refunded' AND cr.handled_at BETWEEN ? AND ?"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$periodRefunds = (float) $stmt->fetchColumn();
$periodNet = $periodTotal - $periodRefunds;

// Compare with the immediately preceding period of the same length.
$previousPeriodStart = clone $now;
switch ($period) {
  case 'weekly':
    $previousPeriodStart->modify('-1 week');
    break;
  case 'monthly':
    $previousPeriodStart->modify('-1 month');
    break;
  case 'quarterly':
    $previousPeriodStart->modify('-3 months');
    break;
  case 'yearly':
    $previousPeriodStart->modify('-1 year');
    break;
  default:
    $previousPeriodStart->modify('-1 day');
    break;
}
$previousPeriodEnd = (clone $now)->modify('-1 second');
$previousRangeStart = $previousPeriodStart->format('Y-m-d 00:00:00');
$previousRangeEnd = $previousPeriodEnd->format('Y-m-d H:i:s');
$stmt = $db->prepare(
  "SELECT COALESCE(SUM(o.total_amount),0) AS total, COUNT(*) AS cnt
   FROM orders o JOIN payments p ON p.order_id = o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ?"
);
$stmt->execute([$previousRangeStart, $previousRangeEnd]);
$previousPeriodRow = $stmt->fetch();
$previousPeriodTotal = (float) $previousPeriodRow['total'];
$previousPeriodCount = (int) $previousPeriodRow['cnt'];
$salesChangePercent = $previousPeriodTotal > 0 ? (($periodTotal - $previousPeriodTotal) / $previousPeriodTotal) * 100 : null;
$ordersChangePercent = $previousPeriodCount > 0 ? (($periodCount - $previousPeriodCount) / $previousPeriodCount) * 100 : null;
$periodNames = ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'quarterly' => 'quarter', 'yearly' => 'year'];
$periodName = $periodNames[$period];

// Chart granularity changes with the period: hours within a day, days
// within a week/month, months within a quarter/year — always the natural
// breakdown for that span rather than one fixed bucket size.
switch ($period) {
  case 'weekly':
    $buckets = [];
    for ($day = 0; $day < 7; $day++) {
      $date = (clone $now)->modify("+{$day} days")->format('Y-m-d');
      $buckets[$date] = 0.0;
    }
    $stmt = $db->prepare("SELECT DATE(p.paid_at) k, SUM(o.total_amount) t FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$rangeStart, $rangeEnd]);
    foreach ($stmt->fetchAll() as $r) if (array_key_exists($r['k'], $buckets)) $buckets[$r['k']] = (float) $r['t'];
    $reportChartLabels = array_map(fn($date) => date('D', strtotime($date)), array_keys($buckets));
    $reportChartData = array_values($buckets);
    break;
  case 'monthly':
    $daysInMonth = (int) $now->format('t');
    $buckets = array_fill(1, $daysInMonth, 0.0);
    $stmt = $db->prepare("SELECT DAY(p.paid_at) k, SUM(o.total_amount) t FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$rangeStart, $rangeEnd]);
    foreach ($stmt->fetchAll() as $r) $buckets[(int) $r['k']] = (float) $r['t'];
    $reportChartLabels = array_keys($buckets);
    $reportChartData   = array_values($buckets);
    break;
  case 'quarterly':
    $months  = range($qStartMonth, $qStartMonth + 2);
    $buckets = array_fill_keys($months, 0.0);
    $stmt = $db->prepare("SELECT MONTH(p.paid_at) k, SUM(o.total_amount) t FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$rangeStart, $rangeEnd]);
    foreach ($stmt->fetchAll() as $r) $buckets[(int) $r['k']] = (float) $r['t'];
    $reportChartLabels = array_map(fn($m) => date('F', mktime(0, 0, 0, $m, 1)), $months);
    $reportChartData   = array_values($buckets);
    break;
  case 'yearly':
    $buckets = array_fill(1, 12, 0.0);
    $stmt = $db->prepare("SELECT MONTH(p.paid_at) k, SUM(o.total_amount) t FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$rangeStart, $rangeEnd]);
    foreach ($stmt->fetchAll() as $r) $buckets[(int) $r['k']] = (float) $r['t'];
    $reportChartLabels = array_map(fn($m) => date('M', mktime(0, 0, 0, $m, 1)), range(1, 12));
    $reportChartData   = array_values($buckets);
    break;
  default: // daily
    $buckets = array_fill(0, 24, 0.0);
    $stmt = $db->prepare("SELECT HOUR(p.paid_at) k, SUM(o.total_amount) t FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.payment_status IN ('paid','refunded') AND p.paid_at BETWEEN ? AND ? GROUP BY k");
    $stmt->execute([$rangeStart, $rangeEnd]);
    foreach ($stmt->fetchAll() as $r) $buckets[(int) $r['k']] = (float) $r['t'];
    $reportChartLabels = array_map(fn($h) => date('ga', mktime($h, 0, 0)), range(0, 23));
    $reportChartData   = array_values($buckets);
}

// Best sellers and mix charts use only confirmed payments in the selected period.
$stmt = $db->prepare(
  "SELECT p.id, p.name, p.image_path,
          SUM(od.quantity) AS qty_sold,
          SUM(od.subtotal) AS revenue
   FROM order_details od
   JOIN orders o   ON o.id = od.order_id
   JOIN payments pay ON pay.order_id = o.id AND pay.payment_status = 'paid'
   JOIN products p ON p.id = od.product_id
   WHERE pay.paid_at BETWEEN ? AND ? AND o.status != 'cancelled'
   GROUP BY p.id
   ORDER BY qty_sold DESC, revenue DESC
   LIMIT 5"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$bestSellers = $stmt->fetchAll();

$stmt = $db->prepare(
  "SELECT pay.payment_method AS label, SUM(o.total_amount) AS amount, COUNT(*) AS order_count
   FROM orders o JOIN payments pay ON pay.order_id = o.id
   WHERE pay.payment_status IN ('paid','refunded') AND pay.paid_at BETWEEN ? AND ?
   GROUP BY pay.payment_method ORDER BY amount DESC"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$paymentMix = $stmt->fetchAll();

$stmt = $db->prepare(
  "SELECT o.order_type AS label, SUM(o.total_amount) AS amount, COUNT(*) AS order_count
   FROM orders o JOIN payments pay ON pay.order_id = o.id
   WHERE pay.payment_status IN ('paid','refunded') AND pay.paid_at BETWEEN ? AND ?
   GROUP BY o.order_type ORDER BY amount DESC"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$orderTypeMix = $stmt->fetchAll();

$stmt = $db->prepare(
  "SELECT COALESCE(parent.name, c.name) AS label, SUM(od.quantity) AS units
   FROM order_details od
   JOIN orders o ON o.id = od.order_id
   JOIN payments pay ON pay.order_id = o.id AND pay.payment_status = 'paid'
   JOIN products pr ON pr.id = od.product_id
   JOIN categories c ON c.id = pr.category_id
   LEFT JOIN categories parent ON parent.id = c.parent_id
   WHERE pay.paid_at BETWEEN ? AND ? AND o.status != 'cancelled'
   GROUP BY COALESCE(parent.name, c.name) ORDER BY units DESC"
);
$stmt->execute([$rangeStart, $rangeEnd]);
$categoryMix = $stmt->fetchAll();

$makeMixSummary = static function (array $rows, string $valueKey, string $unitLabel): string {
  if (!$rows) return 'No confirmed paid activity in this period yet.';
  $total = array_sum(array_map(static fn($row) => (float) $row[$valueKey], $rows));
  if ($total <= 0) return 'No confirmed paid activity in this period yet.';
  $leader = $rows[0];
  $share = (int) round(((float) $leader[$valueKey] / $total) * 100);
  return e($leader['label']) . ' leads with ' . $share . '% of ' . $unitLabel . ' (' .
    ($valueKey === 'amount' ? peso($leader[$valueKey]) : number_format((float) $leader[$valueKey]) . ' units') .
    ' of ' . ($valueKey === 'amount' ? peso($total) : number_format($total) . ' units') . ').';
};
$paymentMixSummary = $makeMixSummary($paymentMix, 'amount', 'gross paid sales');
$orderTypeMixSummary = $makeMixSummary($orderTypeMix, 'amount', 'gross paid sales');
$categoryMixSummary = $makeMixSummary($categoryMix, 'units', 'items sold');

// ── Revenue trend (last 7 days) ─────────────────────────────
$stmt = $db->prepare("SELECT DATE(p.paid_at) AS d, COALESCE(SUM(o.total_amount),0) AS t
  FROM orders o JOIN payments p ON p.order_id=o.id
  WHERE p.payment_status IN ('paid','refunded') AND p.paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    AND p.paid_at < CURDATE() + INTERVAL 1 DAY
  GROUP BY DATE(p.paid_at) ORDER BY d");
$stmt->execute();
$salesRaw = $stmt->fetchAll();
$salesByDate = [];
for ($i = 6; $i >= 0; $i--) {
  $salesByDate[date('Y-m-d', strtotime("-{$i} days"))] = 0;
}
foreach ($salesRaw as $r) $salesByDate[$r['d']] = (float) $r['t'];
$chartLabels = array_map(fn($d) => date('D', strtotime($d)), array_keys($salesByDate));
$chartData   = array_values($salesByDate);

// ── Sales activity by weekday (28-day windows) ─────────────
// Let admins step back through up to 12 previous non-overlapping windows.
$activityMaxOffset = 12;
$activityOffset = max(0, min((int) ($_GET['activity_offset'] ?? 0), $activityMaxOffset));
$activityEndDate = date('Y-m-d', strtotime('-' . ($activityOffset * 28) . ' days'));
$activityStartDate = date('Y-m-d', strtotime('-27 days', strtotime($activityEndDate)));
$activityEndExclusiveDate = date('Y-m-d', strtotime('+1 day', strtotime($activityEndDate)));
$comparisonStart = $activityStartDate . ' 00:00:00';
$comparisonEnd = $activityEndExclusiveDate . ' 00:00:00';
$activityLabel = date('M j', strtotime($activityStartDate)) . ' – ' . date('M j, Y', strtotime($activityEndDate));
if (date('Y', strtotime($activityStartDate)) !== date('Y', strtotime($activityEndDate))) {
  $activityLabel = date('M j, Y', strtotime($activityStartDate)) . ' – ' . date('M j, Y', strtotime($activityEndDate));
}
$weekdayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$weekdayOccurrences = array_fill(0, 7, 0);
for ($dayOffset = 0; $dayOffset < 28; $dayOffset++) {
  $weekdayIndex = (int) date('w', strtotime("+{$dayOffset} days", strtotime($activityStartDate)));
  $weekdayOccurrences[$weekdayIndex]++;
}
$weekdaySales = array_fill(0, 7, 0.0);
$weekdayOrders = array_fill(0, 7, 0);
$stmt = $db->prepare(
  "SELECT DAYOFWEEK(p.paid_at) - 1 AS weekday_index,
          COALESCE(SUM(o.total_amount),0) AS total,
          COUNT(*) AS order_count
   FROM orders o JOIN payments p ON p.order_id=o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at >= ? AND p.paid_at < ?
   GROUP BY weekday_index"
);
$stmt->execute([$comparisonStart, $comparisonEnd]);
foreach ($stmt->fetchAll() as $weekdayRow) {
  $weekdayIndex = (int) $weekdayRow['weekday_index'];
  $weekdaySales[$weekdayIndex] = (float) $weekdayRow['total'];
  $weekdayOrders[$weekdayIndex] = (int) $weekdayRow['order_count'];
}
$weekdayAverages = [];
foreach ($weekdayNames as $weekdayIndex => $weekdayName) {
  $occurrences = max(1, $weekdayOccurrences[$weekdayIndex]);
  $weekdayAverages[] = [
    'name' => $weekdayName,
    'sales' => $weekdaySales[$weekdayIndex] / $occurrences,
    'orders' => $weekdayOrders[$weekdayIndex] / $occurrences,
  ];
}
$weekdayRanking = $weekdayAverages;
usort($weekdayRanking, static fn($a, $b) => $b['sales'] <=> $a['sales']);
$busiestWeekday = $weekdayRanking[0] ?? null;
$slowestWeekday = $weekdayRanking ? $weekdayRanking[count($weekdayRanking) - 1] : null;
$maxWeekdaySales = $weekdayAverages ? max(array_column($weekdayAverages, 'sales')) : 0.0;
$daysWithOrdersStmt = $db->prepare(
  "SELECT COUNT(DISTINCT DATE(p.paid_at)) FROM orders o JOIN payments p ON p.order_id=o.id
   WHERE p.payment_status IN ('paid','refunded') AND p.paid_at >= ? AND p.paid_at < ?"
);
$daysWithOrdersStmt->execute([$comparisonStart, $comparisonEnd]);
$daysWithOrders = (int) $daysWithOrdersStmt->fetchColumn();

// ── Latest transactions (5-10, per item 13) ─────────────────
$txLimit = 10;
$stmt = $db->prepare(
  "SELECT o.order_number, o.order_type, o.status, o.total_amount, o.created_at,
          p.payment_method, p.payment_status,
          p.paid_at,
          COALESCE(s.full_name, f.full_name, 'Walk-in') AS customer
   FROM orders o
   LEFT JOIN payments p ON o.id = p.order_id
   LEFT JOIN students s ON o.student_id = s.id
   LEFT JOIN faculty  f ON o.faculty_id = f.id
   ORDER BY o.created_at DESC
   LIMIT {$txLimit}"
);
$stmt->execute();
$recentOrders = $stmt->fetchAll();

layoutHeader('Sales', '<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>');
?>
<style>
  .chart-card {
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: 20px;
    margin-bottom: 22px;
  }

  .tx-card {
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: 20px;
  }

  .tx-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
  }

  .sales-page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 18px;
  }

  .sales-page-title {
    margin: 0;
    color: var(--text-color);
    font-size: 1.4rem;
    font-weight: 800;
    letter-spacing: -.02em;
  }

  .sales-page-subtitle {
    margin-top: 4px;
    color: var(--text-muted);
    font-size: .82rem;
    line-height: 1.45;
  }

  .sales-page-header .sales-refresh-note {
    flex: 0 0 auto;
    margin: 3px 0 0;
  }

  .sales-section-label {
    margin: 0 0 10px;
    color: var(--text-secondary);
    font-size: .78rem;
    font-weight: 750;
    letter-spacing: .04em;
    text-transform: uppercase;
  }

  .sales-kpi-grid .stat-card {
    min-height: 132px;
    height: 100%;
  }

  .sales-kpi-grid .stat-content {
    display: grid;
    grid-template-rows: minmax(2.5em, auto) auto 1fr;
    align-content: start;
  }

  .sales-kpi-grid .stat-label {
    line-height: 1.2;
    margin-bottom: var(--space-1);
  }

  .sales-kpi-grid .stat-sub {
    line-height: 1.35;
  }

  .sales-zero-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin: -8px 0 22px;
    padding: 12px 14px;
    border: 1px solid var(--accent-color);
    border-radius: var(--radius-md);
    background: var(--accent-subtle);
    color: var(--text-secondary);
    font-size: .8rem;
    line-height: 1.5;
  }

  .sales-zero-note>i {
    margin-top: 2px;
    color: var(--accent-dark);
  }

  .sales-zero-note a {
    color: var(--primary-color);
    font-weight: 750;
    text-decoration: underline;
    text-underline-offset: 2px;
  }

  /* ── Period Sales Report + Best Sellers (item 1 & 2) ── */
  .report-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--space-3);
    margin-bottom: 16px;
  }

  .period-navigator {
    display: flex;
    align-items: center;
    gap: 6px;
    min-height: 38px;
    margin-top: 5px;
  }

  .period-step {
    display: inline-grid;
    place-items: center;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-color);
    color: var(--text-secondary);
  }

  .period-step:hover:not([aria-disabled="true"]) {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .period-step[aria-disabled="true"] {
    opacity: .42;
    pointer-events: none;
  }

  .period-label {
    min-width: 0;
    color: var(--text-color);
    font-size: .83rem;
    font-weight: 700;
    text-align: center;
  }

  .period-current-link {
    margin-left: 5px;
    color: var(--primary-color);
    font-size: .76rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .report-title {
    font-weight: 700;
    font-size: 1rem;
  }

  .report-sub {
    font-size: 0.78rem;
    color: var(--text-muted);
    margin-top: 2px;
  }

  .report-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 20px;
    margin-bottom: 22px;
  }

  @media (max-width: 1000px) {
    .report-grid {
      grid-template-columns: 1fr;
    }

    .sales-mix-grid {
      grid-template-columns: 1fr 1fr;
    }
  }

  .mini-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
    grid-auto-rows: 1fr;
    align-items: stretch;
    gap: 12px;
    margin-bottom: 16px;
  }

  .mini-stat {
    display: grid;
    grid-template-rows: minmax(2.1em, auto) auto 1fr;
    align-content: start;
    background: var(--surface-raised);
    border-radius: var(--radius-md);
    padding: 12px 14px;
  }

  .mini-stat-label {
    font-size: 0.72rem;
    color: var(--text-muted);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    line-height: 1.2;
    margin-bottom: 4px;
  }

  .mini-stat-value {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--text-color);
  }

  .mini-stat-context {
    margin-top: 4px;
    color: var(--text-muted);
    font-size: .7rem;
    line-height: 1.4;
  }

  .sales-mix-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin: 22px 0;
  }

  .sales-mix-card {
    min-width: 0;
    padding: 18px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    background: var(--surface-color);
  }

  .sales-mix-title {
    margin: 0;
    color: var(--text-color);
    font-size: .95rem;
    font-weight: 750;
  }

  .sales-mix-subtitle {
    margin: 4px 0 12px;
    color: var(--text-muted);
    font-size: .73rem;
    line-height: 1.4;
  }

  .sales-mix-chart {
    position: relative;
    height: 190px;
  }

  .sales-mix-interpretation {
    min-height: 42px;
    margin: 12px 0 10px;
    padding: 10px 11px;
    border-radius: var(--radius-md);
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .74rem;
    line-height: 1.45;
  }

  .sales-mix-list {
    display: grid;
    gap: 7px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .sales-mix-list li {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    color: var(--text-secondary);
    font-size: .72rem;
  }

  .sales-mix-list strong {
    color: var(--text-color);
    text-align: right;
  }

  .payment-status-tag {
    display: inline-block;
    margin-top: 3px;
    padding: 2px 7px;
    border-radius: 999px;
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .68rem;
    font-weight: 700;
    text-transform: capitalize;
  }

  .payment-status-tag.paid {
    color: var(--status-paid);
  }

  .payment-status-tag.pending {
    color: var(--status-pending);
  }

  .payment-status-tag.refunded {
    color: var(--status-refunded);
  }

  .payment-status-tag.failed {
    color: var(--status-cancelled);
  }

  @media (max-width: 560px) {
    .mini-stats {
      grid-template-columns: 1fr;
      grid-auto-rows: auto;
    }

    .mini-stat {
      grid-template-rows: minmax(2.1em, auto) auto auto;
    }
  }

  .best-seller-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--border-color);
  }

  .best-seller-row:last-child {
    border-bottom: none;
  }

  .best-seller-rank {
    flex: 0 0 auto;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: 12px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .best-seller-name {
    font-weight: 600;
    font-size: 13.5px;
  }

  .best-seller-meta {
    font-size: 12px;
    color: var(--text-muted);
  }

  .best-seller-revenue {
    margin-left: auto;
    font-weight: 700;
    color: var(--primary-color);
    font-size: 13.5px;
    white-space: nowrap;
  }

  .sales-refresh-note {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--text-muted);
    font-size: .76rem;
    margin: -8px 0 16px;
  }

  .sales-refresh-note i {
    color: var(--status-ready);
  }

  .sales-activity-card {
    margin: 0 0 24px;
    padding: 18px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    background: var(--surface-color);
    box-shadow: var(--shadow-xs);
  }

  .sales-activity-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 10px;
  }

  .sales-activity-title {
    color: var(--text-color);
    font-size: 1rem;
    font-weight: 750;
  }

  .sales-activity-period {
    flex: 0 0 auto;
    padding: 5px 9px;
    border-radius: 999px;
    background: var(--primary-subtle);
    color: var(--primary-color);
    font-size: .7rem;
    font-weight: 750;
  }

  .activity-window-nav {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 6px;
  }

  .activity-window-step {
    display: inline-grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
    color: var(--text-secondary);
  }

  .activity-window-step:hover:not([aria-disabled="true"]) {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .activity-window-step[aria-disabled="true"] {
    opacity: .42;
    pointer-events: none;
  }

  .activity-current-link {
    margin-left: 3px;
    color: var(--primary-color);
    font-size: .73rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .sales-activity-description {
    max-width: 74ch;
    margin: 0 0 12px;
    color: var(--text-muted);
    font-size: .77rem;
    line-height: 1.45;
  }

  .sales-activity-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    margin-bottom: 14px;
    color: var(--text-secondary);
    font-size: .78rem;
  }

  .sales-activity-summary strong {
    color: var(--text-color);
  }

  .weekday-chart-scroll {
    overflow-x: auto;
    padding: 0 0 7px;
    -webkit-overflow-scrolling: touch;
  }

  .weekday-scroll-hint {
    display: none;
    margin: -2px 0 8px;
    color: var(--text-muted);
    font-size: .7rem;
  }

  .weekday-chart {
    display: grid;
    grid-template-columns: repeat(7, minmax(64px, 1fr));
    gap: 8px;
    min-width: 500px;
    align-items: end;
  }

  .weekday-column {
    display: grid;
    grid-template-rows: auto 112px auto auto;
    gap: 5px;
    min-width: 0;
    text-align: center;
  }

  .weekday-sales {
    overflow: hidden;
    color: var(--text-secondary);
    font-size: .68rem;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .weekday-track {
    display: flex;
    align-items: flex-end;
    justify-content: center;
    overflow: hidden;
    padding: 5px 10px 0;
    border-bottom: 1px solid var(--border-color);
    border-radius: 8px 8px 0 0;
    background: linear-gradient(to top, var(--surface-raised), transparent 75%);
  }

  .weekday-bar {
    width: min(100%, 34px);
    min-height: 0;
    border-radius: 7px 7px 0 0;
    background: linear-gradient(180deg, var(--primary-color), var(--primary-dark));
    transition: height .2s ease;
  }

  .weekday-bar.peak {
    background: linear-gradient(180deg, var(--accent-color), var(--primary-color));
  }

  .weekday-name {
    color: var(--text-color);
    font-size: .75rem;
    font-weight: 750;
  }

  .weekday-orders {
    color: var(--text-muted);
    font-size: .65rem;
    white-space: nowrap;
  }

  .transactions-mobile {
    display: none;
  }

  .sales-chart-wrap {
    position: relative;
    height: 260px;
  }

  .sales-chart-wrap.compact {
    height: 220px;
  }

  .sales-chart-note {
    margin: 0 0 10px;
    color: var(--text-muted);
    font-size: .78rem;
    line-height: 1.45;
  }

  @media (max-width: 640px) {
    .sales-page-header {
      display: block;
      margin-bottom: 16px;
    }

    .sales-page-title {
      font-size: 1.22rem;
    }

    .sales-refresh-note {
      margin: 8px 0 0;
    }

    .chart-card {
      padding: 15px;
    }

    .sales-activity-card {
      padding: 14px;
    }

    .sales-activity-summary {
      display: grid;
      gap: 5px;
    }

    .activity-window-nav {
      justify-content: flex-start;
    }

    .weekday-scroll-hint {
      display: block;
    }

    .report-head {
      align-items: stretch;
    }

    .period-navigator {
      flex-wrap: wrap;
    }

    .period-label {
      text-align: left;
    }

    .report-head .tab-bar {
      width: 100%;
    }

    .report-head .tab-btn {
      flex: 1 0 auto;
      justify-content: center;
      min-height: 38px;
    }

    .sales-chart-wrap {
      height: 230px;
    }

    .sales-chart-wrap.compact {
      height: 210px;
    }

    .sales-mix-grid {
      grid-template-columns: 1fr;
      gap: 12px;
    }

    .sales-mix-card {
      padding: 15px;
    }

    .tx-card {
      padding: 14px;
    }

    .tx-card-head {
      align-items: flex-start;
      flex-direction: column;
    }

    .transactions-desktop {
      display: none;
    }

    .transactions-mobile {
      display: grid;
      gap: 10px;
    }

    .transaction-card {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      gap: 9px 12px;
      padding: 13px;
      border: 1px solid var(--border-color);
      border-radius: var(--radius-md);
      background: var(--surface-raised);
    }

    .transaction-number {
      min-width: 0;
      color: var(--text-color);
      font-size: .8rem;
      font-weight: 750;
      overflow-wrap: anywhere;
    }

    .transaction-total {
      color: var(--primary-color);
      font-size: .85rem;
      font-weight: 800;
      white-space: nowrap;
    }

    .transaction-customer,
    .transaction-meta {
      grid-column: 1 / -1;
      min-width: 0;
      color: var(--text-secondary);
      font-size: .76rem;
      overflow-wrap: anywhere;
    }

    .transaction-meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 6px 10px;
      color: var(--text-muted);
    }
  }
</style>

<div class="sales-page-header">
  <div>
    <h1 class="sales-page-title">Sales overview</h1>
    <p class="sales-page-subtitle">Track today’s performance, spot busy weekdays, and see which products are selling.</p>
  </div>
  <div class="sales-refresh-note" role="status">
    <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
    <span>Updated <?= date('g:i:s A') ?> · refreshes every 30 seconds</span>
  </div>
</div>

<h2 class="sales-section-label">Today at a glance</h2>
<div class="stats-grid sales-kpi-grid">
  <div class="stat-card stat-red">
    <div class="stat-icon red"><i class="fa-solid fa-peso-sign"></i></div>
    <div class="stat-content">
      <div class="stat-label">Gross Paid Sales Today</div>
      <div class="stat-value"><?= peso($todaySales) ?></div>
      <div class="stat-sub">Order totals confirmed today, before refunds</div>
    </div>
  </div>
  <div class="stat-card stat-brown">
    <div class="stat-icon brown"><i class="fa-solid fa-receipt"></i></div>
    <div class="stat-content">
      <div class="stat-label">Payments Confirmed Today</div>
      <div class="stat-value"><?= $todayCount ?></div>
      <div class="stat-sub">Counted by payment confirmation date</div>
    </div>
  </div>
  <div class="stat-card <?= $pendingPaymentCount > 0 ? 'stat-gold' : '' ?>">
    <div class="stat-icon <?= $pendingPaymentCount > 0 ? 'gold' : 'brown' ?>"><i class="fa-solid fa-hourglass-half"></i></div>
    <div class="stat-content">
      <div class="stat-label">Payments Pending</div>
      <div class="stat-value"><?= $pendingPaymentCount ?></div>
      <div class="stat-sub">Awaiting payment confirmation</div>
    </div>
  </div>
  <div class="stat-card <?= $activePreorders > 0 ? 'stat-gold' : '' ?>">
    <div class="stat-icon <?= $activePreorders > 0 ? 'gold' : 'brown' ?>"><i class="fa-solid fa-clock"></i></div>
    <div class="stat-content">
      <div class="stat-label">Active Pre-orders</div>
      <div class="stat-value"><?= $activePreorders ?></div>
      <div class="stat-sub">Pending, preparing, or ready</div>
    </div>
  </div>
  <div class="stat-card <?= $pendingRefunds > 0 ? 'stat-red' : '' ?>">
    <div class="stat-icon <?= $pendingRefunds > 0 ? 'red' : 'brown' ?>"><i class="fa-solid fa-rotate-left"></i></div>
    <div class="stat-content">
      <div class="stat-label">Refunds to Complete</div>
      <div class="stat-value"><?= $pendingRefunds ?></div>
      <div class="stat-sub"><a href="<?= APP_URL ?>/admin/refunds.php" style="color:var(--primary-color);font-weight:600">Review refunds &rarr;</a></div>
    </div>
  </div>
</div>

<?php if ($todayCount === 0): ?>
  <div class="sales-zero-note" role="status">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <span><strong>No confirmed paid orders recorded today yet.</strong> There may still be orders awaiting payment confirmation. <a href="<?= APP_URL ?>/admin/orders.php">Review order records</a>.</span>
  </div>
<?php endif; ?>

<section class="sales-activity-card" aria-labelledby="salesActivityTitle">
  <div class="sales-activity-head">
    <div>
      <h2 class="sales-activity-title" id="salesActivityTitle">Sales activity by weekday</h2>
      <p class="sales-page-subtitle">Average gross paid order totals per calendar day · 28-day window</p>
    </div>
    <nav class="activity-window-nav" aria-label="Browse sales activity periods">
      <a class="activity-window-step" href="?period=<?= e($period) ?>&amp;offset=<?= $offset ?>&amp;activity_offset=<?= min($activityMaxOffset, $activityOffset + 1) ?>" aria-label="Previous 28-day period" aria-disabled="<?= $activityOffset >= $activityMaxOffset ? 'true' : 'false' ?>" <?= $activityOffset >= $activityMaxOffset ? 'tabindex="-1"' : '' ?>><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
      <span class="sales-activity-period"><?= e($activityLabel) ?></span>
      <a class="activity-window-step" href="?period=<?= e($period) ?>&amp;offset=<?= $offset ?>&amp;activity_offset=<?= max(0, $activityOffset - 1) ?>" aria-label="Next 28-day period" aria-disabled="<?= $activityOffset === 0 ? 'true' : 'false' ?>" <?= $activityOffset === 0 ? 'tabindex="-1"' : '' ?>><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
      <?php if ($activityOffset > 0): ?><a class="activity-current-link" href="?period=<?= e($period) ?>&amp;offset=<?= $offset ?>&amp;activity_offset=0">Current period</a><?php endif; ?>
    </nav>
  </div>
  <p class="sales-activity-description">Gross order totals are grouped by payment date, before any later refunds. Use the pattern to plan prep and staffing. Dates without confirmed payments count as ₱0; they may be closed days, which this page cannot identify.</p>
  <div class="sales-activity-summary">
    <?php if ($busiestWeekday && $daysWithOrders > 0): ?>
      <span><strong>Busiest:</strong> <?= e($busiestWeekday['name']) ?> · <?= peso($busiestWeekday['sales']) ?>/day</span>
      <span><strong>Slowest:</strong> <?= e($slowestWeekday['name']) ?> · <?= peso($slowestWeekday['sales']) ?>/day</span>
    <?php else: ?>
      <span><strong>No confirmed payments recorded</strong> in this 28-day period.</span>
    <?php endif; ?>
    <span><strong>Days with payments:</strong> <?= $daysWithOrders ?> of 28</span>
  </div>
  <div class="weekday-scroll-hint" aria-hidden="true">Swipe to view all weekdays <i class="fa-solid fa-arrow-right"></i></div>
  <div class="weekday-chart-scroll" tabindex="0" role="region" aria-label="Scroll to view all weekdays">
    <div class="weekday-chart">
      <?php foreach ($weekdayAverages as $weekdayIndex => $weekday):
        $barHeight = $maxWeekdaySales > 0 ? round(($weekday['sales'] / $maxWeekdaySales) * 100, 1) : 0;
      ?>
        <div class="weekday-column" role="group" aria-label="<?= e($weekday['name']) ?> average sales <?= e(peso($weekday['sales'])) ?> per day, <?= number_format($weekday['orders'], 1) ?> orders per day">
          <span class="weekday-sales"><?= peso($weekday['sales']) ?></span>
          <div class="weekday-track" aria-hidden="true">
            <div class="weekday-bar<?= $busiestWeekday && $weekday['name'] === $busiestWeekday['name'] && $daysWithOrders > 0 ? ' peak' : '' ?>" style="height:<?= $barHeight ?>%"></div>
          </div>
          <span class="weekday-name"><?= e(substr($weekday['name'], 0, 3)) ?></span>
          <span class="weekday-orders"><?= number_format($weekday['orders'], 1) ?> orders/day</span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<h2 class="sales-section-label">Explore sales</h2>
<div class="report-head">
  <div>
    <div class="report-title">Sales Report</div>
    <div class="report-sub">Gross order totals from confirmed payments, grouped by payment date. Completed refunds are listed separately by refund date.</div>
    <div class="period-navigator" aria-label="Choose report date range">
      <a class="period-step" href="?period=<?= e($period) ?>&amp;offset=<?= $offset + 1 ?>&amp;activity_offset=<?= $activityOffset ?>" aria-label="Previous <?= e($period) ?>" aria-disabled="<?= $offset >= $maxOffset ? 'true' : 'false' ?>" <?= $offset >= $maxOffset ? 'tabindex="-1"' : '' ?>>
        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
      </a>
      <span class="period-label"><?= e($periodLabel) ?></span>
      <a class="period-step" href="?period=<?= e($period) ?>&amp;offset=<?= max(0, $offset - 1) ?>&amp;activity_offset=<?= $activityOffset ?>" aria-label="Next <?= e($period) ?>" aria-disabled="<?= $offset <= 0 ? 'true' : 'false' ?>" <?= $offset <= 0 ? 'tabindex="-1"' : '' ?>>
        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
      </a>
      <?php if ($offset > 0): ?>
        <a href="?period=<?= e($period) ?>&amp;activity_offset=<?= $activityOffset ?>" class="period-current-link" aria-label="Return to the current period">Current period</a>
      <?php endif; ?>
    </div>
  </div>
  <nav class="tab-bar" aria-label="Sales report period">
    <?php foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'] as $p => $l): ?>
      <a href="?period=<?= $p ?>&amp;activity_offset=<?= $activityOffset ?>" class="tab-btn <?= $period === $p ? 'active' : '' ?>" <?= $period === $p ? 'aria-current="page"' : '' ?>><?= $l ?></a>
    <?php endforeach; ?>
  </nav>
</div>

<div class="report-grid">
  <div class="chart-card" style="margin-bottom:0">
    <div class="mini-stats">
      <div class="mini-stat">
        <div class="mini-stat-label">Gross Paid Sales</div>
        <div class="mini-stat-value"><?= peso($periodTotal) ?></div>
        <div class="mini-stat-context"><?php if ($salesChangePercent === null): ?>No prior gross receipts to compare<?php else: ?><?= $salesChangePercent >= 0 ? '↑' : '↓' ?> <?= number_format(abs($salesChangePercent), 1) ?>% vs previous <?= e($periodName) ?><?php endif; ?></div>
      </div>
      <div class="mini-stat">
        <div class="mini-stat-label">Orders Paid</div>
        <div class="mini-stat-value"><?= $periodCount ?></div>
        <div class="mini-stat-context"><?php if ($ordersChangePercent === null): ?>No prior orders paid to compare<?php else: ?><?= $ordersChangePercent >= 0 ? '↑' : '↓' ?> <?= number_format(abs($ordersChangePercent), 1) ?>% vs previous <?= e($periodName) ?><?php endif; ?></div>
      </div>
      <div class="mini-stat">
        <div class="mini-stat-label">Avg. Paid Order</div>
        <div class="mini-stat-value"><?= peso($periodAvg) ?></div>
        <div class="mini-stat-context">Gross paid sales per paid order</div>
      </div>
      <div class="mini-stat">
        <div class="mini-stat-label">Refunds Completed</div>
        <div class="mini-stat-value"><?= peso($periodRefunds) ?></div>
        <div class="mini-stat-context">Refunds recorded during this period</div>
      </div>
      <div class="mini-stat">
        <div class="mini-stat-label">Net After Refunds</div>
        <div class="mini-stat-value"><?= peso($periodNet) ?></div>
        <div class="mini-stat-context">Period cash movement; a refund may relate to an earlier sale</div>
      </div>
    </div>
    <div class="sales-chart-note">Bars show gross paid order totals by payment date. Completed refunds are grouped by refund date and shown separately; pending payments are excluded.</div>
    <div class="sales-chart-wrap"><canvas id="reportChart" aria-label="Paid sales by <?= e($period === 'daily' ? 'hour' : ($period === 'weekly' || $period === 'monthly' ? 'day' : 'month')) ?> for <?= e($periodLabel) ?>" role="img"></canvas></div>
  </div>

  <div class="chart-card" style="margin-bottom:0">
    <div style="font-weight:700;margin-bottom:4px">Best Sellers</div>
    <div class="report-sub" style="margin-bottom:12px">Ranked by quantity on paid orders &middot; <?= e($periodLabel) ?></div>
    <?php if (empty($bestSellers)): ?>
      <p style="color:var(--text-muted);font-size:13.5px;padding:20px 0;text-align:center">No items on paid orders in this period yet.</p>
      <?php else: foreach ($bestSellers as $i => $bs): ?>
        <div class="best-seller-row">
          <div class="best-seller-rank"><?= $i + 1 ?></div>
          <div>
            <div class="best-seller-name"><?= e($bs['name']) ?></div>
            <div class="best-seller-meta"><?= (int) $bs['qty_sold'] ?> sold · item subtotal <?= peso($bs['revenue']) ?></div>
          </div>
        </div>
    <?php endforeach;
    endif; ?>
  </div>
</div>

<section class="sales-mix-grid" aria-label="Sales mix for <?= e($periodLabel) ?>">
  <article class="sales-mix-card">
    <h3 class="sales-mix-title">Paid sales by payment method</h3>
    <p class="sales-mix-subtitle">Share of gross paid order totals · <?= e($periodLabel) ?></p>
    <?php if ($paymentMix): ?><div class="sales-mix-chart"><canvas id="paymentMixChart" role="img" aria-label="Paid sales breakdown by payment method"></canvas></div><?php else: ?><p class="sales-chart-note">No confirmed paid sales in this period yet.</p><?php endif; ?>
    <p class="sales-mix-interpretation"><?= $paymentMixSummary ?></p>
    <ul class="sales-mix-list"><?php $paymentMixTotal = array_sum(array_map(static fn($r) => (float) $r['amount'], $paymentMix));
                                foreach ($paymentMix as $mix): ?><li><span><?= e($mix['label']) ?> · <?= (int) $mix['order_count'] ?> orders</span><strong><?= peso($mix['amount']) ?> · <?= $paymentMixTotal > 0 ? (int) round(((float) $mix['amount'] / $paymentMixTotal) * 100) : 0 ?>%</strong></li><?php endforeach; ?></ul>
  </article>
  <article class="sales-mix-card">
    <h3 class="sales-mix-title">Paid sales by order type</h3>
    <p class="sales-mix-subtitle">Share of gross paid order totals · <?= e($periodLabel) ?></p>
    <?php if ($orderTypeMix): ?><div class="sales-mix-chart"><canvas id="orderTypeMixChart" role="img" aria-label="Paid sales breakdown by order type"></canvas></div><?php else: ?><p class="sales-chart-note">No confirmed paid sales in this period yet.</p><?php endif; ?>
    <p class="sales-mix-interpretation"><?= $orderTypeMixSummary ?></p>
    <ul class="sales-mix-list"><?php $orderTypeMixTotal = array_sum(array_map(static fn($r) => (float) $r['amount'], $orderTypeMix));
                                foreach ($orderTypeMix as $mix): ?><li><span><?= e(ucfirst(str_replace('-', ' ', $mix['label']))) ?> · <?= (int) $mix['order_count'] ?> orders</span><strong><?= peso($mix['amount']) ?> · <?= $orderTypeMixTotal > 0 ? (int) round(((float) $mix['amount'] / $orderTypeMixTotal) * 100) : 0 ?>%</strong></li><?php endforeach; ?></ul>
  </article>
  <article class="sales-mix-card">
    <h3 class="sales-mix-title">Items sold by category</h3>
    <p class="sales-mix-subtitle">Share of units in paid orders · <?= e($periodLabel) ?></p>
    <?php if ($categoryMix): ?><div class="sales-mix-chart"><canvas id="categoryMixChart" role="img" aria-label="Units sold breakdown by product category"></canvas></div><?php else: ?><p class="sales-chart-note">No items from paid orders in this period yet.</p><?php endif; ?>
    <p class="sales-mix-interpretation"><?= $categoryMixSummary ?></p>
    <ul class="sales-mix-list"><?php $categoryMixTotal = array_sum(array_map(static fn($r) => (int) $r['units'], $categoryMix));
                                foreach ($categoryMix as $mix): ?><li><span><?= e($mix['label']) ?></span><strong><?= (int) $mix['units'] ?> units · <?= $categoryMixTotal > 0 ? (int) round(((int) $mix['units'] / $categoryMixTotal) * 100) : 0 ?>%</strong></li><?php endforeach; ?></ul>
  </article>
</section>

<div class="chart-card">
  <div style="font-weight:700;margin-bottom:4px">Paid sales over the last 7 days</div>
  <div class="sales-chart-note">Gross paid order totals by payment date, before completed refunds. Days without confirmed payments appear as ₱0.</div>
  <div class="sales-chart-wrap compact"><canvas id="revenueChart" aria-label="Paid sales totals for the last seven days" role="img"></canvas></div>
</div>

<div class="tx-card">
  <div class="tx-card-head">
    <div>
      <div style="font-weight:700">Recent Orders</div>
      <div class="report-sub">The 10 most recently placed orders, including payment status</div>
    </div>
    <a href="<?= APP_URL ?>/admin/orders.php" class="btn btn-outline btn-sm">
      <i class="fa-solid fa-list-check"></i> View All Orders
    </a>
  </div>
  <div class="transactions-desktop" style="overflow-x:auto">
    <table class="data-table">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Customer</th>
          <th>Type</th>
          <th>Payment method &amp; status</th>
          <th>Status</th>
          <th>Total</th>
          <th>Placed / paid</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentOrders)): ?>
          <tr>
            <td colspan="7" style="text-align:center;padding:26px;color:var(--text-muted)">No orders yet.</td>
          </tr>
          <?php else: foreach ($recentOrders as $o): ?>
            <tr>
              <td><code><?= e($o['order_number']) ?></code></td>
              <td><?= e($o['customer']) ?></td>
              <td><?= e(ucfirst(str_replace('-', ' ', $o['order_type']))) ?></td>
              <td><?= e($o['payment_method'] ?? '—') ?><br><span class="payment-status-tag <?= e($o['payment_status'] ?? 'pending') ?>"><?= e($o['payment_status'] ?? 'unavailable') ?></span></td>
              <td><span class="badge badge-<?= e($o['status']) ?>"><?= e(ucfirst($o['status'])) ?></span></td>
              <td><?= peso($o['total_amount']) ?></td>
              <td><small>Placed <?= date('M j, g:i A', strtotime($o['created_at'])) ?><?php if (!empty($o['paid_at'])): ?><br>Paid <?= date('M j, g:i A', strtotime($o['paid_at'])) ?><?php endif; ?></small></td>
            </tr>
        <?php endforeach;
        endif; ?>
      </tbody>
    </table>
  </div>
  <div class="transactions-mobile">
    <?php if (empty($recentOrders)): ?>
      <div class="transaction-card" style="display:block;text-align:center;color:var(--text-muted)">No orders yet.</div>
      <?php else: foreach ($recentOrders as $o): ?>
        <article class="transaction-card">
          <div class="transaction-number"><code><?= e($o['order_number']) ?></code></div>
          <div class="transaction-total"><?= peso($o['total_amount']) ?></div>
          <div class="transaction-customer"><?= e($o['customer']) ?></div>
          <div class="transaction-meta">
            <span><?= e(ucfirst(str_replace('-', ' ', $o['order_type']))) ?></span>
            <span aria-hidden="true">·</span>
            <span><?= e($o['payment_method'] ?? '—') ?> · <?= e($o['payment_status'] ?? 'unavailable') ?></span>
            <span class="badge badge-<?= e($o['status']) ?>"><?= e(ucfirst($o['status'])) ?></span>
            <time datetime="<?= e(date(DATE_ATOM, strtotime($o['created_at']))) ?>">Placed <?= e(date('M j, g:i A', strtotime($o['created_at']))) ?></time>
            <?php if (!empty($o['paid_at'])): ?><time datetime="<?= e(date(DATE_ATOM, strtotime($o['paid_at']))) ?>">Paid <?= e(date('M j, g:i A', strtotime($o['paid_at']))) ?></time><?php endif; ?>
          </div>
        </article>
    <?php endforeach;
    endif; ?>
  </div>
</div>

<script>
  // Read the real brand color from CSS so the chart always matches the
  // current theme instead of a hardcoded value that can drift from it
  // (this one had — the site's --primary-color is a red, #c0392b, but
  // this chart was still drawing a leftover brown from an earlier palette).
  const brand = getComputedStyle(document.documentElement).getPropertyValue('--primary-color').trim() || '#c0392b';
  const brandSubtle = getComputedStyle(document.documentElement).getPropertyValue('--primary-subtle').trim() || 'rgba(192, 57, 43, 0.08)';

  new Chart(document.getElementById('reportChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($reportChartLabels) ?>,
      datasets: [{
        label: 'Paid Sales',
        data: <?= json_encode($reportChartData) ?>,
        backgroundColor: brand,
        borderRadius: 4,
        maxBarThickness: 36,
      }],
    },
    options: {
      plugins: {
        legend: {
          display: true,
          position: 'top',
          align: 'end'
        },
        tooltip: {
          callbacks: {
            label: context => ` ${new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(context.parsed.y)}`
          }
        }
      },
      scales: {
        x: {
          title: {
            display: true,
            text: <?= json_encode($period === 'daily' ? 'Hour of day' : ($period === 'weekly' || $period === 'monthly' ? 'Day' : 'Month')) ?>
          }
        },
        y: {
          beginAtZero: true,
          title: {
            display: true,
            text: 'Paid sales (PHP)'
          },
          ticks: {
            callback: value => new Intl.NumberFormat('en-PH', {
              notation: 'compact',
              maximumFractionDigits: 1
            }).format(value)
          }
        }
      },
      maintainAspectRatio: false,
    },
  });

  new Chart(document.getElementById('revenueChart'), {
    type: 'line',
    data: {
      labels: <?= json_encode($chartLabels) ?>,
      datasets: [{
        label: 'Paid Sales',
        data: <?= json_encode($chartData) ?>,
        borderColor: brand,
        backgroundColor: brandSubtle,
        tension: 0.35,
        fill: true,
      }],
    },
    options: {
      plugins: {
        legend: {
          display: true,
          position: 'top',
          align: 'end'
        },
        tooltip: {
          callbacks: {
            label: context => ` ${new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(context.parsed.y)}`
          }
        }
      },
      scales: {
        x: {
          title: {
            display: true,
            text: 'Day'
          }
        },
        y: {
          beginAtZero: true,
          title: {
            display: true,
            text: 'Paid sales (PHP)'
          },
          ticks: {
            callback: value => new Intl.NumberFormat('en-PH', {
              notation: 'compact',
              maximumFractionDigits: 1
            }).format(value)
          }
        }
      },
      maintainAspectRatio: false,
    },
  });

  const mixPalette = [brand, '#d29a32', '#4f7d63', '#6d73ad', '#bf7048', '#4b91a1', '#96719b', '#8b9c47'];
  const renderMixChart = (canvasId, labels, values, unit) => {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !values.length) return;
    const total = values.reduce((sum, value) => sum + Number(value), 0);
    new Chart(canvas, {
      type: 'doughnut',
      data: {
        labels,
        datasets: [{
          data: values,
          backgroundColor: labels.map((_, index) => mixPalette[index % mixPalette.length]),
          borderColor: getComputedStyle(document.documentElement).getPropertyValue('--surface-color').trim() || '#fff',
          borderWidth: 2,
          hoverOffset: 5,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '56%',
        plugins: {
          legend: {
            position: 'bottom',
            labels: {
              boxWidth: 10,
              padding: 12,
              font: {
                size: 10
              }
            }
          },
          tooltip: {
            callbacks: {
              label: context => {
                const value = Number(context.parsed || 0);
                const share = total > 0 ? (value / total * 100).toFixed(1) : '0.0';
                const formatted = unit === 'PHP' ?
                  new Intl.NumberFormat('en-PH', {
                    style: 'currency',
                    currency: 'PHP'
                  }).format(value) :
                  `${new Intl.NumberFormat('en-PH').format(value)} units`;
                return ` ${context.label}: ${formatted} (${share}%)`;
              },
            },
          },
        },
      },
    });
  };

  renderMixChart(
    'paymentMixChart',
    <?= json_encode(array_column($paymentMix, 'label'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    <?= json_encode(array_map(static fn($row) => (float) $row['amount'], $paymentMix)) ?>,
    'PHP'
  );
  renderMixChart(
    'orderTypeMixChart',
    <?= json_encode(array_map(static fn($row) => ucfirst(str_replace('-', ' ', $row['label'])), $orderTypeMix), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    <?= json_encode(array_map(static fn($row) => (float) $row['amount'], $orderTypeMix)) ?>,
    'PHP'
  );
  renderMixChart(
    'categoryMixChart',
    <?= json_encode(array_column($categoryMix, 'label'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    <?= json_encode(array_map(static fn($row) => (int) $row['units'], $categoryMix)) ?>,
    'units'
  );
</script>
<script>
  (() => {
    const refreshDelay = 30000;
    const scrollKey = `admin-sales-scroll:${location.pathname}${location.search}`;

    // Keep the admin at the same part of the report after an automatic refresh.
    try {
      const savedScrollY = sessionStorage.getItem(scrollKey);
      if (savedScrollY !== null) {
        sessionStorage.removeItem(scrollKey);
        requestAnimationFrame(() => window.scrollTo(0, Number(savedScrollY) || 0));
      }
    } catch (_) {
      // Storage can be unavailable in restricted browser contexts; refresh still works.
    }

    const scheduleRefresh = () => window.setTimeout(() => {
      if (document.visibilityState !== 'visible') {
        scheduleRefresh();
        return;
      }

      try {
        sessionStorage.setItem(scrollKey, String(window.scrollY));
      } catch (_) {
        // Do not block the data refresh if storage is unavailable.
      }
      window.location.reload();
    }, refreshDelay);

    scheduleRefresh();
  })();
</script>
<?php layoutFooter(); ?>