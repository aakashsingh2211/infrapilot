<div class="panel auth-card">
  <h2>Reset your password</h2>
  <p class="lead">Enter your account email and we'll send a reset link valid for one hour.</p>
  <?php if (!$smtp): ?>
    <div class="flash flash-warning">Email is not configured on this server yet. Ask an administrator to reset your password, or run <code>php bin/reset-password.php</code> on the server.</div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('/forgot-password')) ?>">
    <?= csrf_field() ?>
    <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" required autofocus></div>
    <button class="btn" type="submit">Send reset link</button>
  </form>
  <p class="small"><a href="<?= e(url('/login')) ?>">Back to sign in</a></p>
</div>
