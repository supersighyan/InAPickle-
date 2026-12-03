<?php
require 'inc/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $user = db_one('SELECT * FROM users WHERE email = ?', [$email]);
    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        redirect($user['role'] === 'manager' ? 'manager.php' : 'index.php');
    }

    $error = 'Incorrect email or password.';
}

render_header('Log in', 'auth');
?>

<div class="auth-card">
  <div class="logo">🏓</div>
  <h1>Welcome back</h1>
  <p class="mute">Log in to book courts and join open play.</p>
  <?= render_flash() ?>
  <?php if ($error !== ''): ?>
    <div class="flash err"><?= esc($error) ?></div>
  <?php endif; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label>
      Email
      <input type="email" name="email" required autofocus>
    </label>
    <label>
      Password
      <input type="password" name="password" required>
    </label>
    <button class="cta">Log in</button>
  </form>
  <p class="mute" style="margin-bottom:0">No account? <a href="register.php">Sign up</a></p>
  <div class="demo">Demo: <b>player@demo.test</b> or <b>manager@demo.test</b> · password <b>password</b></div>
</div>

<?php render_footer(); ?>
