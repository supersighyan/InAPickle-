<?php
require 'inc/bootstrap.php';
require_role('manager');

$userId = current_user()['id'];
$today = date('Y-m-d');
$currentHour = (int) date('G');
$courts = get_manager_courts();

$ownerJoin = 'JOIN courts c ON c.id = o.court_id JOIN venues v ON v.id = c.venue_id WHERE v.manager_id = ?';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'save') {
            $court = get_manager_court((int) ($_POST['court_id'] ?? 0));
            $date = sanitize_date($_POST['play_date'] ?? '');
            $title = trim($_POST['title'] ?? '');
            $startHour = (int) $_POST['start_hour'];
            $endHour = (int) $_POST['end_hour'];
            $maxSlots = (int) $_POST['max_slots'];
            $price = (float) $_POST['price'];
            $skillLevel = $_POST['skill_level'] ?? 'All levels';
            $notes = trim($_POST['notes'] ?? '');

            if (!$court || $title === '' || $endHour <= $startHour || $maxSlots < 1 || $maxSlots > 100 || $price < 0) {
                throw new RuntimeException('Please complete all fields with valid values.');
            }

            $allowedLevels = array_merge(['All levels'], SKILL_LEVELS);
            if (!in_array($skillLevel, $allowedLevels, true)) {
                $skillLevel = 'All levels';
            }

            $availability = get_court_hours($court, $date, $id);
            for ($h = $startHour; $h < $endHour; $h++) {
                if (($availability[$h] ?? '') !== 'free') {
                    throw new RuntimeException(
                        format_hour($h) . ' is not free on that court (booked, blocked, past or outside operating hours).'
                    );
                }
            }

            if ($id > 0) {
                $existing = db_one(
                    "SELECT o.*,
                        (SELECT COALESCE(SUM(slots), 0) FROM open_play_regs g WHERE g.open_play_id = o.id AND g.active = 1) AS taken
                     FROM open_plays o $ownerJoin AND o.id = ?",
                    [$userId, $id]
                );
                if (!$existing) {
                    throw new RuntimeException('Session not found.');
                }
                if ($maxSlots < $existing['taken']) {
                    throw new RuntimeException("Can’t reduce below {$existing['taken']} slots already reserved.");
                }

                db_query(
                    "UPDATE open_plays
                     SET court_id = ?, title = ?, sport = 'Pickleball', skill_level = ?,
                         play_date = ?, start_hour = ?, end_hour = ?, max_slots = ?, price_per_slot = ?, notes = ?
                     WHERE id = ?",
                    [$court['id'], $title, $skillLevel, $date, $startHour, $endHour, $maxSlots, $price, $notes, $id]
                );
            } else {
                db_query(
                    "INSERT INTO open_plays (court_id, title, sport, skill_level, play_date, start_hour, end_hour, max_slots, price_per_slot, notes)
                     VALUES (?, ?, 'Pickleball', ?, ?, ?, ?, ?, ?, ?)",
                    [$court['id'], $title, $skillLevel, $date, $startHour, $endHour, $maxSlots, $price, $notes]
                );
            }

            set_flash('Open play session saved.');
        } elseif ($action === 'delete') {
            db_query("DELETE o FROM open_plays o $ownerJoin AND o.id = ?", [$userId, $id]);
            set_flash('Session deleted (players’ registrations were removed).');
        } elseif ($action === 'remove_reg') {
            db_query(
                "UPDATE open_play_regs g
                 JOIN open_plays o ON o.id = g.open_play_id
                 JOIN courts c ON c.id = o.court_id
                 JOIN venues v ON v.id = c.venue_id
                 SET g.status = 'cancelled', g.active = NULL
                 WHERE g.id = ? AND v.manager_id = ?",
                [(int) $_POST['reg'], $userId]
            );
            set_flash('Player removed from the roster.');
        }
    } catch (RuntimeException $ex) {
        set_flash($ex->getMessage(), 'err');
        redirect('manager_openplay.php' . ($id ? '?edit=' . $id : ''));
    }

    redirect('manager_openplay.php');
}

function fetch_open_play_list(string $ownerJoin, string $condition, string $orderBy, array $params, string $limit = ''): array
{
    return db_all(
        "SELECT o.*, c.name AS court, v.name AS venue,
            (SELECT COALESCE(SUM(slots), 0) FROM open_play_regs g WHERE g.open_play_id = o.id AND g.active = 1) AS taken
         FROM open_plays o $ownerJoin AND $condition
         ORDER BY $orderBy $limit",
        array_merge([current_user()['id']], $params)
    );
}

$upcomingCondition = '(o.play_date > ? OR (o.play_date = ? AND o.end_hour > ?))';
$timeParams = [$today, $today, $currentHour];

$upcoming = fetch_open_play_list($ownerJoin, $upcomingCondition, 'o.play_date, o.start_hour', $timeParams);
$past = fetch_open_play_list($ownerJoin, "NOT $upcomingCondition", 'o.play_date DESC, o.start_hour DESC', $timeParams, 'LIMIT 10');

