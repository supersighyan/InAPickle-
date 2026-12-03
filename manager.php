<?php
require 'inc/bootstrap.php';
require_role('manager');

$userId = current_user()['id'];
$today = date('Y-m-d');

$stats = [
    'Venues' => db_one(
        'SELECT COUNT(*) AS n FROM venues WHERE manager_id = ?',
        [$userId]
    )['n'],
    'Courts' => db_one(
        'SELECT COUNT(*) AS n FROM courts c JOIN venues v ON v.id = c.venue_id WHERE v.manager_id = ?',
        [$userId]
    )['n'],
    'Booked hours today' => db_one(
        'SELECT COUNT(*) AS n FROM bookings b
         JOIN courts c ON c.id = b.court_id
         JOIN venues v ON v.id = c.venue_id
         WHERE v.manager_id = ? AND b.booking_date = ? AND b.active = 1',
        [$userId, $today]
    )['n'],
    'Upcoming open plays' => db_one(
        'SELECT COUNT(*) AS n FROM open_plays o
         JOIN courts c ON c.id = o.court_id
         JOIN venues v ON v.id = c.venue_id
         WHERE v.manager_id = ? AND o.play_date >= ?',
        [$userId, $today]
    )['n'],
];

$monthRevenue = db_one(
    'SELECT COALESCE(SUM(b.price), 0) AS total
     FROM bookings b
     JOIN courts c ON c.id = b.court_id
     JOIN venues v ON v.id = c.venue_id
     WHERE v.manager_id = ? AND b.active = 1 AND b.booking_date BETWEEN ? AND ?',
    [$userId, date('Y-m-01'), date('Y-m-t')]
)['total'];

$upcomingRentals = db_all(
    'SELECT b.ref, b.booking_date, c.name AS court, COALESCE(u.name, b.guest_name) AS cust,
            GROUP_CONCAT(b.hour ORDER BY b.hour) AS hrs
     FROM bookings b
     JOIN courts c ON c.id = b.court_id
     JOIN venues v ON v.id = c.venue_id
     LEFT JOIN users u ON u.id = b.user_id
     WHERE v.manager_id = ? AND b.active = 1 AND b.booking_date >= ?
     GROUP BY b.ref, b.booking_date, c.name, u.name, b.guest_name
     ORDER BY b.booking_date, MIN(b.hour)
     LIMIT 8',
    [$userId, $today]
);

render_header('Manager dashboard');
?>

<h1>Manager dashboard</h1>

<div class="grid">
  <?php foreach ($stats as $label => $value): ?>
    <div class="card">
      <div class="mute"><?= esc($label) ?></div>
      <div class="total"><?= (int) $value ?></div>
    </div>
  <?php endforeach; ?>
  <div class="card">
    <div class="mute">Court rental revenue this month</div>
    <div class="total"><?= format_money($monthRevenue) ?></div>
  </div>
</div>

<h2>Next rentals</h2>
<div class="table-wrap">
  <table>
    <tr>
      <th>Date</th>
      <th>Court</th>
      <th>Customer</th>
      <th>Hours</th>
      <th></th>
    </tr>
    <?php foreach ($upcomingRentals as $row): ?>
      <?php
      $hours = array_map(function ($h) {
          return format_hour((int) $h);
      }, explode(',', $row['hrs']));
      ?>
      <tr>
        <td><?= esc(format_date($row['booking_date'])) ?></td>
        <td><?= esc($row['court']) ?></td>
        <td><?= esc($row['cust'] ?? 'Guest') ?></td>
        <td><?= esc(implode(', ', $hours)) ?></td>
        <td><a href="receipt.php?ref=<?= esc($row['ref']) ?>">Receipt</a></td>
      </tr>
    <?php endforeach; ?>

    <?php if (!$upcomingRentals): ?>
      <tr>
        <td colspan="5" class="mute">No upcoming rentals.</td>
      </tr>
    <?php endif; ?>
  </table>
</div>

<?php if (!$stats['Venues']): ?>
  <p style="margin-top:16px">
    <a class="btn" href="manager_courts.php">Create your first venue</a>
  </p>
<?php endif; ?>

<?php render_footer(); ?>
