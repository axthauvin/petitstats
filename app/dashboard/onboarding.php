<?php

declare(strict_types=1);

use Petitstats\Auth\Auth;
use Petitstats\Auth\Csrf;
use Petitstats\Database\DatabaseConfig;
use Petitstats\Http\Asset;
use Petitstats\Http\View;
use Petitstats\Sites\SiteRegistry;

require_once __DIR__ . '/../vendor/autoload.php';
Auth::startSession();
$step = (string) ($_GET['step'] ?? 'welcome');
if (!in_array($step, ['welcome', 'account', 'database', 'website', 'install'], true)) {
    $step = 'welcome';
}
$accountExists = Auth::hasDatabase();
$user = $accountExists ? Auth::user() : null;
if ($step === 'welcome' && $user) {
    header('Location: /dashboard/');
    exit;
}
// Until the first account exists, only the two steps that lead to it are open. Then only to an administrator.
if ($accountExists ? ($user['role'] ?? '') !== 'admin' : !in_array($step, ['welcome', 'account'], true)) {
    header('Location: /dashboard/login.php');
    exit;
}
// The website added during this onboarding, kept in the links so that going back finds it again.
$site = isset($_GET['site']) ? SiteRegistry::find((string) $_GET['site']) : null;
$stepUrl = static fn(string $step, ?array $site): string => '/dashboard/onboarding.php?step=' . $step . ($site ? '&site=' . rawurlencode((string) $site['id']) : '');
$error = '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($isPost && !Csrf::isValid()) {
    $error = 'This page expired. Please try again.';
    $isPost = false;
}
$email = trim(strtolower((string) ($_POST['email'] ?? '')));
if ($isPost && $step === 'account' && !$accountExists) {
    $password = (string) ($_POST['password'] ?? '');
    if (!Auth::validEmail($email)) {
        $error = 'Enter a valid email address.';
    } elseif ($passwordError = Auth::passwordError($password)) {
        $error = $passwordError;
    } else {
        Auth::loginById(Auth::createUser($email, $password, 'admin'));
        header('Location: /dashboard/onboarding.php?step=database');
        exit;
    }
}
if ($isPost && $step === 'database') {
    try {
        DatabaseConfig::save([
            'driver' => $_POST['driver'] ?? 'sqlite',
            'host' => $_POST['host'] ?? '',
            'port' => $_POST['port'] ?? 3306,
            'database' => $_POST['database'] ?? '',
            'username' => $_POST['username'] ?? '',
            'password' => $_POST['password'] ?? '',
            'create_database' => !empty($_POST['create_database']),
        ]);
        // Someone who comes back to this step later already has websites.
        header('Location: ' . (!$site && SiteRegistry::all() ? '/dashboard/#websites' : $stepUrl('website', $site)));
        exit;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}
$domain = trim((string) ($_POST['domain'] ?? $site['domain'] ?? ''));
$name = trim((string) ($_POST['name'] ?? $site['name'] ?? ''));
if ($isPost && $step === 'website') {
    $host = SiteRegistry::normalizeHost($domain);
    if (!SiteRegistry::isHost($host)) {
        $error = 'Enter the domain of your website, for example example.com.';
    } else {
        try {
            $known = SiteRegistry::findByHost($host);
            if ($site && (!$known || $known['id'] === $site['id'])) {
                // Back from the tag to correct the website: it changes, no second one is created.
                $site = SiteRegistry::update($site['id'], ['name' => $name ?: $host] + ($known ? [] : ['domain' => $host, 'allowed_domains' => [$host]]));
            } else {
                $site = $known ?? SiteRegistry::create(SiteRegistry::availableId($name ?: $host), $name ?: $host, $host);
            }
            header('Location: ' . $stepUrl('install', $site));
            exit;
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
    }
}
if ($step === 'install' && !$site) {
    header('Location: /dashboard/onboarding.php?step=website');
    exit;
}
$server = $isPost ? $_POST : DatabaseConfig::load();
$databaseDriver = in_array($server['driver'] ?? '', ['mysql', 'mariadb'], true) ? $server['driver'] : 'sqlite';
$scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$scripts = [
    'account' => ['password-strength.js'],
    'database' => ['onboarding-database.js'],
    'website' => ['onboarding-website.js'],
    'install' => ['clipboard.js', 'onboarding-install.js'],
];
echo View::render('auth/onboarding', [
    'title' => 'Set up Petitstats',
    'step' => $step,
    'error' => $error,
    'email' => $email,
    'account' => $user['email'] ?? null,
    'back' => match ($step) {
        'account' => $accountExists ? null : '/dashboard/onboarding.php',
        'database' => $stepUrl('account', $site),
        'website' => $stepUrl('database', $site),
        'install' => $stepUrl('website', $site),
        default => null,
    },
    'next' => $stepUrl('database', $site),
    'databaseDriver' => $databaseDriver,
    'databaseStage' => $error !== '' && $databaseDriver !== 'sqlite' ? 'config' : 'choice',
    // Values to fill the server form back in, after a failed connection test or when coming back.
    'server' => [
        'host' => (string) ($server['host'] ?? ''),
        'port' => (string) ($server['port'] ?? '3306'),
        'database' => (string) ($server['database'] ?? ''),
        'username' => (string) ($server['username'] ?? ''),
        'create_database' => !$isPost || !empty($_POST['create_database']),
    ],
    'domain' => $domain,
    'name' => $name,
    'site' => $site,
    'snippet' => $site ? SiteRegistry::trackingSnippet($site, $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/petitstats.js') : '',
    'bodyClass' => 'onboarding',
    'styles' => [Asset::url('/dashboard/src/assets/css/code-block.css'), Asset::url('/dashboard/src/assets/css/onboarding.css')],
    'scripts' => array_map(static fn(string $script): string => Asset::url('/dashboard/src/assets/js/' . $script), $scripts[$step] ?? []),
], 'layouts/auth');
