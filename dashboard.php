<?php
require 'inc/bootstrap.php';
require_role('player');

$userId = current_user()['id'];
$now = time();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_booking') {
    $stmt = db_query(
        "UPDATE bookings
         SET status = 'cancelled', active = NULL
         WHERE ref = ? AND user_id = ? AND booking_date >= ? AND status = 'confirmed'",
        [$_POST['ref'] ?? '', $userId, date('Y-m-d')]
    );

    if ($stmt->rowCount() > 0) {
        set_flash('Booking cancelled.');
    } else {
        set_flash('That booking can’t be cancelled.', 'err');
    }
    redirect('dashboard.php');
}

$bookings = db_all(
    'SELECT b.ref, b.booking_date, b.status, c.name AS court, v.name AS venue,
            GROUP_CONCAT(b.hour ORDER BY b.hour) AS hrs, SUM(b.price) AS total
     FROM bookings b
     JOIN courts c ON c.id = b.court_id
     JOIN venues v ON v.id = c.venue_id
     WHERE b.user_id = ?
     GROUP BY b.ref, b.booking_date, b.status, c.name, v.name
     ORDER BY b.booking_date, MIN(b.hour)',
    [$userId]
);

$openPlayRegs = db_all(
    'SELECT g.ref, g.slots, g.amount, g.status, o.id AS oid, o.title,
            o.play_date, o.start_hour, o.end_hour, c.name AS court, v.name AS venue
     FROM open_play_regs g
     JOIN open_plays o ON o.id = g.open_play_id
     JOIN courts c ON c.id = o.court_id
     JOIN venues v ON v.id = c.venue_id
     WHERE g.user_id = ?
     ORDER BY o.play_date, o.start_hour',
    [$userId]
);

$upcomingBookings = [];
$upcomingOpenPlays = [];
$pastActivity = [];

foreach ($bookings as $booking) {
    $hours = array_map('intval', explode(',', $booking['hrs']));
    $endTimestamp = strtotime($booking['booking_date']) + (max($hours) + 1) * 3600;
    $booking['hours'] = $hours;

    if ($booking['status'] === 'confirmed' && $endTimestamp > $now) {
        $upcomingBookings[] = $booking;
    } else {
        $hourLabels = array_map('format_hour', $hours);
        $pastActivity[] = [
            'ts'     => $endTimestamp,
            'type'   => 'Court',
            'what'   => $booking['court'] . ' @ ' . $booking['venue'],
            'when'   => format_date($booking['booking_date']) . ' · ' . implode(', ', $hourLabels),
            'total'  => $booking['total'],
            'status' => $booking['status'],
            'ref'    => $booking['ref'],
        ];
    }
}

foreach ($openPlayRegs as $reg) {
    $endTimestamp = strtotime($reg['play_date']) + $reg['end_hour'] * 3600;

    if ($reg['status'] === 'joined' && $endTimestamp > $now) {
        $upcomingOpenPlays[] = $reg;
    } else {
        $pastActivity[] = [
            'ts'     => $endTimestamp,
            'type'   => 'Open play',
            'what'   => $reg['title'] . ' @ ' . $reg['venue'],
            'when'   => format_date($reg['play_date']) . ' · ' . format_hour_range($reg['start_hour'], $reg['end_hour']),
            'total'  => $reg['amount'],
            'status' => $reg['status'] === 'joined' ? 'completed' : 'cancelled',
            'ref'    => $reg['ref'],
        ];
    }
}

usort($pastActivity, function ($a, $b) {
    return $b['ts'] <=> $a['ts'];
});

render_header('My bookings');
?>

<h1>My bookings</h1>

<h2>Upcoming court reservations</h2>
<div class="grid">
  <?php foreach ($upcomingBookings as $booking): ?>
    <?php
    $ranges = [];
    foreach ($booking['hours'] as $hour) {
        $ranges[] = format_hour_range($hour, $hour + 1);
    }
    ?>
    <div class="card">
      <h3><?= esc($booking['court']) ?></h3>
      <div class="mute"><?= esc($booking['venue']) ?></div>
      <p>
        <b><?= esc(format_date($booking['booking_date'])) ?></b><br>
        <?= esc(implode(' · ', $ranges)) ?><br>
        <?= format_money($booking['total']) ?>
      </p>
      <a href="receipt.php?ref=<?= esc($booking['ref']) ?>">Receipt</a>
      <form method="post" class="inline" data-confirm="Cancel this reservation?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel_booking">
        <input type="hidden" name="ref" value="<?= esc($booking['ref']) ?>">
        <button class="danger">Cancel</button>
      </form>
    </div>
  <?php endforeach; ?>

  <?php if (!$upcomingBookings): ?>
    <p class="mute">No upcoming court reservations. <a href="index.php">Find a court</a></p>
  <?php endif; ?>
</div>

<h2>Upcoming open play games</h2>
<div class="grid">
  <?php foreach ($upcomingOpenPlays as $reg): ?>
    <div class="card">
      <h3><?= esc($reg['title']) ?></h3>
      <div class="mute"><?= esc($reg['venue']) ?> · <?= esc($reg['court']) ?></div>
      <p>
        <b><?= esc(format_date($reg['play_date'])) ?></b><br>
        <?= esc(format_hour_range($reg['start_hour'], $reg['end_hour'])) ?><br>
        <?= (int) $reg['slots'] ?> slot(s) · <?= format_money($reg['amount']) ?>
      </p>
      <a href="receipt.php?ref=<?= esc($reg['ref']) ?>">Receipt</a>
      <form method="post" action="open_plays.php" class="inline" data-confirm="Leave this session?">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $reg['oid'] ?>">
        <input type="hidden" name="action" value="leave">
        <button class="danger">Leave</button>
      </form>
    </div>
  <?php endforeach; ?>

  <?php if (!$upcomingOpenPlays): ?>
    <p class="mute">You haven’t joined any open play. <a href="open_plays.php">Browse sessions</a></p>
  <?php endif; ?>
</div>

<h2>Past activity</h2>
<div class="table-wrap">
  <table>
    <tr>
      <th>Type</th>
      <th>Details</th>
      <th>When</th>
      <th>Total</th>
      <th>Status</th>
      <th>Receipt</th>
    </tr>
    <?php foreach ($pastActivity as $item): ?>
      <tr>
        <td><?= esc($item['type']) ?></td>
        <td><?= esc($item['what']) ?></td>
        <td><?= esc($item['when']) ?></td>
        <td><?= format_money($item['total']) ?></td>
        <td><span class="badge <?= $item['status'] === 'cancelled' ? 'cancelled' : '' ?>"><?= esc($item['status']) ?></span></td>
        <td><a href="receipt.php?ref=<?= esc($item['ref']) ?>"><?= esc($item['ref']) ?></a></td>
      </tr>
    <?php endforeach; ?>

    <?php if (!$pastActivity): ?>
      <tr>
        <td colspan="6" class="mute">Nothing yet.</td>
      </tr>
    <?php endif; ?>
  </table>
</div>

<?php render_footer(); ?>
