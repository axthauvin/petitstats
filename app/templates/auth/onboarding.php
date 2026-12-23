<?php
/**
 * First run: a welcome, the administrator, the storage, then the first website and its tracking tag.
 *
 * @var string $step "welcome", "account", "database", "website" or "install"
 * @var string $error
 * @var string $email
 * @var string|null $account email of the administrator, once created
 * @var string|null $back address of the previous step
 * @var string $next address of the step after the account
 * @var string $databaseDriver
 * @var string $databaseStage "choice" or "config"
 * @var array{host: string, port: string, database: string, username: string, create_database: bool} $server
 * @var string $domain
 * @var string $name
 * @var array<string, mixed>|null $site the website just created, on the "install" step
 * @var string $snippet
 */

use Petitstats\Auth\Csrf;
use Petitstats\Http\Docs;

$progress = ['Account', 'Storage', 'Website'];
$current = ['welcome' => null, 'account' => 0, 'database' => 1, 'website' => 2, 'install' => 2][$step];

// Logos from Simple Icons (simpleicons.org, CC0).
$logos = [
    'sqlite' => ['#003B57', 'M21.678.521c-1.032-.92-2.28-.55-3.513.544a8.71 8.71 0 0 0-.547.535c-2.109 2.237-4.066 6.38-4.674 9.544.237.48.422 1.093.544 1.561a13.044 13.044 0 0 1 .164.703s-.019-.071-.096-.296l-.05-.146a1.689 1.689 0 0 0-.033-.08c-.138-.32-.518-.995-.686-1.289-.143.423-.27.818-.376 1.176.484.884.778 2.4.778 2.4s-.025-.099-.147-.442c-.107-.303-.644-1.244-.772-1.464-.217.804-.304 1.346-.226 1.478.152.256.296.698.422 1.186.286 1.1.485 2.44.485 2.44l.017.224a22.41 22.41 0 0 0 .056 2.748c.095 1.146.273 2.13.5 2.657l.155-.084c-.334-1.038-.47-2.399-.41-3.967.09-2.398.642-5.29 1.661-8.304 1.723-4.55 4.113-8.201 6.3-9.945-1.993 1.8-4.692 7.63-5.5 9.788-.904 2.416-1.545 4.684-1.931 6.857.666-2.037 2.821-2.912 2.821-2.912s1.057-1.304 2.292-3.166c-.74.169-1.955.458-2.362.629-.6.251-.762.337-.762.337s1.945-1.184 3.613-1.72C21.695 7.9 24.195 2.767 21.678.521m-18.573.543A1.842 1.842 0 0 0 1.27 2.9v16.608a1.84 1.84 0 0 0 1.835 1.834h9.418a22.953 22.953 0 0 1-.052-2.707c-.006-.062-.011-.141-.016-.2a27.01 27.01 0 0 0-.473-2.378c-.121-.47-.275-.898-.369-1.057-.116-.197-.098-.31-.097-.432 0-.12.015-.245.037-.386a9.98 9.98 0 0 1 .234-1.045l.217-.028c-.017-.035-.014-.065-.031-.097l-.041-.381a32.8 32.8 0 0 1 .382-1.194l.2-.019c-.008-.016-.01-.038-.018-.053l-.043-.316c.63-3.28 2.587-7.443 4.8-9.791.066-.069.133-.128.198-.194Z'],
    'mysql' => ['#4479A1', 'M16.405 5.501c-.115 0-.193.014-.274.033v.013h.014c.054.104.146.18.214.273.054.107.1.214.154.32l.014-.015c.094-.066.14-.172.14-.333-.04-.047-.046-.094-.08-.14-.04-.067-.126-.1-.18-.153zM5.77 18.695h-.927a50.854 50.854 0 00-.27-4.41h-.008l-1.41 4.41H2.45l-1.4-4.41h-.01a72.892 72.892 0 00-.195 4.41H0c.055-1.966.192-3.81.41-5.53h1.15l1.335 4.064h.008l1.347-4.064h1.095c.242 2.015.384 3.86.428 5.53zm4.017-4.08c-.378 2.045-.876 3.533-1.492 4.46-.482.716-1.01 1.073-1.583 1.073-.153 0-.34-.046-.566-.138v-.494c.11.017.24.026.386.026.268 0 .483-.075.647-.222.197-.18.295-.382.295-.605 0-.155-.077-.47-.23-.944L6.23 14.615h.91l.727 2.36c.164.536.233.91.205 1.123.4-1.064.678-2.227.835-3.483zm12.325 4.08h-2.63v-5.53h.885v4.85h1.745zm-3.32.135l-1.016-.5c.09-.076.177-.158.255-.25.433-.506.648-1.258.648-2.253 0-1.83-.718-2.746-2.155-2.746-.704 0-1.254.232-1.65.697-.43.508-.646 1.256-.646 2.245 0 .972.19 1.686.574 2.14.35.41.877.615 1.583.615.264 0 .506-.033.725-.098l1.325.772.36-.622zM15.5 17.588c-.225-.36-.337-.94-.337-1.736 0-1.393.424-2.09 1.27-2.09.443 0 .77.167.977.5.224.362.336.936.336 1.723 0 1.404-.424 2.108-1.27 2.108-.445 0-.77-.167-.978-.5zm-1.658-.425c0 .47-.172.856-.516 1.156-.344.3-.803.45-1.384.45-.543 0-1.064-.172-1.573-.515l.237-.476c.438.22.833.328 1.19.328.332 0 .593-.073.783-.22a.754.754 0 00.3-.615c0-.33-.23-.61-.648-.845-.388-.213-1.163-.657-1.163-.657-.422-.307-.632-.636-.632-1.177 0-.45.157-.81.47-1.085.315-.278.72-.415 1.22-.415.512 0 .98.136 1.4.41l-.213.476a2.726 2.726 0 00-1.064-.23c-.283 0-.502.068-.654.206a.685.685 0 00-.248.524c0 .328.234.61.666.85.393.215 1.187.67 1.187.67.433.305.648.63.648 1.168zm9.382-5.852c-.535-.014-.95.04-1.297.188-.1.04-.26.04-.274.167.055.053.063.14.11.214.08.134.218.313.346.407.14.11.28.216.427.31.26.16.555.255.81.416.145.094.293.213.44.313.073.05.12.14.214.172v-.02c-.046-.06-.06-.147-.105-.214-.067-.067-.134-.127-.2-.193a3.223 3.223 0 00-.695-.675c-.214-.146-.682-.35-.77-.595l-.013-.014c.146-.013.32-.066.46-.106.227-.06.435-.047.67-.106.106-.027.213-.06.32-.094v-.06c-.12-.12-.21-.283-.334-.395a8.867 8.867 0 00-1.104-.823c-.21-.134-.476-.22-.697-.334-.08-.04-.214-.06-.26-.127-.12-.146-.19-.34-.275-.514a17.69 17.69 0 01-.547-1.163c-.12-.262-.193-.523-.34-.763-.69-1.137-1.437-1.826-2.586-2.5-.247-.14-.543-.2-.856-.274-.167-.008-.334-.02-.5-.027-.11-.047-.216-.174-.31-.235-.38-.24-1.364-.76-1.644-.072-.18.434.267.862.422 1.082.115.153.26.328.34.5.047.116.06.235.107.356.106.294.207.622.347.897.073.14.153.287.247.413.054.073.146.107.167.227-.094.136-.1.334-.154.5-.24.757-.146 1.693.194 2.25.107.166.362.534.703.393.3-.12.234-.5.32-.835.02-.08.007-.133.048-.187v.015c.094.188.188.367.274.555.206.328.566.668.867.895.16.12.287.328.487.402v-.02h-.015c-.043-.058-.1-.086-.154-.133a3.445 3.445 0 01-.35-.4 8.76 8.76 0 01-.747-1.218c-.11-.21-.202-.436-.29-.643-.04-.08-.04-.2-.107-.24-.1.146-.247.273-.32.453-.127.288-.14.642-.188 1.01-.027.007-.014 0-.027.014-.214-.052-.287-.274-.367-.46-.2-.475-.233-1.238-.06-1.785.047-.14.247-.582.167-.716-.042-.127-.174-.2-.247-.303a2.478 2.478 0 01-.24-.427c-.16-.374-.24-.788-.414-1.162-.08-.173-.22-.354-.334-.513-.127-.18-.267-.307-.368-.52-.033-.073-.08-.194-.027-.274.014-.054.042-.075.094-.09.088-.072.335.022.422.062.247.1.455.194.662.334.094.066.195.193.315.226h.14c.214.047.455.014.655.073.355.114.675.28.962.46a5.953 5.953 0 012.085 2.286c.08.154.115.295.188.455.14.33.313.663.455.982.14.315.275.636.476.897.1.14.502.213.682.286.133.06.34.115.46.188.23.14.454.3.67.454.11.076.443.243.463.378z'],
    'mariadb' => ['#003545', 'M23.157 4.412c-.676.284-.79.31-1.673.372-.65.045-.757.057-1.212.209-.75.246-1.395.75-2.02 1.59-.296.398-1.249 1.913-1.249 1.988 0 .057-.65.998-.915 1.32-.574.713-1.08 1.079-2.14 1.59-.77.36-1.224.524-4.102 1.477-1.073.353-2.133.738-2.367.864-.852.449-1.515 1.036-2.203 1.938-1.003 1.32-.972 1.313-3.042.947a12.264 12.264 0 00-.675-.063c-.644-.05-1.023.044-1.332.334L0 17.193l.177.088c.094.05.353.234.561.398.215.17.461.347.55.391.088.044.17.088.183.101.012.013-.089.17-.228.353-.435.581-.593.871-.574 1.048.019.164.032.17.43.17.517-.006.826-.056 1.261-.208.65-.233 2.058-.94 2.784-1.4.776-.5 1.717-.998 1.956-1.042.082-.02.354-.07.594-.114.58-.107 1.464-.095 2.587.05.108.013.373.045.6.064.227.025.43.057.454.076.026.012.474.037.998.056.934.026 1.104.007 1.3-.189.126-.133.385-.631.498-.985.209-.643.417-.921.366-.492-.113.966-.322 1.692-.713 2.411-.259.499-.663 1.092-.934 1.395-.322.347-.315.36.088.315.619-.063 1.471-.397 2.096-.82.827-.562 1.647-1.691 2.19-3.03.107-.27.22-.22.183.083-.013.094-.038.315-.057.498l-.031.328.353-.202c.833-.48 1.414-1.262 2.127-2.884.227-.518.877-2.922 1.073-3.976a9.64 9.64 0 01.271-1.042c.127-.429.196-.555.48-.858.183-.19.625-.555.978-.808.72-.505.953-.75 1.187-1.205.208-.417.284-1.13.132-1.357-.132-.202-.284-.196-.763.006Z'],
];
$logo = static fn(string $id): string => '<span class="storage-logo" style="color: ' . $logos[$id][0] . '"><svg viewBox="0 0 24 24" fill="currentColor"><path d="' . $logos[$id][1] . '"/></svg></span>';
$check = '<svg class="check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
?>
<?php if ($back !== null): ?>
    <a class="back-link" id="backLink" href="<?= htmlspecialchars($back) ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>Back</a>
