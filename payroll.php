<?php
/**
 * payroll.php: what each instructor is owed for a date range (staff only).
 *
 * Instructor pay is NOT stored anywhere. It is calculated on demand from
 * completed lessons: hours taught × the instructor's hourly_rate.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

requireRole('staff');

// Default range: the last 30 days, including today.
$start = validDate(param($_GET, 'start')) ?? date('Y-m-d', strtotime('-30 days'));
$end   = validDate(param($_GET, 'end'))   ?? date('Y-m-d');
$error = '';
if ($start > $end) {
    $error = 'The start date must be on or before the end date.';
}

$rows = [];
if (!$error) {
    // ONE GROUP BY query gives one row per instructor.
    // LEFT JOIN keeps instructors with zero lessons (they show 0 hours, $0.00).
    // The date and status conditions sit in the ON clause, not WHERE, for that reason.
    $stmt = db()->prepare(
        "SELECT i.id, i.name, i.hourly_rate,
                COUNT(l.id)                                            AS lesson_count,
                COALESCE(SUM(l.duration_min), 0) / 60                  AS total_hours,
                ROUND(COALESCE(SUM(l.duration_min), 0) / 60 * i.hourly_rate, 2) AS amount_owed
         FROM instructor i
         LEFT JOIN lesson l
                ON l.instructor_id = i.id
               AND l.status = 'completed'
               AND l.start_time >= :start
               AND l.start_time <  DATE_ADD(:end, INTERVAL 1 DAY)
         GROUP BY i.id, i.name, i.hourly_rate
         ORDER BY i.name"
    );
    $stmt->execute(['start' => $start, 'end' => $end]);
    $rows = $stmt->fetchAll();
}

// Grand totals (summed in PHP from the rows above).
$totalLessons = array_sum(array_column($rows, 'lesson_count'));
$totalHours   = array_sum(array_column($rows, 'total_hours'));
$totalOwed    = array_sum(array_column($rows, 'amount_owed'));

$pageTitle = 'Payroll';
require __DIR__ . '/includes/header.php';
?>
<h1>Instructor payroll</h1>

<form class="filters card" method="get" action="payroll.php">
    <label>Start date <input type="date" name="start" value="<?= e($start) ?>" required></label>
    <label>End date <input type="date" name="end" value="<?= e($end) ?>" required></label>
    <button class="btn" type="submit">Calculate</button>
</form>

<?php if ($error): ?>
    <div class="flash flash-error"><?= e($error) ?></div>
<?php else: ?>
<section class="card">
    <h2>Completed lessons, <?= e(fmtDate($start)) ?> to <?= e(fmtDate($end)) ?></h2>
    <table>
        <thead>
            <tr><th>Instructor</th><th class="num">Lessons</th><th class="num">Hours</th>
                <th class="num">Hourly rate</th><th class="num">Amount owed</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= e($r['name']) ?></td>
                <td class="num"><?= e($r['lesson_count']) ?></td>
                <td class="num"><?= e(number_format((float) $r['total_hours'], 2)) ?></td>
                <td class="num"><?= e(money($r['hourly_rate'])) ?></td>
                <td class="num"><?= e(money($r['amount_owed'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <th>Grand total</th>
                <th class="num"><?= e($totalLessons) ?></th>
                <th class="num"><?= e(number_format((float) $totalHours, 2)) ?></th>
                <th></th>
                <th class="num"><?= e(money($totalOwed)) ?></th>
            </tr>
        </tfoot>
    </table>
    <p class="muted">Only lessons with status "completed" are paid. Scheduled and cancelled lessons are not counted.</p>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
