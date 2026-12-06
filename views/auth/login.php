<div class="panel auth-card">
  <h2>Sign in</h2>
  <p class="lead">Monitor and manage your infrastructure.</p>
  <form method="post" action="<?= e(url('/login')) ?>" autocomplete="on">
    <?= csrf_field() ?>
    <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= e(old($old, 'email')) ?>" required autofocus autocomplete="username"></div>
    <div class="field"><label for="password">Password</label><input type="password" id="password" name="password" required autocomplete="current-password"></div>
    <button class="btn" type="submit">Sign in</button>
  </form>
  <p class="small muted"><a href="<?= e(url('/forgot-password')) ?>">Forgot your password?</a></p>
</div>