$regsBySession = [];
$regRows = db_all(
    "SELECT g.id, g.open_play_id, g.slots, u.name
     FROM open_play_regs g
     JOIN users u ON u.id = g.user_id
     WHERE g.active = 1 AND g.open_play_id IN (SELECT o.id FROM open_plays o $ownerJoin)
     ORDER BY g.id",
    [$userId]
);
foreach ($regRows as $reg) {
    $regsBySession[$reg['open_play_id']][] = $reg;
}

$editSession = isset($_GET['edit'])
    ? db_one("SELECT o.* FROM open_plays o $ownerJoin AND o.id = ?", [$userId, (int) $_GET['edit']])
    : null;

$courtOptions = [];
foreach ($courts as $court) {
    $courtOptions[$court['id']] = $court['venue'] . ' — ' . $court['name'];
}

$sections = [
    ['Upcoming sessions', $upcoming, true],
    ['Recent past sessions', $past, false],
];

render_header('Manage open play');
?>

<h1>Manage open play</h1>

<div class="card">
  <h3><?= $editSession ? 'Edit session' : 'Create session' ?></h3>
  <?php if (!$courts): ?>
    <p class="mute">Add a court first in <a href="manager_courts.php">Venues &amp; Courts</a>.</p>
  <?php else: ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editSession['id'] ?? 0) ?>">
      <div class="row">
        <label>
          Title
          <input name="title" required value="<?= esc($editSession['title'] ?? '') ?>" placeholder="Friday Night Doubles">
        </label>
        <label>
          Court
          <select name="court_id"><?= select_options($courtOptions, $editSession['court_id'] ?? null) ?></select>
        </label>
      </div>
      <div class="row">
        <label>
          Skill level
          <select name="skill_level"><?= list_options(array_merge(['All levels'], SKILL_LEVELS), $editSession['skill_level'] ?? 'All levels') ?></select>
        </label>
        <label>
          Date
          <input type="date" name="play_date" required min="<?= $today ?>" value="<?= esc($editSession['play_date'] ?? $today) ?>">
        </label>
      </div>
      <div class="row">
        <label>
          Start
          <select name="start_hour"><?= hour_options(0, 23, $editSession['start_hour'] ?? 18) ?></select>
        </label>
        <label>
          End
          <select name="end_hour"><?= hour_options(1, 24, $editSession['end_hour'] ?? 20) ?></select>
        </label>
        <label>
          Max slots
          <input type="number" name="max_slots" min="1" max="100" required value="<?= esc($editSession['max_slots'] ?? 8) ?>">
        </label>
        <label>
          Price per slot (₱)
          <input type="number" name="price" min="0" step="0.01" required value="<?= esc($editSession['price_per_slot'] ?? 150) ?>">
        </label>
      </div>
      <label>
        Notes
        <textarea name="notes"><?= esc($editSession['notes'] ?? '') ?></textarea>
      </label>
      <div>
        <button class="pri">Save session</button>
        <?php if ($editSession): ?>
          <a href="manager_openplay.php">Cancel</a>
        <?php endif; ?>
      </div>
    </form>
  <?php endif; ?>
</div>

<?php foreach ($sections as [$heading, $list, $editable]): ?>
  <h2><?= $heading ?></h2>
  <div class="table-wrap">
    <table>
      <tr>
        <th>Session</th>
        <th>When</th>
        <th>Slots</th>
        <th>Roster</th>
        <th></th>
      </tr>
      <?php foreach ($list as $session): ?>
        <?php $sessionRegs = $regsBySession[$session['id']] ?? []; ?>
        <tr>
          <td>
            <b><?= esc($session['title']) ?></b><br>
            <span class="mute"><?= esc($session['venue']) ?> · <?= esc($session['court']) ?> · <?= esc($session['skill_level']) ?></span>
          </td>
          <td>
            <?= esc(format_date($session['play_date'])) ?><br>
            <?= esc(format_hour_range($session['start_hour'], $session['end_hour'])) ?>
          </td>
          <td>
            <?= (int) $session['taken'] ?>/<?= (int) $session['max_slots'] ?><br>
            <span class="mute"><?= format_money($session['price_per_slot']) ?>/slot</span>
          </td>
          <td>
            <?php foreach ($sessionRegs as $reg): ?>
              <form method="post" class="inline" data-confirm="Remove <?= esc($reg['name']) ?> from this session?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_reg">
                <input type="hidden" name="reg" value="<?= (int) $reg['id'] ?>">
                <?= esc($reg['name']) ?><?= $reg['slots'] > 1 ? ' ×' . (int) $reg['slots'] : '' ?>
                <?php if ($editable): ?>
                  <button class="link" style="color:#b91c1c" title="Remove">✕</button>
                <?php endif; ?>
              </form><br>
            <?php endforeach; ?>
            <?php if (!$sessionRegs): ?>
              <span class="mute">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($editable): ?>
              <a href="?edit=<?= (int) $session['id'] ?>">Edit</a>
            <?php endif; ?>
            <form method="post" class="inline" data-confirm="Delete this session?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $session['id'] ?>">
              <button class="link" style="color:#b91c1c">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (!$list): ?>
        <tr>
          <td colspan="5" class="mute">None.</td>
        </tr>
      <?php endif; ?>
    </table>
  </div>
<?php endforeach; ?>

<?php render_footer(); ?>
