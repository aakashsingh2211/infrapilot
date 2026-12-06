<div class="panel auth-card">
  <h2>Choose a new password</h2>
  <?php if (!$valid): ?>
    <p class="lead">This reset link is invalid or has expired.</p>
    <a class="btn" href="<?= e(url('/forgot-password')) ?>">Request a new link</a>
  <?php else: ?>
    <p class="lead">At least 10 characters, including a letter and a number.</p>
    <?php if (!empty($_GET['e']) && is_string($_GET['e'])): ?><div class="flash flash-error"><?= e($_GET['e']) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('/reset-password')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="field"><label for="password">New password</label><input type="password" id="password" name="password" required minlength="10" autocomplete="new-password"></div>
      <div class="field"><label for="password_confirm">Confirm password</label><input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"></div>
      <button class="btn" type="submit">Update password</button>
    </form>
  <?php endif; ?>
</div>
