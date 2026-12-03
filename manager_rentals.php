<?php
require 'inc/bootstrap.php';
require_role('manager');

$userId = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        db_query(
            "UPDATE bookings b
             JOIN courts c ON c.id = b.court_id
             JOIN venues v ON v.id = c.venue_id
             SET b.status = 'cancelled', b.active = NULL
             WHERE b.ref = ? AND v.manager_id = ?",
            [$_POST['ref'] ?? '', $userId]
        );
        set_flash('Rental cancelled; the hours are open again.');
    } elseif ($action === 'walkin') {
        $court = get_manager_court((int) ($_POST['court_id'] ?? 0));
        $date = sanitize_date($_POST['date'] ?? '');
        $startHour = (int) ($_POST['start'] ?? 0);
        $numHours = max(1, min(12, (int) ($_POST['hours'] ?? 1)));
        $guestName = trim($_POST['guest'] ?? '');

        if (!$court || $guestName === '') {
            set_flash('Choose a court and enter the customer’s name.', 'err');
        } else {
            $availability = get_court_hours($court, $date);
            $allFree = true;
            for ($h = $startHour; $h < $startHour + $numHours; $h++) {
                if (($availability[$h] ?? '') !== 'free') {
                    $allFree = false;
                    break;
                }
            }

            if (!$allFree) {
                set_flash('Those hours aren’t all free (booked, blocked, open play or past).', 'err');
            } else {
                $pdo = get_db();
                try {
                    $ref = generate_ref('CB');
                    $pdo->beginTransaction();
                    for ($h = $startHour; $h < $startHour + $numHours; $h++) {
                        db_query(
                            'INSERT INTO bookings (ref, guest_name, court_id, booking_date, hour, price)
                             VALUES (?, ?, ?, ?, ?, ?)',
                            [$ref, $guestName, $court['id'], $date, $h, $court['price_per_hour']]
                        );
                    }
                    $pdo->commit();
                    set_flash("Walk-in rental created ($ref).");
                } catch (PDOException $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('Slot was just taken.', 'err');
                }
            }
        }
    }

    $redirectDate = sanitize_date($_POST['date'] ?? ($_GET['date'] ?? ''), true);
    redirect('manager_rentals.php?date=' . urlencode($redirectDate));
}

$date = sanitize_date($_GET['date'] ?? '', true);
$courtFilter = (int) ($_GET['court'] ?? 0);
$courts = get_manager_courts();

$sql = 'SELECT b.ref, b.status, b.booking_date, c.name AS court,
               COALESCE(u.name, b.guest_name) AS cust, u.id AS uid,
               GROUP_CONCAT(b.hour ORDER BY b.hour) AS hrs, SUM(b.price) AS total
        FROM bookings b
        JOIN courts c ON c.id = b.court_id
        JOIN venues v ON v.id = c.venue_id
        LEFT JOIN users u ON u.id = b.user_id
        WHERE v.manager_id = ? AND b.booking_date = ?';
$params = [$userId, $date];

if ($courtFilter > 0) {
    $sql .= ' AND c.id = ?';
    $params[] = $courtFilter;
}

$sql .= ' GROUP BY b.ref, b.status, b.booking_date, c.name, u.name, u.id, b.guest_name
          ORDER BY c.name, MIN(b.hour)';
$rentals = db_all($sql, $params);

render_header('Rentals');
?>

<h1>Court rentals</h1>

<form class="card stack" method="get">
  <div class="row">
    <label>
      Date
      <input type="date" name="date" value="<?= esc($date) ?>">
    </label>
    <label>
      Court
      <select name="court">
        <option value="0">All courts</option>
        <?= select_options(array_column($courts, 'name', 'id'), $courtFilter) ?>
      </select>
    </label>
    <button class="pri">Show</button>
  </div>
</form>

<h2>Rentals on <?= esc(format_date($date)) ?></h2>
<div class="table-wrap">
  <table>
    <tr>
      <th>Court</th>
      <th>Customer</th>
      <th>Hours</th>
      <th>Total</th>
      <th>Status</th>
      <th></th>
    </tr>
    <?php foreach ($rentals as $row): ?>
      <?php
      $hours = array_map(function ($h) {
          return format_hour((int) $h);
      }, explode(',', $row['hrs']));
      ?>
      <tr>
        <td><?= esc($row['court']) ?></td>
        <td>
          <?= esc($row['cust'] ?? 'Guest') ?>
          <?php if (!$row['uid']): ?>
            <span class="mute">(walk-in)</span>
          <?php endif; ?>
        </td>
        <td><?= esc(implode(', ', $hours)) ?></td>
        <td><?= format_money($row['total']) ?></td>
        <td><span class="badge <?= $row['status'] === 'cancelled' ? 'cancelled' : '' ?>"><?= esc($row['status']) ?></span></td>
        <td>
          <a href="receipt.php?ref=<?= esc($row['ref']) ?>">Receipt</a>
          <?php if ($row['status'] === 'confirmed'): ?>
            <form method="post" class="inline" data-confirm="Cancel this rental?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="ref" value="<?= esc($row['ref']) ?>">
              <input type="hidden" name="date" value="<?= esc($date) ?>">
              <button class="link" style="color:#b91c1c">Cancel</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>

    <?php if (!$rentals): ?>
      <tr>
        <td colspan="6" class="mute">No rentals for this selection.</td>
      </tr>
    <?php endif; ?>
  </table>
</div>

<h2>Create a walk-in rental</h2>
<div class="card">
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="walkin">
    <div class="row">
      <label>
        Court
        <select name="court_id"><?= select_options(array_column($courts, 'name', 'id')) ?></select>
      </label>
      <label>
        Date
        <input type="date" name="date" value="<?= esc(max($date, date('Y-m-d'))) ?>" min="<?= date('Y-m-d') ?>">
      </label>
      <label>
        Start
        <select name="start"><?= hour_options(0, 23, 8) ?></select>
      </label>
      <label>
        Hours
        <input type="number" name="hours" min="1" max="12" value="1">
      </label>
      <label>
        Customer name
        <input name="guest" required>
      </label>
    </div>
    <div>
      <button class="pri" <?= $courts ? '' : 'disabled' ?>>Create rental</button>
    </div>
  </form>
</div>

<?php render_footer(); ?>
