<?php
/**
 * Page around a single card: sign-in, invitation, onboarding and OAuth consent.
 *
 * @var string $title
 * @var string $content
 * @var string|null $cardClass
 * @var string|null $showcase template shown next to the card on wide screens
 * @var string|null $bodyClass
 * @var list<string>|null $styles
 * @var list<string>|null $scripts
 */

use Petitstats\Http\Asset;
use Petitstats\Http\View;

?><!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title><?= htmlspecialchars($title) ?></title>
        <link rel="icon" type="image/png" sizes="512x512" href="/favicon.png">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="apple-touch-icon" href="/favicon.png">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400..800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= Asset::url('/dashboard/src/assets/css/auth.css') ?>">
        <?php foreach ($styles ?? [] as $style): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($style) ?>">
        <?php endforeach; ?>
    </head>
    <body class="<?= htmlspecialchars($bodyClass ?? (isset($showcase) ? 'has-showcase' : '')) ?>">
        <main class="auth-card<?= isset($cardClass) ? ' ' . htmlspecialchars($cardClass) : '' ?>">
            <div class="auth-brand"><img src="/dashboard/src/assets/logo.svg" width="34" height="34" alt="">Petitstats</div>
            <?= $content ?>
        </main>
        <?= isset($showcase) ? View::render($showcase) : '' ?>
        <?php foreach ($scripts ?? [] as $script): ?>
            <script src="<?= htmlspecialchars($script) ?>"></script>
        <?php endforeach; ?>
    </body>
</html>