<?php endif; ?>
<?php if ($current !== null): ?>
    <ol class="progress" aria-label="Setup progress">
        <?php foreach ($progress as $index => $label): ?>
            <li class="<?= $index < $current ? 'is-done' : ($index === $current ? 'is-current' : '') ?>"<?= $index === $current ? ' aria-current="step"' : '' ?>><?= $label ?></li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<?php if ($step === 'welcome'): ?>
    <div class="panel">
    <!-- A glimpse of the dashboard, with example figures. -->
    <svg class="preview" viewBox="0 0 400 150" aria-hidden="true">
        <rect width="400" height="150" fill="#eff4ff"/>
        <path d="M32 40a12 12 0 0 1 12-12h312a12 12 0 0 1 12 12v110H32Z" fill="#fff"/>
        <g class="preview-figures"><text x="50" y="52">Visitors</text><text x="50" y="73">4,812</text><text x="138" y="52">Views</text><text x="138" y="73">14,205</text><text x="234" y="52">Bounce rate</text><text x="234" y="73">41.8%</text></g>
        <path d="M32 134C56 130 70 114 96 116S140 130 168 120S214 92 242 96S290 112 316 104S350 88 368 86V150H32Z" fill="#2563eb" opacity=".1"/>
        <path d="M32 134C56 130 70 114 96 116S140 130 168 120S214 92 242 96S290 112 316 104S350 88 368 86" fill="none" stroke="#2563eb" stroke-width="2.5"/>
    </svg>
    <header class="panel-header">
        <h1>Welcome to Petitstats</h1>
        <p class="lead">See who visits your websites, which pages they read and where they come from. Three short steps and you are ready.</p>
    </header>
    <div class="panel-body">
    <ol class="outline">
        <li><strong>Create your account</strong><small>You are the administrator and can invite others.</small></li>
        <li><strong>Choose where to store your data</strong><small>It stays on your server by default, with nothing to install.</small></li>
        <li><strong>Add your first website</strong><small>Paste a line of code and watch the first visit arrive.</small></li>
    </ol>
    <a class="button" href="?step=account">Get started</a>
    </div>
    </div>
