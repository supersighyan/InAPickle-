<?php
require 'inc/bootstrap.php';
require_role('manager');

$userId = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'venue') {
            $name = trim($_POST['name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if ($name === '' || $location === '') {
                throw new RuntimeException('Venue name and location are required.');
            }

            $newPhoto = save_uploaded_image($_FILES['photo'] ?? null, 'venue');

            if ($id > 0) {
                $existing = db_one('SELECT photo FROM venues WHERE id = ? AND manager_id = ?', [$id, $userId]);
                if (!$existing) {
                    throw new RuntimeException('Venue not found.');
                }

                $photo = $newPhoto ?? (!empty($_POST['remove_photo']) ? null : $existing['photo']);
                db_query(
                    'UPDATE venues SET name = ?, location = ?, description = ?, photo = ? WHERE id = ? AND manager_id = ?',
                    [$name, $location, $description, $photo, $id, $userId]
                );

                if ($photo !== $existing['photo']) {
                    delete_uploaded_image($existing['photo']);
                }
            } else {
                db_query(
                    'INSERT INTO venues (manager_id, name, location, description, photo) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $name, $location, $description, $newPhoto]
                );
            }

            set_flash('Venue saved.');
        } elseif ($action === 'del_venue') {
            $courtPhotos = array_column(
                db_all('SELECT photo FROM courts WHERE venue_id = ? AND photo IS NOT NULL', [$id]),
                'photo'
            );
            $venueRow = db_one('SELECT photo FROM venues WHERE id = ? AND manager_id = ?', [$id, $userId]);

            db_query('DELETE FROM venues WHERE id = ? AND manager_id = ?', [$id, $userId]);

            if ($venueRow) {
                $courtPhotos[] = $venueRow['photo'];
                foreach ($courtPhotos as $file) {
                    delete_uploaded_image($file);
                }
            }

            set_flash('Venue deleted.');
        } elseif ($action === 'court') {
            $venueId = (int) ($_POST['venue_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $price = (float) ($_POST['price'] ?? 0);
            $openHour = (int) ($_POST['open_hour'] ?? 0);
            $closeHour = (int) ($_POST['close_hour'] ?? 0);

            if (!db_one('SELECT id FROM venues WHERE id = ? AND manager_id = ?', [$venueId, $userId])) {
                throw new RuntimeException('Choose one of your venues.');
            }

            if ($name === '' || $price < 0 || $openHour < 0 || $closeHour > 24 || $closeHour <= $openHour) {
                throw new RuntimeException('Check the court name, price and operating hours.');
            }

            $newPhoto = save_uploaded_image($_FILES['photo'] ?? null, 'court');

            if ($id > 0) {
                $existing = get_manager_court($id);
                if (!$existing) {
                    throw new RuntimeException('Court not found.');
                }

                $photo = $newPhoto ?? (!empty($_POST['remove_photo']) ? null : $existing['photo']);
                db_query(
                    "UPDATE courts
                     SET venue_id = ?, name = ?, sport = 'Pickleball', price_per_hour = ?, open_hour = ?, close_hour = ?, photo = ?
                     WHERE id = ?",
                    [$venueId, $name, $price, $openHour, $closeHour, $photo, $id]
                );

                if ($photo !== $existing['photo']) {
                    delete_uploaded_image($existing['photo']);
                }
            } else {
                db_query(
                    "INSERT INTO courts (venue_id, name, sport, price_per_hour, open_hour, close_hour, photo)
                     VALUES (?, ?, 'Pickleball', ?, ?, ?, ?)",
                    [$venueId, $name, $price, $openHour, $closeHour, $newPhoto]
                );
            }

            set_flash('Court saved.');
        } elseif ($action === 'del_court') {
            $existing = get_manager_court($id);
            db_query(
                'DELETE c FROM courts c JOIN venues v ON v.id = c.venue_id WHERE c.id = ? AND v.manager_id = ?',
                [$id, $userId]
            );
            if ($existing) {
                delete_uploaded_image($existing['photo']);
            }
            set_flash('Court deleted.');
        }
    } catch (RuntimeException $ex) {
        set_flash($ex->getMessage(), 'err');
    } catch (PDOException $ex) {
        set_flash('Can’t delete: it still has bookings or open play sessions linked to it.', 'err');
    }

    redirect('manager_courts.php');
}

$venues = db_all('SELECT * FROM venues WHERE manager_id = ? ORDER BY name', [$userId]);
$editVenue = isset($_GET['venue'])
    ? db_one('SELECT * FROM venues WHERE id = ? AND manager_id = ?', [(int) $_GET['venue'], $userId])
    : null;
$editCourt = isset($_GET['court'])
    ? get_manager_court((int) $_GET['court'])
    : null;

render_header('Venues & courts');
?>

<h1>Venues &amp; court photos</h1>

<div class="grid">
  <div class="card">
    <h3><?= $editVenue ? 'Edit venue' : 'Add venue' ?></h3>
    <form method="post" enctype="multipart/form-data" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="venue">
      <input type="hidden" name="id" value="<?= (int) ($editVenue['id'] ?? 0) ?>">
      <label>
        Venue name
        <input name="name" required value="<?= esc($editVenue['name'] ?? '') ?>">
      </label>
      <label>
        Location
        <input name="location" required value="<?= esc($editVenue['location'] ?? '') ?>" placeholder="City / address">
      </label>
      <label>
        Description
        <textarea name="description"><?= esc($editVenue['description'] ?? '') ?></textarea>
      </label>
      <label>
        Cover photo
        <input type="file" name="photo" accept="image/*">
        <span class="mute">Landscape JPG/PNG/WebP, up to 4 MB.</span>
      </label>
      <?php if (!empty($editVenue['photo'])): ?>
        <div>
          <?= render_photo($editVenue['photo'], 'thumb') ?>
          <label class="checks" style="display:inline-flex">
            <input type="checkbox" name="remove_photo" value="1"> Remove current photo
          </label>
        </div>
      <?php endif; ?>
      <div>
        <button class="pri">Save venue</button>
        <?php if ($editVenue): ?>
          <a href="manager_courts.php">Cancel</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="card">
    <h3><?= $editCourt ? 'Edit court' : 'Add pickleball court' ?></h3>
    <?php if (!$venues): ?>
      <p class="mute">Create a venue first.</p>
    <?php else: ?>
      <form method="post" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="court">
        <input type="hidden" name="id" value="<?= (int) ($editCourt['id'] ?? 0) ?>">
        <label>
          Venue
          <select name="venue_id">
            <?= select_options(array_column($venues, 'name', 'id'), $editCourt['venue_id'] ?? ($editVenue['id'] ?? null)) ?>
          </select>
        </label>
        <label>
          Court name
          <input name="name" required value="<?= esc($editCourt['name'] ?? '') ?>" placeholder="Court 1 (Indoor)">
        </label>
        <div class="row">
          <label>
            Price per hour (₱)
            <input type="number" step="0.01" min="0" name="price" required value="<?= esc($editCourt['price_per_hour'] ?? '') ?>">
          </label>
          <label>
            Opens
            <select name="open_hour"><?= hour_options(0, 23, $editCourt['open_hour'] ?? 6) ?></select>
          </label>
          <label>
            Closes
            <select name="close_hour"><?= hour_options(1, 24, $editCourt['close_hour'] ?? 22) ?></select>
          </label>
        </div>
        <label>
          Court photo
          <input type="file" name="photo" accept="image/*">
          <span class="mute">Optional — falls back to the venue cover photo.</span>
        </label>
        <?php if (!empty($editCourt['photo'])): ?>
          <div>
            <?= render_photo($editCourt['photo'], 'thumb') ?>
            <label class="checks" style="display:inline-flex">
              <input type="checkbox" name="remove_photo" value="1"> Remove current photo
            </label>
          </div>
        <?php endif; ?>
        <div>
          <button class="pri">Save court</button>
          <?php if ($editCourt): ?>
            <a href="manager_courts.php">Cancel</a>
          <?php endif; ?>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php foreach ($venues as $venue): ?>
  <?php $venueCourts = db_all('SELECT * FROM courts WHERE venue_id = ? ORDER BY name', [$venue['id']]); ?>
  <h2>
    <?= render_photo($venue['photo'], 'thumb', $venue['name']) ?>
    <?= esc($venue['name']) ?>
    <span class="mute">· <?= esc($venue['location']) ?></span>
    <a href="?venue=<?= (int) $venue['id'] ?>" style="font-size:.85rem">Edit</a>
    <a href="venue.php?id=<?= (int) $venue['id'] ?>" style="font-size:.85rem">View public page</a>
    <form method="post" class="inline" data-confirm="Delete this venue and all its courts?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="del_venue">
      <input type="hidden" name="id" value="<?= (int) $venue['id'] ?>">
      <button class="link" style="color:#b42318;font-size:.85rem">Delete</button>
    </form>
  </h2>

  <div class="table-wrap">
    <table>
      <tr>
        <th>Photo</th>
        <th>Court</th>
        <th>Rate</th>
        <th>Hours</th>
        <th></th>
      </tr>
      <?php foreach ($venueCourts as $court): ?>
        <tr>
          <td><?= render_photo($court['photo'] ?: $venue['photo'], 'thumb', $court['name']) ?></td>
          <td><?= esc($court['name']) ?></td>
          <td><?= format_money($court['price_per_hour']) ?>/hr</td>
          <td><?= esc(format_hour_range($court['open_hour'], $court['close_hour'])) ?></td>
          <td>
            <a href="?court=<?= (int) $court['id'] ?>">Edit</a>
            <form method="post" class="inline" data-confirm="Delete this court?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="del_court">
              <input type="hidden" name="id" value="<?= (int) $court['id'] ?>">
              <button class="link" style="color:#b42318">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endforeach; ?>

<?php render_footer(); ?>
