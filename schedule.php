<?php
/**
 * schedule.php: lesson schedule.
 *   Staff:       see every lesson, filter, create/edit lessons, mark completed or cancel.
 *   Instructors: read-only list of their own lessons.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

$user    = requireRole('staff', 'instructor');
$isStaff = $user['role'] === 'staff';
$pdo     = db();

// ---- Filters (from the query string) ----------------------------------------
$filterFrom = validDate(param($_GET, 'from')) ?? date('Y-m-d');   // default: today onwards
$filterTo   = validDate(param($_GET, 'to'));                     // optional end date
// Instructors are always locked to their own lessons; staff may pick one.
$filterInstructor = $isStaff ? (int) param($_GET, 'instructor') : (int) $user['instructor_id'];

// Query string to keep the current filters when a form posts back to this page.
$filterQs = http_build_query(array_filter([
    'from'       => $filterFrom,
    'to'         => $filterTo,
    'instructor' => $isStaff && $filterInstructor ? $filterInstructor : null,
]));
$selfUrl = 'schedule.php' . ($filterQs ? '?' . $filterQs : '');

// Empty "new lesson" form.
$form = [
    'id' => 0, 'customer_id' => 0, 'instrument_id' => 0, 'instructor_id' => 0, 'material_id' => 0,
    'start_time' => '', 'duration_min' => 60, 'price' => '',
];
$formErrors = [];

// =============================================================================
// POST actions (staff only)
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isStaff) {
        http_response_code(403);
        exit('Instructors have read-only access to the schedule.');
    }
    checkCsrf();
    $action   = param($_POST, 'action');
    $lessonId = (int) param($_POST, 'id');

    // ---- Mark completed --------------------------------------------------
    if ($action === 'complete') {
        // Only a scheduled lesson that has already started can be completed.
        $stmt = $pdo->prepare(
            "UPDATE lesson SET status = 'completed'
             WHERE id = ? AND status = 'scheduled' AND start_time <= NOW()"
        );
        $stmt->execute([$lessonId]);
        $stmt->rowCount()
            ? flash("Lesson #$lessonId marked completed. It now counts toward the customer's balance and instructor pay.")
            : flash('Only scheduled lessons that have already started can be marked completed.', 'error');
        redirect($selfUrl);
    }

    // ---- Cancel ----------------------------------------------------------
    if ($action === 'cancel') {
        $stmt = $pdo->prepare("UPDATE lesson SET status = 'cancelled' WHERE id = ? AND status = 'scheduled'");
        $stmt->execute([$lessonId]);
        $stmt->rowCount()
            ? flash("Lesson #$lessonId cancelled.")
            : flash('Only scheduled lessons can be cancelled.', 'error');
        redirect($selfUrl);
    }

    // ---- Create or update a lesson ---------------------------------------
    if ($action === 'save') {
        $form = [
            'id'            => $lessonId,
            'customer_id'   => (int) param($_POST, 'customer_id'),
            'instrument_id' => (int) param($_POST, 'instrument_id'),
            'instructor_id' => (int) param($_POST, 'instructor_id'),
            'material_id'   => (int) param($_POST, 'material_id'),
            'start_time'    => param($_POST, 'start_time'),
            'duration_min'  => (int) param($_POST, 'duration_min'),
            'price'         => param($_POST, 'price'),
        ];

        // Validate each field. The JS dropdown filtering is only a convenience;
        // the server re-checks everything because a browser can send anything.
        $check = function (string $sql, array $args) use ($pdo): bool {
            $s = $pdo->prepare($sql);
            $s->execute($args);
            return $s->fetchColumn() !== false;   // true if a row was found
        };

        if (!$check('SELECT 1 FROM customer WHERE id = ?', [$form['customer_id']])) {
            $formErrors[] = 'Choose a customer.';
        }
        if (!$check('SELECT 1 FROM instrument WHERE id = ?', [$form['instrument_id']])) {
            $formErrors[] = 'Choose an instrument.';
        } elseif (!$check(
            // JUNCTION TABLE lookup: does this instructor teach this instrument?
            'SELECT 1 FROM instructor_instrument WHERE instructor_id = ? AND instrument_id = ?',
            [$form['instructor_id'], $form['instrument_id']]
        )) {
            $formErrors[] = 'Choose an instructor who teaches the selected instrument.';
        }
        if ($form['material_id'] && !$check(
            'SELECT 1 FROM teaching_material WHERE id = ? AND instrument_id = ?',
            [$form['material_id'], $form['instrument_id']]
        )) {
            $formErrors[] = 'The selected material is not for this instrument.';
        }

        // <input type="datetime-local"> sends "2026-12-05T15:30".
        $start = DateTime::createFromFormat('!Y-m-d\TH:i', $form['start_time'])
              ?: DateTime::createFromFormat('!Y-m-d\TH:i:s', $form['start_time']);
        if (!$start) {
            $formErrors[] = 'Enter a valid date and time.';
        }
        if ($form['duration_min'] < 15 || $form['duration_min'] > 240) {
            $formErrors[] = 'Duration must be between 15 and 240 minutes.';
        }
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $form['price']) || (float) $form['price'] > 10000) {
            $formErrors[] = 'Price must be a number from 0 to 10000 with at most 2 decimals.';
        }

        if (!$formErrors) {
            $startSql = $start->format('Y-m-d H:i:s');
            $endSql   = (clone $start)->modify('+' . $form['duration_min'] . ' minutes')->format('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                // Lock this instructor's row so two staff members can't double-book
                // the same instructor at the same moment.
                $pdo->prepare('SELECT id FROM instructor WHERE id = ? FOR UPDATE')->execute([$form['instructor_id']]);

                // OVERLAP CHECK: two time ranges overlap when
                //   existing.start < new.end  AND  existing.end > new.start
                // Only scheduled lessons count; the lesson being edited is ignored.
                $overlap = $pdo->prepare(
                    "SELECT l.start_time, l.duration_min, c.name AS customer, t.name AS instructor
                     FROM lesson l
                     JOIN customer c   ON c.id = l.customer_id
                     JOIN instructor t ON t.id = l.instructor_id
                     WHERE l.instructor_id = :instructor
                       AND l.status = 'scheduled'
                       AND l.id <> :id
                       AND l.start_time < :new_end
                       AND DATE_ADD(l.start_time, INTERVAL l.duration_min MINUTE) > :new_start
                     LIMIT 1"
                );
                $overlap->execute([
                    'instructor' => $form['instructor_id'],
                    'id'         => $form['id'],
                    'new_end'    => $endSql,
                    'new_start'  => $startSql,
                ]);
                $clash = $overlap->fetch();

                if ($clash) {
                    $pdo->rollBack();
                    $clashEnd = date('g:i A', strtotime($clash['start_time']) + 60 * (int) $clash['duration_min']);
                    $formErrors[] = "{$clash['instructor']} already has a lesson with {$clash['customer']} on "
                        . fmtDateTime($clash['start_time']) . "–$clashEnd. Pick another time or instructor.";
                } else {
                    $values = [
                        'customer'   => $form['customer_id'],
                        'instructor' => $form['instructor_id'],
                        'instrument' => $form['instrument_id'],
                        'material'   => $form['material_id'] ?: null,   // 0 means "no material", stored as NULL
                        'start'      => $startSql,
                        'duration'   => $form['duration_min'],
                        'price'      => $form['price'],
                    ];
                    if ($form['id']) {
                        $stmt = $pdo->prepare(
                            "UPDATE lesson SET customer_id = :customer, instructor_id = :instructor,
                                    instrument_id = :instrument, material_id = :material,
                                    start_time = :start, duration_min = :duration, price = :price
                             WHERE id = :id AND status = 'scheduled'"
                        );
                        $stmt->execute($values + ['id' => $form['id']]);
                        $message = "Lesson #{$form['id']} updated.";
                    } else {
                        $stmt = $pdo->prepare(
                            "INSERT INTO lesson (customer_id, instructor_id, instrument_id, material_id,
                                                 start_time, duration_min, price, status)
                             VALUES (:customer, :instructor, :instrument, :material,
                                     :start, :duration, :price, 'scheduled')"
                        );
                        $stmt->execute($values);
                        $message = 'Lesson #' . $pdo->lastInsertId() . ' scheduled for ' . fmtDateTime($startSql) . '.';
                    }
                    $pdo->commit();
                    flash($message);
                    redirect($selfUrl);
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $ex;
            }
        }
    }
}

// ---- "Edit" link: load a scheduled lesson into the form ---------------------
if ($isStaff && $_SERVER['REQUEST_METHOD'] === 'GET' && ($editId = (int) param($_GET, 'edit'))) {
    $stmt = $pdo->prepare("SELECT * FROM lesson WHERE id = ? AND status = 'scheduled'");
    $stmt->execute([$editId]);
    if ($row = $stmt->fetch()) {
        $form = [
            'id'            => (int) $row['id'],
            'customer_id'   => (int) $row['customer_id'],
            'instrument_id' => (int) $row['instrument_id'],
            'instructor_id' => (int) $row['instructor_id'],
            'material_id'   => (int) $row['material_id'],
            'start_time'    => date('Y-m-d\TH:i', strtotime($row['start_time'])),
            'duration_min'  => (int) $row['duration_min'],
            'price'         => $row['price'],
        ];
    } else {
        flash('Only scheduled lessons can be edited.', 'error');
    }
}

// =============================================================================
// Data for the page
// =============================================================================
$lessonSelect = "
    SELECT l.id, l.start_time, l.duration_min, l.price, l.status,
           c.name AS customer, ins.name AS instrument, t.name AS instructor, m.title AS material
    FROM lesson l
    JOIN customer c        ON c.id = l.customer_id
    JOIN instrument ins    ON ins.id = l.instrument_id
    JOIN instructor t      ON t.id = l.instructor_id
    LEFT JOIN teaching_material m ON m.id = l.material_id";

// Build the WHERE clause from the filters, always with placeholders.
$where  = ['l.start_time >= :from'];
$params = ['from' => $filterFrom . ' 00:00:00'];
if ($filterTo) {
    $where[]      = 'l.start_time < DATE_ADD(:to, INTERVAL 1 DAY)';   // "to" date is inclusive
    $params['to'] = $filterTo;
}
if ($filterInstructor) {
    $where[]              = 'l.instructor_id = :instructor';
    $params['instructor'] = $filterInstructor;
}
$stmt = $pdo->prepare($lessonSelect . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY l.start_time');
$stmt->execute($params);
$lessons = $stmt->fetchAll();

// Staff also see past lessons that were never marked completed or cancelled.
$overdue = [];
if ($isStaff) {
    $stmt = $pdo->prepare($lessonSelect . " WHERE l.status = 'scheduled' AND l.start_time < :from ORDER BY l.start_time");
    $stmt->execute(['from' => $filterFrom . ' 00:00:00']);
    $overdue = $stmt->fetchAll();
}

$instructors = $pdo->query('SELECT id, name FROM instructor ORDER BY name')->fetchAll();

if ($isStaff) {
    $customers   = $pdo->query('SELECT id, name FROM customer ORDER BY name')->fetchAll();
    $instruments = $pdo->query('SELECT id, name FROM instrument ORDER BY name')->fetchAll();
    // Rows of the JUNCTION TABLE, sent to the browser as JSON for the dropdown filter.
    $pairs     = $pdo->query('SELECT instructor_id, instrument_id FROM instructor_instrument')->fetchAll();
    $materials = $pdo->query('SELECT id, title, instrument_id, skill_level FROM teaching_material ORDER BY title')->fetchAll();
}

/** Print table rows for a list of lessons. */
function lessonRows(array $rows, bool $isStaff, string $selfUrl): void
{
    foreach ($rows as $l) {
        $started = strtotime($l['start_time']) <= time();
        ?>
        <tr class="status-<?= e($l['status']) ?>">
            <td><?= e(fmtDateTime($l['start_time'])) ?><br><small><?= e($l['duration_min']) ?> min</small></td>
            <td><?= e($l['customer']) ?></td>
            <td><?= e($l['instrument']) ?></td>
            <td><?= e($l['instructor']) ?></td>
            <td><?= $l['material'] !== null ? e($l['material']) : '<span class="muted">None</span>' ?></td>
            <td class="num"><?= e(money($l['price'])) ?></td>
            <td><span class="pill pill-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td>
            <?php if ($isStaff): ?>
            <td class="actions">
                <?php if ($l['status'] === 'scheduled'): ?>
                    <a class="btn btn-small" href="<?= e($selfUrl . (str_contains($selfUrl, '?') ? '&' : '?') . 'edit=' . $l['id']) ?>#lesson-form">Edit</a>
                    <?php if ($started): ?>
                    <form method="post" action="<?= e($selfUrl) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="complete">
                        <input type="hidden" name="id" value="<?= e($l['id']) ?>">
                        <button class="btn btn-small btn-ok" type="submit">Complete</button>
                    </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e($selfUrl) ?>" onsubmit="return confirm('Cancel this lesson?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="id" value="<?= e($l['id']) ?>">
                        <button class="btn btn-small btn-danger" type="submit">Cancel</button>
                    </form>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php
    }
}

$pageTitle = $isStaff ? 'Schedule' : 'My lessons';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $isStaff ? 'Lesson schedule' : 'My lessons' ?></h1>
<?php if (!$isStaff): ?>
    <p class="muted">Read-only view of your lessons. Contact the front desk to make changes.</p>
<?php endif; ?>

<form class="filters card" method="get" action="schedule.php">
    <?php if ($isStaff): ?>
    <label>Instructor
        <select name="instructor">
            <option value="">All instructors</option>
            <?php foreach ($instructors as $i): ?>
                <option value="<?= e($i['id']) ?>" <?= $filterInstructor === (int) $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php endif; ?>
    <label>From <input type="date" name="from" value="<?= e($filterFrom) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($filterTo) ?>"></label>
    <button class="btn" type="submit">Filter</button>
    <a class="btn btn-link" href="schedule.php">Reset</a>
</form>

<?php if ($overdue): ?>
<section class="card warn">
    <h2>Needs attention: past lessons still marked scheduled</h2>
    <table>
        <thead><tr><th>Date / time</th><th>Customer</th><th>Instrument</th><th>Instructor</th><th>Material</th><th class="num">Price</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody><?php lessonRows($overdue, $isStaff, $selfUrl); ?></tbody>
    </table>
</section>
<?php endif; ?>

<section class="card">
    <h2>Lessons from <?= e(fmtDate($filterFrom)) ?><?= $filterTo ? ' to ' . e(fmtDate($filterTo)) : '' ?></h2>
    <?php if (!$lessons): ?>
        <p class="muted">No lessons match these filters.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr><th>Date / time</th><th>Customer</th><th>Instrument</th><th>Instructor</th><th>Material</th>
                <th class="num">Price</th><th>Status</th><?php if ($isStaff): ?><th>Actions</th><?php endif; ?></tr>
        </thead>
        <tbody><?php lessonRows($lessons, $isStaff, $selfUrl); ?></tbody>
    </table>
    <?php endif; ?>
</section>

<?php if ($isStaff): ?>
<section class="card" id="lesson-form">
    <h2><?= $form['id'] ? 'Edit lesson #' . e($form['id']) : 'New lesson' ?></h2>

    <?php foreach ($formErrors as $err): ?>
        <div class="flash flash-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="<?= e($selfUrl) ?>#lesson-form" class="grid-form">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= e($form['id']) ?>">

        <label>Customer
            <select name="customer_id" required>
                <option value="">Choose…</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= e($c['id']) ?>" <?= $form['customer_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Instrument
            <select name="instrument_id" id="instrument" required>
                <option value="">Choose…</option>
                <?php foreach ($instruments as $ins): ?>
                    <option value="<?= e($ins['id']) ?>" <?= $form['instrument_id'] === (int) $ins['id'] ? 'selected' : '' ?>><?= e($ins['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Instructor
            <select name="instructor_id" id="instructor" required data-selected="<?= e($form['instructor_id']) ?>">
                <option value="">Choose an instrument first</option>
            </select>
        </label>

        <label>Date and time
            <input type="datetime-local" name="start_time" value="<?= e($form['start_time']) ?>" required>
        </label>

        <label>Duration (minutes)
            <input type="number" name="duration_min" min="15" max="240" step="15" value="<?= e($form['duration_min']) ?>" required>
        </label>

        <label>Price ($)
            <input type="number" name="price" min="0" max="10000" step="0.01" value="<?= e($form['price']) ?>" required>
        </label>

        <label class="span-2">Teaching material (optional)
            <select name="material_id" id="material" data-selected="<?= e($form['material_id']) ?>">
                <option value="">None</option>
            </select>
        </label>

        <div class="span-2">
            <button class="btn btn-primary" type="submit"><?= $form['id'] ? 'Save changes' : 'Schedule lesson' ?></button>
            <?php if ($form['id']): ?><a class="btn btn-link" href="<?= e($selfUrl) ?>">Stop editing</a><?php endif; ?>
        </div>
    </form>
</section>

<!-- Junction table pairs, instructors and materials, embedded as JSON for the dropdown filter.
     JSON_HEX_* flags make the JSON safe to place inside a <script> tag. -->
<script type="application/json" id="lesson-data"><?= json_encode(
    ['instructors' => $instructors, 'pairs' => $pairs, 'materials' => $materials],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?></script>
<script>
(function () {
    const data = JSON.parse(document.getElementById('lesson-data').textContent);
    const instrumentSel = document.getElementById('instrument');
    const instructorSel = document.getElementById('instructor');
    const materialSel   = document.getElementById('material');

    // Replace a <select>'s options, keeping the previous choice if it's still allowed.
    function fill(select, placeholder, items, keep) {
        select.innerHTML = '';
        select.add(new Option(placeholder, ''));
        items.forEach(function (item) {
            select.add(new Option(item.label, item.value, false, String(item.value) === String(keep)));
        });
    }

    function refresh() {
        const instrumentId = instrumentSel.value;

        // Instructors who have a row in instructor_instrument for this instrument.
        const teacherIds = data.pairs
            .filter(function (p) { return String(p.instrument_id) === instrumentId; })
            .map(function (p) { return String(p.instructor_id); });
        const teachers = data.instructors
            .filter(function (i) { return teacherIds.includes(String(i.id)); })
            .map(function (i) { return { value: i.id, label: i.name }; });
        fill(instructorSel, instrumentId ? 'Choose…' : 'Choose an instrument first',
             teachers, instructorSel.value || instructorSel.dataset.selected);

        // Materials for this instrument.
        const mats = data.materials
            .filter(function (m) { return String(m.instrument_id) === instrumentId; })
            .map(function (m) { return { value: m.id, label: m.title + ' (' + m.skill_level + ')' }; });
        fill(materialSel, 'None', mats, materialSel.value || materialSel.dataset.selected);
    }

    instrumentSel.addEventListener('change', refresh);
    refresh();   // run once on page load (needed when editing or after a validation error)
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