<?php elseif ($step === 'account' && $account !== null): ?>
    <div class="panel">
    <header class="panel-header">
        <h1>Your account is ready</h1>
        <p class="lead">You are signed in as <strong><?= htmlspecialchars($account) ?></strong>.</p>
    </header>
    <div class="panel-body">
    <a class="button" href="<?= htmlspecialchars($next) ?>">Continue</a>
    </div>
    </div>
<?php elseif ($step === 'account'): ?>
    <div class="panel">
    <header class="panel-header">
        <h1>Create your account</h1>
        <p class="lead">You will use it to sign in and to invite other people.</p>
    </header>
    <div class="panel-body">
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
                <input required minlength="10" type="password" name="password" autocomplete="new-password" placeholder="Choose a password" data-password-strength<?= $email === '' ? '' : ' autofocus' ?>>
                <button type="button" class="password-toggle" aria-label="Show password" title="Show password"></button>
            </span>
        </label>
        <div class="password-strength" aria-live="polite">
            <div class="password-strength-track"><span></span></div>
            <p>10+ characters with upper and lower case, a number and a symbol</p>
        </div>
        <button type="submit">Create my account</button>
    </form>
    </div>
    </div>
<?php elseif ($step === 'database'): ?>
    <form method="post" id="databaseOnboardingForm" data-initial-stage="<?= $databaseStage ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="driver" value="<?= htmlspecialchars($databaseDriver) ?>" id="databaseDriver">
        <section class="panel" id="storageChoiceStage"<?= $databaseStage === 'config' ? ' hidden' : '' ?>>
            <header class="panel-header">
                <h1>Choose your storage</h1>
                <p class="lead">Not sure? Keep SQLite.</p>
            </header>
            <div class="panel-body">
            <?php if ($error): ?>
                <div class="auth-error" role="alert"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <div class="storage-options" role="radiogroup" aria-label="Analytics storage">
                <label class="storage-option">
                    <input type="radio" name="storage" value="sqlite"<?= $databaseDriver === 'sqlite' ? ' checked' : '' ?>>
                    <span class="storage-logos"><?= $logo('sqlite') ?></span>
                    <strong>SQLite <em>Recommended</em></strong>
                    <small>Nothing to install. Right for most websites.</small>
                </label>
                <label class="storage-option">
                    <input type="radio" name="storage" value="remote"<?= $databaseDriver !== 'sqlite' ? ' checked' : '' ?>>
                    <span class="storage-logos"><?= $logo('mysql') . $logo('mariadb') ?></span>
                    <strong>MySQL or MariaDB</strong>
                    <small>For heavy traffic, or if you already have a database server.</small>
                </label>
            </div>
            <button type="button" id="storageChoiceContinue">Continue with SQLite</button>
            </div>
        </section>
        <section class="panel" id="storageConfigStage"<?= $databaseStage === 'choice' ? ' hidden' : '' ?>>
            <header class="panel-header">
                <h1>Connect your database</h1>
                <p class="lead">Your hosting provider gives you these details. The connection is tested before you continue.</p>
            </header>
            <div class="panel-body">
            <?php if ($error): ?>
                <div class="auth-error" role="alert"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <div class="server-fields">
                <label class="is-wide">Database engine
                    <select id="remoteDriver">
                        <option value="mysql">MySQL</option>
                        <option value="mariadb">MariaDB</option>
                    </select>
                </label>
                <label>Host<input required name="host" autocomplete="off" placeholder="localhost" value="<?= htmlspecialchars($server['host']) ?>"></label>
                <label>Port<input name="port" type="number" min="1" max="65535" value="<?= htmlspecialchars($server['port']) ?>"></label>
                <label class="is-wide">Database name<input required name="database" autocomplete="off" placeholder="petitstats" value="<?= htmlspecialchars($server['database']) ?>"></label>
                <label>Username<input required name="username" autocomplete="off" placeholder="db_user" value="<?= htmlspecialchars($server['username']) ?>"></label>
                <label>Password<input name="password" type="password" autocomplete="off"></label>
                <label class="storage-checkbox is-wide"><input name="create_database" type="checkbox"<?= $server['create_database'] ? ' checked' : '' ?>><span>Create the database if it is missing<small>The user needs the CREATE, ALTER, INDEX, SELECT, INSERT, UPDATE and DELETE permissions.</small></span></label>
            </div>
            <button type="submit">Test and continue</button>
            </div>
        </section>
    </form>
