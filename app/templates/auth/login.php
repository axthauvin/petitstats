<?php
/**
 * @var string $error
 * @var string $email what was typed before a failed attempt
 */

use Petitstats\Auth\Csrf;

?>
<div class="auth-form">
    <h1>Welcome back</h1>
    <p>Enter your email and password to open your dashboard.</p>
    <?php if ($error): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <?= Csrf::field() ?>
        <label>Email address
            <input required type="email" name="email" autocomplete="email" placeholder="you@example.com" value="<?= htmlspecialchars($email) ?>"<?= $email === '' ? ' autofocus' : '' ?>>
        </label>
        <label>Password
            <span class="password-input">
                <input required type="password" name="password" autocomplete="current-password" placeholder="Enter your password"<?= $email === '' ? '' : ' autofocus' ?>>
                <button type="button" class="password-toggle" aria-label="Show password" title="Show password"></button>
            </span>
        </label>
        <button type="submit">Sign in</button>
    </form>
</div>
<footer class="auth-footer">
    <span>Open source web analytics</span>
    <a href="https://github.com/axthauvin/petitstats" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5a12 12 0 0 0-3.8 23.4c.6.1.8-.3.8-.6v-2.1c-3.3.7-4-1.6-4-1.6-.6-1.4-1.4-1.8-1.4-1.8-1.1-.7.1-.7.1-.7 1.2.1 1.9 1.2 1.9 1.2 1.1 1.8 2.8 1.3 3.5 1 .1-.8.4-1.3.8-1.6-2.7-.3-5.5-1.3-5.5-5.9 0-1.3.5-2.4 1.2-3.2-.1-.3-.5-1.5.1-3.2 0 0 1-.3 3.3 1.2a11.5 11.5 0 0 1 6 0C17.3 5 18.3 5.3 18.300 5.3c.7 1.7.3 2.9.1 3.2.8.8 1.2 1.9 1.2 3.2 0 4.6-2.8 5.6-5.5 5.9.4.4.8 1.1.8 2.2v3.3c0 .3.2.7.8.6A12 12 0 0 0 12 .5Z"/></svg>GitHub</a>
</footer>
