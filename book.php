<?php
require 'inc/bootstrap.php';
require_role('player');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$courtId = (int) ($_POST['court_id'] ?? 0);
$court = db_one(
    'SELECT c.*, v.name AS venue, v.location
     FROM courts c
     JOIN venues v ON v.id = c.venue_id
     WHERE c.id = ?',
    [$courtId]
);

if (!$court) {
    redirect('index.php');
}

$date = sanitize_date($_POST['date'] ?? '');
$selectedHours = array_values(array_unique(array_map('intval', (array) ($_POST['hours'] ?? []))));
sort($selectedHours);

$backUrl = 'court.php?id=' . $court['id'] . '&date=' . $date;

if (!$selectedHours) {
    set_flash('Select at least one hour.', 'err');
    redirect($backUrl);
}

$availability = get_court_hours($court, $date);
foreach ($selectedHours as $hour) {
    if (($availability[$hour] ?? '') !== 'free') {
        set_flash('Some selected hours are no longer available.', 'err');
        redirect($backUrl);
    }
}

$total = count($selectedHours) * $court['price_per_hour'];

if (isset($_POST['confirm'])) {
    $ref = generate_ref('CB');
    $pdo = get_db();

    try {
        $pdo->beginTransaction();
        foreach ($selectedHours as $hour) {
            db_query(
                'INSERT INTO bookings (ref, user_id, court_id, booking_date, hour, price) VALUES (?, ?, ?, ?, ?, ?)',
                [$ref, current_user()['id'], $court['id'], $date, $hour, $court['price_per_hour']]
            );
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('Sorry, one of those hours was just taken. Please pick again.', 'err');
        redirect($backUrl);
    }

    set_flash('Booking confirmed!');
    redirect('receipt.php?ref=' . $ref);
}

render_header('Confirm booking');
?>

<div class="card receipt">
  <h1>Confirm your booking</h1>
  <dl>
    <dt>Court</dt>
    <dd><?= esc($court['name']) ?> (<?= esc($court['sport']) ?>)</dd>
    <dt>Venue</dt>
    <dd><?= esc($court['venue']) ?>, <?= esc($court['location']) ?></dd>
    <dt>Date</dt>
    <dd><?= esc(format_date($date)) ?></dd>
    <dt>Hours</dt>
    <dd>
      <?php foreach ($selectedHours as $hour): ?>
        <?= esc(format_hour_range($hour, $hour + 1)) ?><br>
      <?php endforeach; ?>
    </dd>
    <dt>Rate</dt>
    <dd><?= format_money($court['price_per_hour']) ?> × <?= count($selectedHours) ?></dd>
    <dt>Total</dt>
    <dd class="total"><?= format_money($total) ?></dd>
  </dl>
  <p class="mute">Payment is collected at the venue.</p>

  <form method="post" class="row">
    <?= csrf_field() ?>
    <input type="hidden" name="confirm" value="1">
    <input type="hidden" name="court_id" value="<?= (int) $court['id'] ?>">
    <input type="hidden" name="date" value="<?= esc($date) ?>">
    <?php foreach ($selectedHours as $hour): ?>
      <input type="hidden" name="hours[]" value="<?= (int) $hour ?>">
    <?php endforeach; ?>
    <button class="cta">Confirm booking</button>
    <a class="btn" style="background:#fff;color:inherit;border-color:#e5e7eb;text-align:center" href="<?= esc($backUrl) ?>">Back</a>
  </form>
</div>

<?php render_footer(); ?>
