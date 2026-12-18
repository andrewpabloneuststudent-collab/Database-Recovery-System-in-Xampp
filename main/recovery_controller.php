<?php
declare(strict_types=1);

require_once __DIR__ . '/../recyclable_code/bootstrap.php';
require_once __DIR__ . '/../function/RecoveryService.php';

app_require_local_request();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['recovery_csrf'])) {
    $_SESSION['recovery_csrf'] = bin2hex(random_bytes(32));
}

$service = new RecoveryService(app_mysql_directory());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['recovery_csrf'], $token)) {
        $_SESSION['recovery_flash'] = [
            'type' => 'error',
            'message' => 'The request could not be verified. Reload the page and try again.',
        ];
    } else {
        try {
            $result = $service->recover(($_POST['confirm_stopped'] ?? '') === 'yes');
            $schemaCount = count($result['databases']);
            $schemaSummary = $schemaCount === 1 ? '1 database folder' : $schemaCount . ' database folders';
            $_SESSION['recovery_flash'] = [
                'type' => 'success',
                'message' => 'Recovery completed. The previous data is preserved as ' . $result['archiveName'] . '; ' . $schemaSummary . ' restored' . ($result['restoredIbdata'] ? ' with ibdata1.' : '.'),
            ];
        } catch (Throwable $exception) {
            $_SESSION['recovery_flash'] = [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ];
        }
    }

    header('Location: ./');
    exit;
}

$inspection = $service->inspect();
$flash = $_SESSION['recovery_flash'] ?? null;
unset($_SESSION['recovery_flash']);
$csrfToken = $_SESSION['recovery_csrf'];

require __DIR__ . '/recovery_page.php';