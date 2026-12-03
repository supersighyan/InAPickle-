<?php
require 'inc/bootstrap.php';
require_login();

$ref = $_GET['ref'] ?? '';
$user = current_user();

render_header('Receipt');

if (str_starts_with($ref, 'CB-')) {
    $rows = db_all(
        'SELECT b.*, c.name AS court, c.sport, v.name AS venue, v.location, v.manager_id, us.name AS pname
         FROM bookings b
         JOIN courts c ON c.id = b.court_id
         JOIN venues v ON v.id = c.venue_id
         LEFT JOIN users us ON us.id = b.user_id
         WHERE b.ref = ?
         ORDER BY b.hour',
        [$ref]
    );

    $allowed = $rows && ($rows[0]['user_id'] == $user['id'] || $rows[0]['manager_id'] == $user['id']);
    if (!$allowed) {
        echo '<p>Receipt not found.</p>';
        render_footer();
        exit;
    }

    $first = $rows[0];
    $total = array_sum(array_column($rows, 'price'));
    $backHref = ($user['role'] === 'manager') ? 'manager_rentals.php' : 'dashboard.php';
    ?>
    <div class="card receipt">
      <h1>Court booking receipt</h1>
      <dl>
        <dt>Reference</dt>
        <dd><?= esc($ref) ?></dd>
        <dt>Status</dt>
        <dd><span class="badge <?= $first['status'] === 'cancelled' ? 'cancelled' : '' ?>"><?= esc($first['status']) ?></span></dd>
        <dt>Customer</dt>
        <dd><?= esc($first['pname'] ?? $first['guest_name'] ?? 'Guest') ?></dd>
        <dt>Court</dt>
        <dd><?= esc($first['court']) ?> (<?= esc($first['sport']) ?>)</dd>
        <dt>Venue</dt>
        <dd><?= esc($first['venue']) ?>, <?= esc($first['location']) ?></dd>
        <dt>Date</dt>
        <dd><?= esc(format_date($first['booking_date'])) ?></dd>
        <dt>Hours</dt>
        <dd>
          <?php foreach ($rows as $row): ?>
            <?= esc(format_hour_range($row['hour'], $row['hour'] + 1)) ?> — <?= format_money($row['price']) ?><br>
          <?php endforeach; ?>
        </dd>
        <dt>Total</dt>
        <dd class="total"><?= format_money($total) ?></dd>
        <dt>Booked on</dt>
        <dd><?= esc($first['created_at']) ?></dd>
      </dl>
      <p class="noprint">
        <button onclick="print()">Print</button>
        <a href="<?= $backHref ?>">Back</a>
      </p>
    </div>
    <?php
} elseif (str_starts_with($ref, 'OP-')) {
    $reg = db_one(
        'SELECT g.*, o.title, o.sport, o.play_date, o.start_hour, o.end_hour, o.price_per_slot,
                c.name AS court, v.name AS venue, v.location, v.manager_id, us.name AS pname
         FROM open_play_regs g
         JOIN open_plays o ON o.id = g.open_play_id
         JOIN courts c ON c.id = o.court_id
         JOIN venues v ON v.id = c.venue_id
         JOIN users us ON us.id = g.user_id
         WHERE g.ref = ?',
        [$ref]
    );

    $allowed = $reg && ($reg['user_id'] == $user['id'] || $reg['manager_id'] == $user['id']);
    if (!$allowed) {
        echo '<p>Receipt not found.</p>';
        render_footer();
        exit;
    }
    ?>
    <div class="card receipt">
      <h1>Open play receipt</h1>
      <dl>
        <dt>Reference</dt>
        <dd><?= esc($ref) ?></dd>
        <dt>Status</dt>
        <dd><span class="badge <?= $reg['status'] === 'cancelled' ? 'cancelled' : '' ?>"><?= esc($reg['status']) ?></span></dd>
        <dt>Player</dt>
        <dd><?= esc($reg['pname']) ?></dd>
        <dt>Session</dt>
        <dd><?= esc($reg['title']) ?> (<?= esc($reg['sport']) ?>)</dd>
        <dt>Venue</dt>
        <dd><?= esc($reg['venue']) ?> · <?= esc($reg['court']) ?>, <?= esc($reg['location']) ?></dd>
        <dt>When</dt>
        <dd><?= esc(format_date($reg['play_date'])) ?>, <?= esc(format_hour_range($reg['start_hour'], $reg['end_hour'])) ?></dd>
        <dt>Slots</dt>
        <dd><?= (int) $reg['slots'] ?> × <?= format_money($reg['price_per_slot']) ?></dd>
        <dt>Total</dt>
        <dd class="total"><?= format_money($reg['amount']) ?></dd>
        <dt>Joined on</dt>
        <dd><?= esc($reg['created_at']) ?></dd>
      </dl>
      <p class="noprint">
        <button onclick="print()">Print</button>
        <a href="dashboard.php">Back</a>
      </p>
    </div>
    <?php
} else {
    echo '<p>Receipt not found.</p>';
}

render_footer();
