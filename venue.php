<?php
require 'inc/bootstrap.php';

$venueId = (int) ($_GET['id'] ?? 0);
$venue = db_one('SELECT * FROM venues WHERE id = ?', [$venueId]);
if (!$venue) {
    http_response_code(404);
    exit('Venue not found.');
}

$today = date('Y-m-d');
$currentHour = (int) date('G');

$courts = db_all('SELECT * FROM courts WHERE venue_id = ? ORDER BY name', [$venue['id']]);
$openPlays = db_all(
    'SELECT o.*, c.name AS court,
        (SELECT COALESCE(SUM(slots), 0) FROM open_play_regs g WHERE g.open_play_id = o.id AND g.active = 1) AS taken
     FROM open_plays o
     JOIN courts c ON c.id = o.court_id
     WHERE c.venue_id = ? AND (o.play_date > ? OR (o.play_date = ? AND o.end_hour > ?))
     ORDER BY o.play_date, o.start_hour
     LIMIT 6',
    [$venue['id'], $today, $today, $currentHour]
);

render_header($venue['name']);
?>

<p><a href="index.php">← All courts</a></p>

<div class="cover">
  <?= render_photo($venue['photo'], 'cover-img', $venue['name']) ?>
  <div class="cap">
    <h1><?= esc($venue['name']) ?></h1>
    <div class="mute">📍 <?= esc($venue['location']) ?> · <?= count($courts) ?> pickleball court<?= count($courts) === 1 ? '' : 's' ?></div>
  </div>
</div>

<?php if ($venue['description']): ?>
  <p><?= nl2br(esc($venue['description'])) ?></p>
<?php endif; ?>

<h2>Courts</h2>
<div class="grid">
  <?php foreach ($courts as $court): ?>
    <?php
    $hours = get_court_hours($court, $today);
    $freeCount = 0;
    foreach ($hours as $status) {
        if ($status === 'free') {
            $freeCount++;
        }
    }
    $cardPhoto = $court['photo'] ?: $venue['photo'];
    ?>
    <div class="card media">
      <?= render_photo($cardPhoto, 'card-img', $court['name']) ?>
      <div class="card-body">
        <h3><?= esc($court['name']) ?></h3>
        <p style="margin:6px 0">
          <span class="price"><?= esc(format_money($court['price_per_hour'])) ?>/hr</span>
          <span class="mute"><?= esc(format_hour_range($court['open_hour'], $court['close_hour'])) ?></span><br>
          <span class="mute"><?= $freeCount ?> hour(s) still open today</span>
        </p>
        <div style="margin-top:auto">
          <a class="btn cta" href="court.php?id=<?= (int) $court['id'] ?>">Book this court</a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$courts): ?>
    <p class="mute">No courts listed yet.</p>
  <?php endif; ?>
</div>

<h2>Upcoming open play</h2>
<div class="table-wrap">
  <table>
    <tr>
      <th>Session</th>
      <th>When</th>
      <th>Court</th>
      <th>Slots left</th>
      <th></th>
    </tr>
    <?php foreach ($openPlays as $session): ?>
      <tr>
        <td>
          <b><?= esc($session['title']) ?></b><br>
          <span class="badge warn"><?= esc($session['skill_level']) ?></span>
        </td>
        <td>
          <?= esc(format_date($session['play_date'])) ?><br>
          <?= esc(format_hour_range($session['start_hour'], $session['end_hour'])) ?>
        </td>
        <td><?= esc($session['court']) ?></td>
        <td><?= (int) ($session['max_slots'] - $session['taken']) ?> / <?= (int) $session['max_slots'] ?></td>
        <td><a href="open_plays.php?venue=<?= (int) $venue['id'] ?>#op<?= (int) $session['id'] ?>">View</a></td>
      </tr>
    <?php endforeach; ?>

    <?php if (!$openPlays): ?>
      <tr>
        <td colspan="5" class="mute">No upcoming sessions.</td>
      </tr>
    <?php endif; ?>
  </table>
</div>

<?php render_footer(); ?>
