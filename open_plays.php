<?php
require 'inc/bootstrap.php';

$today = date('Y-m-d');
$currentHour = (int) date('G');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('player');

    $sessionId = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $userId = current_user()['id'];

    $session = db_one('SELECT * FROM open_plays WHERE id = ?', [$sessionId]);
    $expired = !$session
        || $session['play_date'] < $today
        || ($session['play_date'] === $today && $session['end_hour'] <= $currentHour);

    if ($expired) {
        set_flash('That session is no longer available.', 'err');
    } elseif ($action === 'join') {
        $slotsRequested = max(1, min(20, (int) ($_POST['slots'] ?? 1)));
        $pdo = get_db();
        $pdo->beginTransaction();

        db_query('SELECT id FROM open_plays WHERE id = ? FOR UPDATE', [$sessionId]);
        $takenRow = db_one(
            'SELECT COALESCE(SUM(slots), 0) AS total FROM open_play_regs WHERE open_play_id = ? AND active = 1',
            [$sessionId]
        );
        $taken = (int) $takenRow['total'];

        $alreadyJoined = db_one(
            'SELECT id FROM open_play_regs WHERE open_play_id = ? AND user_id = ? AND active = 1',
            [$sessionId, $userId]
        );

        if ($alreadyJoined) {
            $pdo->rollBack();
            set_flash('You have already joined this session.', 'err');
        } elseif ($taken + $slotsRequested > $session['max_slots']) {
            $pdo->rollBack();
            $remaining = $session['max_slots'] - $taken;
            set_flash('Only ' . $remaining . ' slot(s) left.', 'err');
        } else {
            $ref = generate_ref('OP');
            $amount = $slotsRequested * $session['price_per_slot'];
            db_query(
                'INSERT INTO open_play_regs (ref, open_play_id, user_id, slots, amount) VALUES (?, ?, ?, ?, ?)',
                [$ref, $sessionId, $userId, $slotsRequested, $amount]
            );
            $pdo->commit();
            set_flash("You’re in! $slotsRequested slot(s) reserved. Ref $ref");
        }
    } elseif ($action === 'leave') {
        db_query(
            "UPDATE open_play_regs SET status = 'cancelled', active = NULL WHERE open_play_id = ? AND user_id = ? AND active = 1",
            [$sessionId, $userId]
        );
        set_flash('You left the session.');
    }

    redirect('open_plays.php#op' . $sessionId);
}

$venues = db_all('SELECT id, name FROM venues ORDER BY name');
$venueFilter = (int) ($_GET['venue'] ?? 0);
$dateFilter = $_GET['date'] ?? '';
$groupBy = (($_GET['group'] ?? 'date') === 'venue') ? 'venue' : 'date';

$sql = 'SELECT o.*, c.name AS court, c.photo AS cphoto, v.photo AS vphoto,
            v.id AS venue_id, v.name AS venue, v.location,
            (SELECT COALESCE(SUM(slots), 0) FROM open_play_regs g WHERE g.open_play_id = o.id AND g.active = 1) AS taken
        FROM open_plays o
        JOIN courts c ON c.id = o.court_id
        JOIN venues v ON v.id = c.venue_id
        WHERE (o.play_date > ? OR (o.play_date = ? AND o.end_hour > ?))';
$params = [$today, $today, $currentHour];

if ($venueFilter > 0) {
    $sql .= ' AND v.id = ?';
    $params[] = $venueFilter;
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
    $sql .= ' AND o.play_date = ?';
    $params[] = $dateFilter;
} else {
    $dateFilter = '';
}

if ($groupBy === 'venue') {
    $sql .= ' ORDER BY v.name, o.play_date, o.start_hour';
} else {
    $sql .= ' ORDER BY o.play_date, o.start_hour';
}

$sessions = db_all($sql, $params);

$roster = [];
if ($sessions) {
    $sessionIds = array_column($sessions, 'id');
    $placeholders = implode(',', array_fill(0, count($sessionIds), '?'));
    $regRows = db_all(
        "SELECT g.open_play_id, g.slots, g.user_id, u.name, u.avatar
         FROM open_play_regs g
         JOIN users u ON u.id = g.user_id
         WHERE g.active = 1 AND g.open_play_id IN ($placeholders)
         ORDER BY g.id",
        $sessionIds
    );
    foreach ($regRows as $reg) {
        $roster[$reg['open_play_id']][] = $reg;
    }
}

