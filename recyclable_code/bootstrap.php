<?php
declare(strict_types=1);

function app_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_mysql_directory(): string
{
    $configuredDirectory = getenv('XAMPP_MYSQL_DIR');
    if ($configuredDirectory !== false && trim($configuredDirectory) !== '') {
        return rtrim($configuredDirectory, "\\/");
    }

    $candidateDirectories = [];
    $xamppRoot = getenv('XAMPP_ROOT');
    if ($xamppRoot !== false && trim($xamppRoot) !== '') {
        $candidateDirectories[] = rtrim($xamppRoot, "\\/") . DIRECTORY_SEPARATOR . 'mysql';
    }

    foreach (['DOCUMENT_ROOT', 'SCRIPT_FILENAME'] as $serverPath) {
        $path = $_SERVER[$serverPath] ?? '';
        if ($path === '') {
            continue;
        }

        $directory = $serverPath === 'SCRIPT_FILENAME' ? dirname($path) : $path;
        $candidateDirectories = array_merge($candidateDirectories, app_mysql_candidates_from($directory));
    }

    $candidateDirectories = array_merge($candidateDirectories, app_mysql_candidates_from(__DIR__));
    $systemDrive = getenv('SystemDrive');
    if ($systemDrive !== false && trim($systemDrive) !== '') {
        $candidateDirectories[] = rtrim($systemDrive, "\\/") . DIRECTORY_SEPARATOR . 'xampp' . DIRECTORY_SEPARATOR . 'mysql';
    }

    foreach (array_unique($candidateDirectories) as $candidate) {
        if (is_dir($candidate . DIRECTORY_SEPARATOR . 'data') && is_dir($candidate . DIRECTORY_SEPARATOR . 'backup')) {
            return $candidate;
        }
    }

    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'mysql';
}

function app_mysql_candidates_from(string $directory): array
{
    $candidates = [];
    $currentDirectory = realpath($directory);

    if ($currentDirectory === false) {
        return $candidates;
    }

    while (true) {
        $candidates[] = $currentDirectory . DIRECTORY_SEPARATOR . 'mysql';
        $parentDirectory = dirname($currentDirectory);
        if ($parentDirectory === $currentDirectory) {
            break;
        }

        $currentDirectory = $parentDirectory;
    }

    return $candidates;
}

function app_require_local_request(): void
{
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $allowedAddresses = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];

    if (!in_array($remoteAddress, $allowedAddresses, true)) {
        http_response_code(403);
        exit('This recovery tool is available only from this computer.');
    }
}