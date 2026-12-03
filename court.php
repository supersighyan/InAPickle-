<?php
require 'inc/bootstrap.php';

$courtId = (int) ($_GET['id'] ?? 0);
$court = db_one(
    'SELECT c.*, v.name AS venue, v.location, v.description, v.photo AS vphoto
     FROM courts c
     JOIN venues v ON v.id = c.venue_id
     WHERE c.id = ?',
    [$courtId]
);

if (!$court) {
    http_response_code(404);
    exit('Court not found.');
}

$date = sanitize_date($_GET['date'] ?? '');
$hours = get_court_hours($court, $date);
$statusLabels = [
    'booked'   => 'Booked',
    'blocked'  => 'Unavailable',
    'openplay' => 'Open play',
    'past'     => 'Past',
];

$user = current_user();
$coverPhoto = $court['photo'] ?: $court['vphoto'];

render_header($court['name']);
?>

<p><a href="venue.php?id=<?= (int) $court['venue_id'] ?>">← <?= esc($court['venue']) ?></a></p>

<div class="cover">
  <?= render_photo($coverPhoto, 'cover-img', $court['name']) ?>
  <div class="cap">
    <h1><?= esc($court['name']) ?></h1>
    <div class="mute">📍 <?= esc($court['venue']) ?> · <?= esc($court['location']) ?></div>
  </div>
</div>

<div class="split">
  <div class="card">
    <b>Pick a date</b>
    <div class="chips">
      <?php for ($i = 0; $i < 7; $i++): ?>
        <?php $day = date('Y-m-d', strtotime("+$i day")); ?>
        <a class="chip<?= $day === $date ? ' on' : '' ?>" href="court.php?id=<?= (int) $court['id'] ?>&date=<?= $day ?>">
          <?= date('D j', strtotime($day)) ?>
        </a>
      <?php endfor; ?>
      <form method="get" class="inline">
        <input type="hidden" name="id" value="<?= (int) $court['id'] ?>">
        <input type="date" name="date" value="<?= esc($date) ?>" min="<?= date('Y-m-d') ?>" onchange="this.form.submit()" style="width:auto">
      </form>
    </div>

    <form method="post" action="book.php" data-price="<?= esc($court['price_per_hour']) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="court_id" value="<?= (int) $court['id'] ?>">
      <input type="hidden" name="date" value="<?= esc($date) ?>">
      <b><?= esc(format_date($date)) ?></b> <span class="mute">— tap one or more hours</span>

      <div class="slots">
        <?php foreach ($hours as $hour => $status): ?>
          <?php if ($status === 'free'): ?>
            <label class="slot">
              <input type="checkbox" name="hours[]" value="<?= (int) $hour ?>">
              <?= format_hour($hour) ?>
            </label>
          <?php else: ?>
            <span class="slot off">
              <?= format_hour($hour) ?>
              <small><?= $statusLabels[$status] ?></small>
            </span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <?php if (!$user): ?>
        <a class="btn cta" href="login.php">Log in to book</a>
      <?php elseif ($user['role'] !== 'player'): ?>
        <p class="mute">Manager accounts can’t book courts. Use <a href="manager_rentals.php">Rentals</a> to add a walk-in.</p>
      <?php else: ?>
        <div class="row">
          <div><span id="count">0</span> hour(s) · <span class="total" id="total">₱0.00</span></div>
          <button class="cta" type="submit" disabled>Review booking</button>
        </div>
      <?php endif; ?>
    </form>
  </div>

  <aside class="card">
    <span class="price"><?= esc(format_money($court['price_per_hour'])) ?>/hr</span>
    <p><b>Open daily</b><br><?= esc(format_hour_range($court['open_hour'], $court['close_hour'])) ?></p>
    <p><b><?= esc($court['venue']) ?></b><br><span class="mute"><?= esc($court['location']) ?></span></p>
    <?php if ($court['description']): ?>
      <p class="mute"><?= esc($court['description']) ?></p>
    <?php endif; ?>
    <a href="venue.php?id=<?= (int) $court['venue_id'] ?>">See all courts at this venue →</a>
  </aside>
</div>

<?php render_footer(); ?>
