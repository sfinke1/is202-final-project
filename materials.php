<?php
/**
 * materials.php: upload and browse teaching materials (staff and instructors).
 *
 * The file itself is saved in the uploads/ folder under a random name.
 * MySQL stores only the path (e.g. "uploads/3f9a...c1.pdf"), never the file.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

$user = requireRole('staff', 'instructor');
$pdo  = db();

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;   // 10 MB

// Allowed extensions and the MIME types PHP's file inspector may report for each.
// (docx files are zip archives; some mp3s have no header PHP recognises.)
const ALLOWED_TYPES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'mp3'  => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg', 'application/octet-stream'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
               'application/zip', 'application/octet-stream'],
];
const SKILL_LEVELS = ['beginner', 'intermediate', 'advanced'];

$instruments = $pdo->query('SELECT id, name FROM instrument ORDER BY name')->fetchAll();

// Instructors may only upload for instruments they teach (junction table lookup).
if ($user['role'] === 'instructor') {
    $stmt = $pdo->prepare(
        'SELECT ins.id, ins.name
         FROM instructor_instrument ii
         JOIN instrument ins ON ins.id = ii.instrument_id
         WHERE ii.instructor_id = ?
         ORDER BY ins.name'
    );
    $stmt->execute([$user['instructor_id']]);
    $uploadInstruments = $stmt->fetchAll();
} else {
    $uploadInstruments = $instruments;
}
$uploadInstrumentIds = array_map('intval', array_column($uploadInstruments, 'id'));

$errors = [];
$form   = ['title' => '', 'instrument_id' => 0, 'skill_level' => ''];

// =============================================================================
// Handle upload
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // If the upload is bigger than PHP's post_max_size, PHP throws away the
    // whole request body, so $_POST is empty (even the CSRF token).
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors[] = 'That file is too large. The limit is 10 MB.';
    } else {
        checkCsrf();
        $form = [
            'title'         => param($_POST, 'title'),
            'instrument_id' => (int) param($_POST, 'instrument_id'),
            'skill_level'   => param($_POST, 'skill_level'),
        ];

        if ($form['title'] === '' || mb_strlen($form['title']) > 150) {
            $errors[] = 'Enter a title (up to 150 characters).';
        }
        if (!in_array($form['instrument_id'], $uploadInstrumentIds, true)) {
            $errors[] = 'Choose an instrument' . ($user['role'] === 'instructor' ? ' that you teach.' : '.');
        }
        if (!in_array($form['skill_level'], SKILL_LEVELS, true)) {
            $errors[] = 'Choose a skill level.';
        }

        $file = $_FILES['file'] ?? null;
        if (!$file || !is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Choose a file to upload.';
        } elseif ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE
                  || $file['size'] > MAX_UPLOAD_BYTES) {
            $errors[] = 'That file is too large. The limit is 10 MB.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The upload failed (error code ' . $file['error'] . '). Please try again.';
        } else {
            // 1) Check the extension against the allow-list.
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!isset(ALLOWED_TYPES[$ext])) {
                $errors[] = 'Only PDF, JPG, PNG, MP3 and DOCX files are allowed.';
            } elseif (class_exists('finfo')) {
                // 2) Check the file's real content type, not just its name.
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!in_array($mime, ALLOWED_TYPES[$ext], true)) {
                    $errors[] = "The file's contents don't match a .$ext file.";
                }
            }
        }

        if (!$errors) {
            // Random file name: users can't overwrite each other's files or choose
            // a dangerous name. The extension comes from our allow-list.
            $ext      = $ext === 'jpeg' ? 'jpg' : $ext;
            $relPath  = 'uploads/' . bin2hex(random_bytes(16)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $relPath)) {
                $errors[] = 'Could not save the file. Check that the uploads/ folder is writable.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO teaching_material (title, instrument_id, skill_level, file_path, uploaded_at)
                     VALUES (?, ?, ?, ?, NOW())'
                );
                $stmt->execute([$form['title'], $form['instrument_id'], $form['skill_level'], $relPath]);
                flash('Uploaded "' . $form['title'] . '".');
                redirect('materials.php');
            }
        }
    }
}

// =============================================================================
// List materials, with optional filters
// =============================================================================
$filterInstrument = (int) param($_GET, 'instrument');
$filterLevel      = in_array(param($_GET, 'level'), SKILL_LEVELS, true) ? param($_GET, 'level') : '';

$where  = [];
$params = [];
if ($filterInstrument) {
    $where[]              = 'm.instrument_id = :instrument';
    $params['instrument'] = $filterInstrument;
}
if ($filterLevel) {
    $where[]         = 'm.skill_level = :level';
    $params['level'] = $filterLevel;
}
$stmt = $pdo->prepare(
    'SELECT m.id, m.title, m.skill_level, m.file_path, m.uploaded_at, ins.name AS instrument
     FROM teaching_material m
     JOIN instrument ins ON ins.id = m.instrument_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY m.uploaded_at DESC, m.id DESC'
);
$stmt->execute($params);
$materials = $stmt->fetchAll();

$pageTitle = 'Materials';
require __DIR__ . '/includes/header.php';
?>
<h1>Teaching materials</h1>

<section class="card">
    <h2>Upload a file</h2>
    <?php foreach ($errors as $err): ?>
        <div class="flash flash-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="materials.php" enctype="multipart/form-data" class="grid-form">
        <?= csrfField() ?>
        <label class="span-2">Title
            <input type="text" name="title" maxlength="150" value="<?= e($form['title']) ?>" required>
        </label>
        <label>Instrument
            <select name="instrument_id" required>
                <option value="">Choose…</option>
                <?php foreach ($uploadInstruments as $ins): ?>
                    <option value="<?= e($ins['id']) ?>" <?= $form['instrument_id'] === (int) $ins['id'] ? 'selected' : '' ?>><?= e($ins['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Skill level
            <select name="skill_level" required>
                <option value="">Choose…</option>
                <?php foreach (SKILL_LEVELS as $lvl): ?>
                    <option value="<?= e($lvl) ?>" <?= $form['skill_level'] === $lvl ? 'selected' : '' ?>><?= e(ucfirst($lvl)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="span-2">File (PDF, JPG, PNG, MP3 or DOCX, up to 10 MB)
            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.mp3,.docx" required>
        </label>
        <div class="span-2"><button class="btn btn-primary" type="submit">Upload</button></div>
    </form>
</section>

<section class="card">
    <h2>Library</h2>
    <form class="filters" method="get" action="materials.php">
        <label>Instrument
            <select name="instrument">
                <option value="">All</option>
                <?php foreach ($instruments as $ins): ?>
                    <option value="<?= e($ins['id']) ?>" <?= $filterInstrument === (int) $ins['id'] ? 'selected' : '' ?>><?= e($ins['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Skill level
            <select name="level">
                <option value="">All</option>
                <?php foreach (SKILL_LEVELS as $lvl): ?>
                    <option value="<?= e($lvl) ?>" <?= $filterLevel === $lvl ? 'selected' : '' ?>><?= e(ucfirst($lvl)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn" type="submit">Filter</button>
        <a class="btn btn-link" href="materials.php">Reset</a>
    </form>

    <?php if (!$materials): ?>
        <p class="muted">No materials match these filters.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>Title</th><th>Instrument</th><th>Level</th><th>Type</th><th>Uploaded</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($materials as $m): ?>
            <tr>
                <td><?= e($m['title']) ?></td>
                <td><?= e($m['instrument']) ?></td>
                <td><span class="pill pill-<?= e($m['skill_level']) ?>"><?= e($m['skill_level']) ?></span></td>
                <td><?= e(strtoupper(pathinfo($m['file_path'], PATHINFO_EXTENSION))) ?></td>
                <td><?= e(fmtDate($m['uploaded_at'])) ?></td>
                <td><a class="btn btn-small" href="download.php?id=<?= e($m['id']) ?>">Download</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