<?php elseif ($step === 'website'): ?>
    <div class="panel">
    <header class="panel-header">
        <h1>Add your first website</h1>
        <p class="lead">You can add more websites at any time.</p>
    </header>
    <div class="panel-body">
    <?php if ($error): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <?= Csrf::field() ?>
        <label>Domain
            <span class="domain-input">
                <span><span class="site-icon" id="siteIcon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20"/></svg></span>https://</span>
                <input required name="domain" inputmode="url" autocapitalize="none" autocomplete="off" spellcheck="false" placeholder="example.com" value="<?= htmlspecialchars($domain) ?>" autofocus>
            </span>
        </label>
        <label>Name <span class="optional">Optional</span>
            <input name="name" autocomplete="off" placeholder="My website" value="<?= htmlspecialchars($name) ?>">
        </label>
        <button type="submit"><?= $site ? 'Continue' : 'Add website' ?></button>
    </form>
    <p class="card-links"><a href="/dashboard/?setup=import#websites">Import from another analytics tool</a><a href="/dashboard/#websites">Skip for now</a></p>
    </div>
    </div>
<?php else: ?>
    <?php $dashboard = '/dashboard/?site=' . rawurlencode((string) $site['id']) . '#overview'; ?>
    <div class="panel">
    <header class="panel-header">
        <h1 id="installTitle">Install the tracking tag</h1>
        <p class="lead" id="installLead">Paste it before <code>&lt;/head&gt;</code> on every page of <strong><?= htmlspecialchars((string) $site['name']) ?></strong>.</p>
    </header>
    <div class="panel-body">
    <div class="code-block-wrapper" id="tagBlock">
        <div class="code-block-header">
            <div class="code-block-dots">
                <span class="code-dot code-dot-red"></span>
                <span class="code-dot code-dot-yellow"></span>
                <span class="code-dot code-dot-green"></span>
                <span class="code-block-title">Tracking tag</span>
            </div>
            <button type="button" class="btn-copy-code" data-copy-target="#trackingTag" title="Copy tracking tag">
                <svg class="copy-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <svg class="check-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display: none;"><path d="M20 6 9 17l-5-5"/></svg>
                <span class="copy-text">Copy</span>
            </button>
        </div>
        <pre class="code-box" id="trackingTag"><?= htmlspecialchars($snippet) ?></pre>
    </div>
    <div class="first-visit" id="firstVisit" data-site="<?= htmlspecialchars((string) $site['id']) ?>" role="status">
        <span class="first-visit-icon"><?= $check ?></span>
        <span><strong>Waiting for your first visit</strong><small>Add the tag, then open your website.</small></span>
    </div>
    <div class="refused-visit" id="refusedVisit" data-csrf="<?= Csrf::token() ?>" role="status" hidden>
        <strong></strong>
        <p></p>
        <button type="button" id="allowHost"></button>
    </div>
    <a class="button" id="openDashboard" href="<?= $dashboard ?>" hidden>Open my dashboard</a>
    <p class="card-links" id="tagHelp"><a href="<?= htmlspecialchars(Docs::url('tracking')) ?>" target="_blank" rel="noopener">Help with the tag</a><a href="<?= $dashboard ?>">Do this later</a></p>
    </div>
    </div>
<?php endif; ?>
