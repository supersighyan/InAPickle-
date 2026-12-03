<?php
require 'inc/bootstrap.php';

$query = trim($_GET['q'] ?? '');
$location = trim($_GET['loc'] ?? '');
$date = sanitize_date($_GET['date'] ?? '');

$sql = 'SELECT c.*, v.name AS venue, v.location, v.photo AS vphoto
        FROM courts c
        JOIN venues v ON v.id = c.venue_id
        WHERE 1';
$params = [];

if ($query !== '') {
    $sql .= ' AND (c.name LIKE ? OR v.name LIKE ?)';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
}

if ($location !== '') {
    $sql .= ' AND v.location LIKE ?';
    $params[] = '%' . $location . '%';
}

$sql .= ' ORDER BY v.name, c.name';
$courts = db_all($sql, $params);

$isSearching = ($query !== '' || $location !== '');
$venues = [];
if (!$isSearching) {
    $venues = db_all(
        'SELECT v.*,
            (SELECT COUNT(*) FROM courts c WHERE c.venue_id = v.id) AS court_count,
            (SELECT MIN(price_per_hour) FROM courts c WHERE c.venue_id = v.id) AS min_price
         FROM venues v
         ORDER BY v.name'
    );
}

ob_start();
?>
  <span class="tag">PICKLEBALL ONLY</span>
  <h1>Find a pickleball court near you</h1>
  <p>Reserve local courts by the hour, or jump into an open play game and meet your next doubles partner.</p>
  <form class="search stack" method="get">
    <div class="row">
      <label>
        Court or venue
        <input name="q" value="<?= esc($query) ?>" placeholder="e.g. Court A">
      </label>
      <label>
        Location
        <input name="loc" value="<?= esc($location) ?>" placeholder="e.g. Imus">
      </label>
      <label>
        Date
        <input type="date" name="date" value="<?= esc($date) ?>" min="<?= date('Y-m-d') ?>">
      </label>
      <button class="cta">Search courts</button>
    </div>
  </form>
<?php
$heroHtml = ob_get_clean();
render_header('Pickleball courts', '', $heroHtml);
?>

<?php if ($venues): ?>
<h2>Local venues</h2>
<div class="grid">
  <?php foreach ($venues as $venue): ?>
    <a class="card media card-link" href="venue.php?id=<?= (int) $venue['id'] ?>">
      <div class="imgwrap">
        <?= render_photo($venue['photo'], 'card-img', $venue['name']) ?>
        <?php if ($venue['min_price'] !== null): ?>
          <span class="price float">from <?= esc(format_money($venue['min_price'])) ?>/hr</span>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <h3><?= esc($venue['name']) ?></h3>
        <div class="mute">📍 <?= esc($venue['location']) ?></div>
        <div style="margin-top:6px">
          <span class="badge"><?= (int) $venue['court_count'] ?> court<?= $venue['court_count'] == 1 ? '' : 's' ?></span>
        </div>
      </div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<h2><?= count($courts) ?> court<?= count($courts) === 1 ? '' : 's' ?> · <?= esc(format_date($date)) ?></h2>
<div class="grid">
  <?php foreach ($courts as $court): ?>
    <?php
    $hours = get_court_hours($court, $date);
    $freeCount = 0;
    foreach ($hours as $status) {
        if ($status === 'free') {
            $freeCount++;
        }
    }
    $cardPhoto = $court['photo'] ?: $court['vphoto'];
    ?>
    <div class="card media">
      <div class="imgwrap">
        <?= render_photo($cardPhoto, 'card-img', $court['name']) ?>
        <span class="price float"><?= esc(format_money($court['price_per_hour'])) ?>/hr</span>
      </div>
      <div class="card-body">
        <h3><?= esc($court['name']) ?></h3>
        <div class="mute">
          <a href="venue.php?id=<?= (int) $court['venue_id'] ?>"><?= esc($court['venue']) ?></a> · <?= esc($court['location']) ?>
        </div>
        <p style="margin:8px 0">
          <span class="mute"><?= esc(format_hour_range($court['open_hour'], $court['close_hour'])) ?></span><br>
          <?php if ($freeCount > 0): ?>
            <span class="badge"><?= $freeCount ?> hour<?= $freeCount > 1 ? 's' : '' ?> open</span>
          <?php else: ?>
            <span class="badge cancelled">Fully booked</span>
          <?php endif; ?>
        </p>
        <div style="margin-top:auto">
          <a class="btn cta" href="court.php?id=<?= (int) $court['id'] ?>&date=<?= esc($date) ?>">View slots</a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$courts): ?>
    <p class="mute">No courts match your search.</p>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
