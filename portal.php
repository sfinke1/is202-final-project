<?php
/**
 * portal.php: the customer's own account page.
 *
 * Every query filters on the customer_id stored in the SESSION at login,
 * never on a value from the URL or form, so a customer can only ever see
 * and pay toward their own account.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

$user       = requireRole('customer');
$customerId = (int) $user['customer_id'];
$pdo        = db();
$payError   = '';
$amountIn   = '';

// ---- "Pay now" (FAKE: no card details, nothing is charged) -----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $amountIn = param($_POST, 'amount');

    // Positive number with at most 2 decimals. Rejects 0, negatives and text.
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $amountIn) || (float) $amountIn <= 0) {
        $payError = 'Enter an amount greater than $0.00 (for example 25 or 25.50).';
    } elseif ((float) $amountIn > 10000) {
        $payError = 'Payments are limited to $10,000.00 in this demo.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO payment (customer_id, amount, paid_at) VALUES (?, ?, NOW())');
        $stmt->execute([$customerId, $amountIn]);
        flash('Thank you! Your payment of ' . money($amountIn) . ' was recorded.');
        redirect('portal.php');   // Post/Redirect/Get: refreshing won't pay twice
    }
}

// ---- CALCULATED BALANCE -----------------------------------------------------
// The balance is never stored. It's always worked out from the source data:
//   balance = SUM(price of COMPLETED lessons) - SUM(payments)
// so it can never drift out of sync with the lessons and payments.
$stmt = $pdo->prepare(
    "SELECT
        (SELECT COALESCE(SUM(price), 0)  FROM lesson  WHERE customer_id = :c1 AND status = 'completed') AS charged,
        (SELECT COALESCE(SUM(amount), 0) FROM payment WHERE customer_id = :c2)                          AS paid"
);
$stmt->execute(['c1' => $customerId, 'c2' => $customerId]);
$totals  = $stmt->fetch();
$balance = round((float) $totals['charged'] - (float) $totals['paid'], 2);

// ---- Upcoming scheduled lessons ----------------------------------------------
$stmt = $pdo->prepare(
    "SELECT l.start_time, l.duration_min, l.price, ins.name AS instrument, t.name AS instructor
     FROM lesson l
     JOIN instrument ins ON ins.id = l.instrument_id
     JOIN instructor t   ON t.id = l.instructor_id
     WHERE l.customer_id = ? AND l.status = 'scheduled' AND l.start_time >= NOW()
     ORDER BY l.start_time"
);
$stmt->execute([$customerId]);
$upcoming = $stmt->fetchAll();

// ---- Payment history ---------------------------------------------------------
$stmt = $pdo->prepare('SELECT amount, paid_at FROM payment WHERE customer_id = ? ORDER BY paid_at DESC');
$stmt->execute([$customerId]);
$payments = $stmt->fetchAll();

$pageTitle = 'My account';
require __DIR__ . '/includes/header.php';
?>
<h1>Welcome, <?= e($user['display_name']) ?></h1>

<div class="two-col">
    <section class="card balance-card <?= $balance > 0 ? 'due' : 'clear' ?>">
        <h2>Account balance</h2>
        <?php if ($balance > 0): ?>
            <p class="big"><?= e(money($balance)) ?></p><p>due</p>
        <?php elseif ($balance < 0): ?>
            <p class="big"><?= e(money(-$balance)) ?></p><p>credit on your account</p>
        <?php else: ?>
            <p class="big">$0.00</p><p>You're all paid up.</p>
        <?php endif; ?>
        <p class="muted small">
            Completed lessons <?= e(money($totals['charged'])) ?> − payments <?= e(money($totals['paid'])) ?>
        </p>
    </section>

    <section class="card">
        <h2>Make a payment</h2>
        <?php if ($payError): ?><div class="flash flash-error"><?= e($payError) ?></div><?php endif; ?>
        <form method="post" action="portal.php">
            <?= csrfField() ?>
            <label>Amount ($)
                <input type="number" name="amount" min="0.01" max="10000" step="0.01"
                       value="<?= e($amountIn !== '' ? $amountIn : ($balance > 0 ? number_format($balance, 2, '.', '') : '')) ?>" required>
            </label>
            <button class="btn btn-primary" type="submit">Pay now</button>
            <p class="muted small">Demo only: no card is charged and no card details are collected.</p>
        </form>
    </section>
</div>

<section class="card">
    <h2>Upcoming lessons</h2>
    <?php if (!$upcoming): ?>
        <p class="muted">No upcoming lessons. Call the front desk to book one.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>Date / time</th><th>Instrument</th><th>Instructor</th><th>Length</th><th class="num">Price</th></tr></thead>
        <tbody>
        <?php foreach ($upcoming as $l): ?>
            <tr>
                <td><?= e(fmtDateTime($l['start_time'])) ?></td>
                <td><?= e($l['instrument']) ?></td>
                <td><?= e($l['instructor']) ?></td>
                <td><?= e($l['duration_min']) ?> min</td>
                <td class="num"><?= e(money($l['price'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Payment history</h2>
    <?php if (!$payments): ?>
        <p class="muted">No payments yet.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>Date</th><th class="num">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
            <tr><td><?= e(fmtDateTime($p['paid_at'])) ?></td><td class="num"><?= e(money($p['amount'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
