<?php
require 'inc/bootstrap.php';
require_role('manager');

$userId = current_user()['id'];
$courts = get_manager_courts();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete') {
        db_query(
            'DELETE bl FROM blocks bl
             JOIN courts c ON c.id = bl.court_id
             JOIN venues v ON v.id = c.venue_id
             WHERE bl.id = ? AND v.manager_id = ?',
            [(int) $_POST['id'], $userId]
        );
        set_flash('Block removed — hours are available again.');
    } else {
        $date = sanitize_date($_POST['date'] ?? '');
        $startHour = (int) $_POST['start'];
        $endHour = (int) $_POST['end'];
        $reason = trim($_POST['reason'] ?? '');

        if (($_POST['court_id'] ?? '') === 'all') {
            $targets = $courts;
        } else {
            $selected = get_manager_court((int) $_POST['court_id']);
            $targets = $selected ? [$selected] : [];
        }

        if (!$targets || $endHour <= $startHour) {
            set_flash('Choose a court and a valid time range.', 'err');
        } else {
            $conflicts = [];
            foreach ($targets as $court) {
                $availability = get_court_hours($court, $date);
                for ($h = $startHour; $h < $endHour; $h++) {
                    if (in_array($availability[$h] ?? '', ['booked', 'openplay'], true)) {
                        $conflicts[$court['name']] = true;
                    }
                }
            }

            if ($conflicts) {
                $list = implode(', ', array_keys($conflicts));
                set_flash("Conflicts with existing bookings/open play on: $list. Cancel those first.", 'err');
            } else {
                foreach ($targets as $court) {
                    db_query(
                        'INSERT INTO blocks (court_id, block_date, start_hour, end_hour, reason) VALUES (?, ?, ?, ?, ?)',
                        [$court['id'], $date, $startHour, $endHour, $reason]
                    );
                }
                set_flash('Hours blocked on ' . count($targets) . ' court(s).');
            }
        }
    }

    redirect('manager_blocks.php');
}

$blocks = db_all(
    'SELECT bl.*, c.name AS court, v.name AS venue
     FROM blocks bl
     JOIN courts c ON c.id = bl.court_id
     JOIN venues v ON v.id = c.venue_id
     WHERE v.manager_id = ? AND bl.block_date >= ?
     ORDER BY bl.block_date, bl.start_hour',
    [$userId, date('Y-m-d')]
);

render_header('Block hours');
?>

<h1>Block unavailable hours</h1>

<div class="card">
  <p class="mute">Use this for maintenance, private events or holidays. Blocked hours disappear from the booking calendar.</p>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>
        Court
        <select name="court_id">
          <option value="all">All my courts</option>
          <?= select_options(array_column($courts, 'name', 'id')) ?>
        </select>
      </label>
      <label>
        Date
        <input type="date" name="date" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>">
      </label>
      <label>
        From
        <select name="start"><?= hour_options(0, 23, 8) ?></select>
      </label>
      <label>
        Until
        <select name="end"><?= hour_options(1, 24, 12) ?></select>
      </label>
      <label>
        Reason
        <input name="reason" placeholder="Maintenance, holiday…">
      </label>
    </div>
    <div>
      <button class="pri" <?= $courts ? '' : 'disabled' ?>>Block hours</button>
      <span class="mute">Tip: block 12:00 AM → 12:00 AM (24) for a full day.</span>
    </div>
  </form>
</div>

<h2>Upcoming blocks</h2>
<div class="table-wrap">
  <table>
    <tr>
      <th>Date</th>
      <th>Court</th>
      <th>Hours</th>
      <th>Reason</th>
      <th></th>
    </tr>
    <?php foreach ($blocks as $block): ?>
      <tr>
        <td><?= esc(format_date($block['block_date'])) ?></td>
        <td><?= esc($block['court']) ?> <span class="mute"><?= esc($block['venue']) ?></span></td>
        <td><?= esc(format_hour_range($block['start_hour'], $block['end_hour'])) ?></td>
        <td><?= esc($block['reason']) ?></td>
        <td>
          <form method="post" class="inline" data-confirm="Remove this block?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $block['id'] ?>">
            <button class="link" style="color:#b91c1c">Remove</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>

    <?php if (!$blocks): ?>
      <tr>
        <td colspan="5" class="mute">No upcoming blocks.</td>
      </tr>
    <?php endif; ?>
  </table>
</div>

<?php render_footer(); ?>
