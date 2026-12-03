<?php
require 'inc/bootstrap.php';
require_login();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $pickedSports = array_values(array_intersect(SPORT_OPTIONS, (array) ($_POST['preferred_sports'] ?? [])));
    $sports = implode(',', $pickedSports);
    if ($user['role'] === 'player' && in_array($_POST['skill_level'] ?? '', SKILL_LEVELS, true)) {
        $skillLevel = $_POST['skill_level'];
    } else {
        $skillLevel = $user['skill_level'];
    }

    $avatar = $user['avatar'];
    $error = '';

    if ($name === '') {
        $error = 'Name is required.';
    }

    $upload = $_FILES['avatar'] ?? null;
    if ($error === '' && $upload && $upload['error'] === UPLOAD_ERR_OK) {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        $ext = $allowedTypes[mime_content_type($upload['tmp_name'])] ?? null;

        if (!$ext || $upload['size'] > 2 * 1024 * 1024) {
            $error = 'Avatar must be a JPG, PNG or WebP under 2 MB.';
        } else {
            $avatar = 'u' . $user['id'] . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($upload['tmp_name'], __DIR__ . '/uploads/' . $avatar);
            delete_uploaded_image($user['avatar']);
        }
    }

    if ($error !== '') {
        set_flash($error, 'err');
    } else {
        db_query(
            'UPDATE users SET name = ?, phone = ?, preferred_sports = ?, skill_level = ?, avatar = ? WHERE id = ?',
            [$name, $phone, $sports, $skillLevel, $avatar, $user['id']]
        );
        set_flash('Profile saved.');
    }

    redirect('profile.php');
}

$selectedSports = array_filter(array_map('trim', explode(',', (string) $user['preferred_sports'])));

render_header('My profile');
?>

<h1>My profile</h1>

<div class="card">
  <form method="post" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <?= render_avatar($user, 72) ?>
      <label>
        Avatar (JPG/PNG/WebP, max 2 MB)
        <input type="file" name="avatar" accept="image/*">
      </label>
    </div>
    <div class="row">
      <label>
        Name
        <input name="name" required value="<?= esc($user['name']) ?>">
      </label>
      <label>
        Phone
        <input name="phone" value="<?= esc($user['phone']) ?>">
      </label>
    </div>
    <label>
      Email
      <input value="<?= esc($user['email']) ?>" disabled>
    </label>
    <div>
      <div style="font-weight:600;font-size:.85rem;margin-bottom:6px">Preferred sports</div>
      <div class="checks">
        <?php foreach (SPORT_OPTIONS as $sport): ?>
          <?php $checked = in_array($sport, $selectedSports, true) ? ' checked' : ''; ?>
          <label>
            <input type="checkbox" name="preferred_sports[]" value="<?= esc($sport) ?>"<?= $checked ?>>
            <?= esc($sport) ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($user['role'] === 'player'): ?>
      <label>
        Pickleball skill level
        <select name="skill_level"><?= list_options(SKILL_LEVELS, $user['skill_level']) ?></select>
      </label>
    <?php endif; ?>
    <div>
      <button class="pri">Save profile</button>
    </div>
  </form>
</div>

<?php render_footer(); ?>