$groups = [];
foreach ($sessions as $session) {
    $key = ($groupBy === 'venue') ? $session['venue'] : format_date($session['play_date']);
    $groups[$key][] = $session;
}

$user = current_user();
render_header('Open play');
?>

<h1>Open play sessions</h1>

<form class="card stack" method="get">
  <div class="row">
    <label>
      Venue
      <select name="venue">
        <option value="0">All venues</option>
        <?= select_options(array_column($venues, 'name', 'id'), $venueFilter) ?>
      </select>
    </label>
    <label>
      Date
      <input type="date" name="date" value="<?= esc($dateFilter) ?>" min="<?= $today ?>">
    </label>
    <label>
      Group by
      <select name="group">
        <option value="date"<?= $groupBy === 'date' ? ' selected' : '' ?>>Date</option>
        <option value="venue"<?= $groupBy === 'venue' ? ' selected' : '' ?>>Venue</option>
      </select>
    </label>
    <button class="pri">Filter</button>
  </div>
</form>

<?php foreach ($groups as $label => $list): ?>
  <h2><?= esc($label) ?></h2>
  <div class="grid">
    <?php foreach ($list as $session): ?>
      <?php
      $slotsLeft = $session['max_slots'] - $session['taken'];
      $players = $roster[$session['id']] ?? [];
      $myReg = null;
      if ($user) {
          foreach ($players as $player) {
              if ($player['user_id'] == $user['id']) {
                  $myReg = $player;
                  break;
              }
          }
      }
      $cardPhoto = $session['cphoto'] ?: $session['vphoto'];
      $fillPercent = min(100, ($session['taken'] / $session['max_slots']) * 100);
      ?>
      <div class="card media" id="op<?= (int) $session['id'] ?>">
        <?= render_photo($cardPhoto, 'card-img', $session['venue']) ?>
        <div class="card-body">
          <span class="badge warn"><?= esc($session['skill_level']) ?></span>
          <h3 style="margin-top:8px"><?= esc($session['title']) ?></h3>
          <div class="mute">
            <?= esc($session['venue']) ?> · <?= esc($session['court']) ?> · <?= esc($session['location']) ?><br>
            <?php if ($groupBy === 'venue'): ?>
              <?= esc(format_date($session['play_date'])) ?>,
            <?php endif; ?>
            <?= esc(format_hour_range($session['start_hour'], $session['end_hour'])) ?> · <?= format_money($session['price_per_slot']) ?>/slot
          </div>

          <?php if ($session['notes']): ?>
            <p class="mute"><?= esc($session['notes']) ?></p>
          <?php endif; ?>

          <div class="bar"><i style="width:<?= $fillPercent ?>%"></i></div>
          <b><?= $slotsLeft > 0 ? "$slotsLeft of {$session['max_slots']} slots available" : 'Full' ?></b>

          <ul class="roster">
            <?php foreach ($players as $player): ?>
              <li>
                <?= render_avatar($player, 22) ?>
                <?= esc($player['name']) ?><?= $player['slots'] > 1 ? ' ×' . (int) $player['slots'] : '' ?>
              </li>
            <?php endforeach; ?>
            <?php if (!$players): ?>
              <li class="mute" style="background:none">No players yet — be the first!</li>
            <?php endif; ?>
          </ul>

          <?php if (!$user): ?>
            <a class="btn" href="login.php">Log in to join</a>
          <?php elseif ($user['role'] === 'player'): ?>
            <?php if ($myReg): ?>
              <form method="post" data-confirm="Leave this session and release your <?= (int) $myReg['slots'] ?> slot(s)?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $session['id'] ?>">
                <input type="hidden" name="action" value="leave">
                <span class="badge">You’re in (<?= (int) $myReg['slots'] ?> slot<?= $myReg['slots'] > 1 ? 's' : '' ?>)</span>
                <button class="danger">Leave</button>
              </form>
            <?php elseif ($slotsLeft > 0): ?>
              <form method="post" class="row">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $session['id'] ?>">
                <input type="hidden" name="action" value="join">
                <label>
                  Slots
                  <select name="slots" class="slotsel" data-price="<?= esc($session['price_per_slot']) ?>">
                    <?php for ($i = 1; $i <= min($slotsLeft, 10); $i++): ?>
                      <option><?= $i ?></option>
                    <?php endfor; ?>
                  </select>
                </label>
                <div><b class="amt"></b></div>
                <button class="cta">Join</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<?php if (!$groups): ?>
  <p class="mute">No upcoming open play sessions match.</p>
<?php endif; ?>

<?php render_footer(); ?>
