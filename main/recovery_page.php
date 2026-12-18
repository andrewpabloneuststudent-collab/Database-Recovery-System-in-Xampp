<?php
declare(strict_types=1);

$statusLabel = $inspection['mysqlRunning'] === true
    ? 'MYSQL RUNNING'
    : ($inspection['mysqlRunning'] === false ? 'MYSQL STOPPED' : 'CHECK MANUALLY');
$archiveName = $inspection['archiveName'] ?? 'data_oldN';
$xamppDirectory = dirname($inspection['mysqlDirectory']);
$xamppLocated = is_dir($inspection['mysqlDirectory'] . DIRECTORY_SEPARATOR . 'data')
    && is_dir($inspection['mysqlDirectory'] . DIRECTORY_SEPARATOR . 'backup');
$visibleIssues = array_filter(
    $inspection['issues'],
    static fn (string $issue): bool => !str_starts_with($issue, 'MySQL is running.')
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f6f3">
    <title>XAMPP MySQL Recovery</title>
    <link rel="stylesheet" href="src/app.css">
    <script src="src/app.js" defer></script>
</head>
<body>
    <div class="page-shell">
        <header class="topbar">
            <a class="brand" href="./" aria-label="XAMPP recovery home">
                <span class="brand-mark">XR</span>
                <span>XAMPP RECOVERY</span>
            </a>
            <span class="local-indicator">LOCAL TOOL</span>
        </header>

        <main>
            <section class="intro" aria-labelledby="page-title">
                <h1 id="page-title">MySQL recovery</h1>
                <p class="intro-copy">Restore your database folders from XAMPP's backup. Your current data folder will be kept.</p>
            </section>

            <?php if ($flash !== null): ?>
                <div class="flash flash-<?= app_escape($flash['type']) ?>" role="status">
                    <span class="flash-symbol" aria-hidden="true"><?= $flash['type'] === 'success' ? 'OK' : '!' ?></span>
                    <p><?= app_escape($flash['message']) ?></p>
                </div>
            <?php endif; ?>

            <section class="server-guide" aria-labelledby="server-guide-title">
                <div class="server-guide-heading">
                    <h2 id="server-guide-title">Open this tool</h2>
                    <p>In the XAMPP Control Panel, start <b>Apache</b>, then visit <a href="./">http://localhost/project1Xampp/</a>.</p>
                </div>
                <p class="server-guide-note">Apache serves this page. MySQL should be stopped before you run recovery.</p>
                <p class="xampp-location"><span><?= $xamppLocated ? 'XAMPP folder found' : 'XAMPP folder not found' ?></span><code><?= app_escape($xamppLocated ? $xamppDirectory : $inspection['mysqlDirectory']) ?></code></p>
                <details class="server-fallback">
                    <summary>Apache will not start? Use PHP instead</summary>
                    <p>Open PowerShell and run:</p>
                    <pre><code>Set-Location C:\xampp\htdocs\project1Xampp
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8080 -t .</code></pre>
                    <p>Keep PowerShell open and visit <a href="http://127.0.0.1:8080/">http://127.0.0.1:8080/</a>.</p>
                </details>
            </section>

            <section class="recovery-section" aria-labelledby="source-title">
                <div class="section-heading">
                    <h2 id="source-title">Recovery check</h2>
                    <span class="status-pill <?= $inspection['available'] ? 'status-ready' : 'status-attention' ?>">
                        <span></span><?= $inspection['available'] ? 'READY' : 'ACTION NEEDED' ?>
                    </span>
                </div>

                <div class="mysql-status <?= $inspection['mysqlRunning'] === true ? 'state-running' : '' ?>">
                    <span class="status-dot"></span>
                    <b><?= app_escape($statusLabel) ?></b>
                    <?php if ($inspection['mysqlRunning'] === true): ?>
                        <span>Stop MySQL in XAMPP before recovery.</span>
                    <?php elseif ($inspection['mysqlRunning'] === null): ?>
                        <span>Check that MySQL is stopped before recovery.</span>
                    <?php else: ?>
                        <span>MySQL is stopped and ready for the recovery check.</span>
                    <?php endif; ?>
                </div>

                <?php if ($visibleIssues !== []): ?>
                    <ul class="issue-list" aria-label="Items requiring attention">
                        <?php foreach ($visibleIssues as $issue): ?>
                            <li><?= app_escape($issue) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div class="recovery-summary">
                    <div><span>Current folder</span><p><code>data</code> will be kept as <code><?= app_escape($archiveName) ?></code></p></div>
                    <div><span>Recovery copy</span><p><code>backup</code> becomes the new <code>data</code></p></div>
                    <div><span>User databases</span><p><?= count($inspection['databases']) ?> found<?= $inspection['databases'] === [] ? '' : ': ' . app_escape(implode(', ', $inspection['databases'])) ?></p></div>
                </div>

                <p class="action-copy">The tool restores the database folders and <code>ibdata1</code> when available. Use the same XAMPP/MySQL version.</p>

                <form method="post" action="./" id="recovery-form">
                    <input type="hidden" name="csrf_token" value="<?= app_escape($csrfToken) ?>">
                    <label class="confirm-check">
                        <input type="checkbox" name="confirm_stopped" value="yes" required <?= !$inspection['available'] ? 'disabled' : '' ?>>
                        <span>I have stopped MySQL.</span>
                    </label>
                    <button class="recover-button" type="submit" disabled>Run recovery</button>
                </form>
            </section>
        </main>

        <footer class="footer">XAMPP MySQL recovery tool &copy; <?= date('Y') ?> Andrew Pabloss</footer>
    </div>
</body>
</html>