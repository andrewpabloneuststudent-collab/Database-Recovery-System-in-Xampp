<?php
declare(strict_types=1);

final class RecoveryService
{
    private const DEFAULT_DATABASES = [
        'mysql',
        'performance_schema',
        'phpmyadmin',
        'test',
        'sys',
    ];

    public function __construct(private readonly string $mysqlDirectory)
    {
    }

    public function inspect(): array
    {
        $mysqlDirectory = realpath($this->mysqlDirectory);
        $issues = [];

        if ($mysqlDirectory === false || !is_dir($mysqlDirectory)) {
            return [
                'available' => false,
                'issues' => ['The XAMPP MySQL directory could not be found.'],
                'mysqlDirectory' => $this->mysqlDirectory,
                'databases' => [],
                'archiveName' => null,
                'mysqlRunning' => null,
                'hasIbdata' => false,
            ];
        }

        $dataDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . 'data';
        $backupDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . 'backup';

        if (!is_dir($dataDirectory) || !is_readable($dataDirectory)) {
            $issues[] = 'The current data directory is missing or unreadable.';
        }

        if (!is_dir($backupDirectory) || !is_readable($backupDirectory)) {
            $issues[] = 'The backup directory is missing or unreadable.';
        }

        if (!is_writable($mysqlDirectory) || (is_dir($dataDirectory) && !is_writable($dataDirectory))) {
            $issues[] = 'Apache does not have permission to change the MySQL data folders.';
        }

        $databases = [];
        if (is_dir($dataDirectory)) {
            foreach (new DirectoryIterator($dataDirectory) as $entry) {
                if ($entry->isDot() || !$entry->isDir() || $entry->isLink()) {
                    continue;
                }

                if (!$this->isDefaultDatabase($entry->getFilename())) {
                    $databases[] = $entry->getFilename();
                }
            }
        }

        sort($databases, SORT_NATURAL | SORT_FLAG_CASE);
        $mysqlRunning = $this->mysqlProcessState();

        if ($mysqlRunning === true) {
            $issues[] = 'MySQL is running. Stop MySQL in the XAMPP Control Panel before recovery.';
        }

        return [
            'available' => $issues === [],
            'issues' => $issues,
            'mysqlDirectory' => $mysqlDirectory,
            'databases' => $databases,
            'archiveName' => $this->nextArchiveName($mysqlDirectory),
            'mysqlRunning' => $mysqlRunning,
            'hasIbdata' => is_file($dataDirectory . DIRECTORY_SEPARATOR . 'ibdata1'),
        ];
    }

    public function recover(bool $confirmedStopped): array
    {
        if (!$confirmedStopped) {
            throw new RuntimeException('Confirm that MySQL is stopped before starting recovery.');
        }

        $inspection = $this->inspect();
        if (!$inspection['available']) {
            throw new RuntimeException(implode(' ', $inspection['issues']));
        }

        $mysqlDirectory = $inspection['mysqlDirectory'];
        $dataDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . 'data';
        $backupDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . 'backup';
        $archiveDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . $inspection['archiveName'];
        $stageDirectory = $mysqlDirectory . DIRECTORY_SEPARATOR . 'data_recovery_' . bin2hex(random_bytes(6));
        $lock = @fopen($mysqlDirectory . DIRECTORY_SEPARATOR . '.xampp-recovery.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException('Could not create a recovery lock file in the MySQL directory.');
        }

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException('Another recovery operation is already in progress.');
        }

        try {
            if (file_exists($archiveDirectory) || file_exists($stageDirectory)) {
                throw new RuntimeException('A recovery folder name is already in use. Refresh the page and try again.');
            }

            $this->copyDirectory($backupDirectory, $stageDirectory);

            foreach ($inspection['databases'] as $database) {
                $this->copyDirectory(
                    $dataDirectory . DIRECTORY_SEPARATOR . $database,
                    $stageDirectory . DIRECTORY_SEPARATOR . $database
                );
            }

            $oldIbdata = $dataDirectory . DIRECTORY_SEPARATOR . 'ibdata1';
            if (is_file($oldIbdata)) {
                if (!@copy($oldIbdata, $stageDirectory . DIRECTORY_SEPARATOR . 'ibdata1')) {
                    throw new RuntimeException('Could not copy ibdata1 into the staged recovery directory.');
                }
            }

            if (!@rename($dataDirectory, $archiveDirectory)) {
                throw new RuntimeException('Could not preserve the current data directory as ' . $inspection['archiveName'] . '.');
            }

            if (!@rename($stageDirectory, $dataDirectory)) {
                @rename($archiveDirectory, $dataDirectory);
                throw new RuntimeException('Could not install the recovered data directory. The original data folder was restored when possible.');
            }

            return [
                'archiveName' => $inspection['archiveName'],
                'databases' => $inspection['databases'],
                'restoredIbdata' => is_file($oldIbdata),
            ];
        } finally {
            if (is_dir($stageDirectory)) {
                $this->removeDirectory($stageDirectory);
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function nextArchiveName(string $mysqlDirectory): string
    {
        $highest = 0;
        foreach (new DirectoryIterator($mysqlDirectory) as $entry) {
            if (preg_match('/^data_old(\d+)$/i', $entry->getFilename(), $matches) === 1) {
                $highest = max($highest, (int) $matches[1]);
            }
        }

        return 'data_old' . ($highest + 1);
    }

    private function isDefaultDatabase(string $name): bool
    {
        return in_array(strtolower($name), self::DEFAULT_DATABASES, true);
    }

    private function mysqlProcessState(): ?bool
    {
        if (PHP_OS_FAMILY !== 'Windows' || !function_exists('exec')) {
            return null;
        }

        $output = [];
        $exitCode = 1;
        @exec('tasklist /FI "IMAGENAME eq mysqld.exe" /NH', $output, $exitCode);

        if ($exitCode !== 0) {
            return null;
        }

        foreach ($output as $line) {
            if (preg_match('/^\s*mysqld\.exe\b/i', $line) === 1) {
                return true;
            }
        }

        return false;
    }

    private function copyDirectory(string $source, string $destination): void
    {
        if (!is_dir($source) || (!is_dir($destination) && !@mkdir($destination, 0775))) {
            throw new RuntimeException('Could not prepare a recovery copy of ' . basename($source) . '.');
        }

        foreach (new DirectoryIterator($source) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            $sourcePath = $entry->getPathname();
            $destinationPath = $destination . DIRECTORY_SEPARATOR . $entry->getFilename();

            if ($entry->isLink()) {
                throw new RuntimeException('A symbolic link was found in ' . basename($source) . '; recovery stopped to avoid copying outside the data folder.');
            }

            if ($entry->isDir()) {
                $this->copyDirectory($sourcePath, $destinationPath);
                continue;
            }

            if (!$entry->isFile() || !@copy($sourcePath, $destinationPath)) {
                throw new RuntimeException('Could not copy ' . $entry->getFilename() . ' into the staged recovery directory.');
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeDirectory($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }

        @rmdir($directory);
    }
}