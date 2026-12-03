<?php
require 'inc/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $role = (($_POST['role'] ?? '') === 'manager') ? 'manager' : 'player';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your name and a valid email.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif (db_one('SELECT id FROM users WHERE email = ?', [$email])) {
        $error = 'That email is already registered.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        db_query(
            'INSERT INTO users (name, email, password_hash, role, preferred_sports) VALUES (?, ?, ?, ?, ?)',
            [$name, $email, $hash, $role, 'Pickleball']
        );

        session_regenerate_id(true);
        $_SESSION['uid'] = (int) get_db()->lastInsertId();
        set_flash('Welcome! Set your skill level so others know who they’re playing with.');
        redirect('profile.php');
    }
}

render_header('Sign up', 'auth');
?>

<div class="auth-card">
  <div class="logo">🏓</div>
  <h1>Join In A Pickle</h1>
  <p class="mute">Create an account to book courts and play.</p>
  <?php if ($error !== ''): ?>
    <div class="flash err"><?= esc($error) ?></div>
  <?php endif; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label>
      Full name
      <input name="name" required value="<?= esc($_POST['name'] ?? '') ?>">
    </label>
    <label>
      Email
      <input type="email" name="email" required value="<?= esc($_POST['email'] ?? '') ?>">
    </label>
    <label>
      Password (8+ characters)
      <input type="password" name="password" required minlength="8">
    </label>
    <label>
      I am a
      <select name="role">
        <option value="player">Player — book courts &amp; join open play</option>
        <option value="manager">Court owner / venue manager</option>
      </select>
    </label>
    <button class="cta">Create account</button>
  </form>
  <p class="mute" style="margin-bottom:0">Already registered? <a href="login.php">Log in</a></p>
</div>

<?php render_footer(); ?>
