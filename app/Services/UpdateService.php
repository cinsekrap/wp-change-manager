<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UpdateService
{
    /**
     * Return the current installed version from config.
     */
    public function getCurrentVersion(): string
    {
        return config('version.current', '0.0.0');
    }

    /**
     * Check GitHub for the latest release. Cached for 1 hour.
     */
    public function checkForUpdates(bool $force = false): array
    {
        $cacheKey = 'app_update_check';

        if ($force) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 3600, function () {
            return $this->fetchLatestRelease();
        });
    }

    /**
     * Fetch the latest release from GitHub API.
     */
    protected function fetchLatestRelease(): array
    {
        $current = $this->getCurrentVersion();
        $repo = config('version.repo');

        $default = [
            'available' => false,
            'current_version' => $current,
            'latest_version' => null,
            'release_name' => null,
            'release_notes' => null,
            'published_at' => null,
            'html_url' => null,
            'checked_at' => now()->toIso8601String(),
        ];

        try {
            $headers = [
                'Accept' => 'application/vnd.github.v3+json',
                'User-Agent' => config('app.name', 'ACME-Change'),
            ];

            // Use GitHub token if configured (raises rate limit from 60 to 5,000/hr)
            $token = \App\Models\Setting::get('github_token');
            if ($token) {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->get("https://api.github.com/repos/{$repo}/releases/latest");

            if (! $response->successful()) {
                Log::warning('Update check failed: GitHub API returned ' . $response->status());

                return $default;
            }

            $data = $response->json();

            // Strip leading "v" from tag name for comparison
            $latestVersion = ltrim($data['tag_name'] ?? '', 'v');

            if (! $latestVersion) {
                return $default;
            }

            $available = version_compare($latestVersion, $current, '>');

            return [
                'available' => $available,
                'current_version' => $current,
                'latest_version' => $latestVersion,
                'release_name' => $data['name'] ?? $data['tag_name'],
                'release_notes' => $data['body'] ?? '',
                'published_at' => $data['published_at'] ?? null,
                'html_url' => $data['html_url'] ?? null,
                'zipball_url' => $data['zipball_url'] ?? null,
                'checked_at' => now()->toIso8601String(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Update check failed: ' . $e->getMessage());

            return $default;
        }
    }

    /**
     * Download latest release zip from GitHub, extract, run migrations, clear caches.
     */
    public function installUpdate(): array
    {
        $log = [
            'timestamp' => date('Y-m-d H:i:s'),
            'success' => false,
            'steps' => [],
        ];

        try {
            $repo = config('version.repo');

            // 1. Fetch release info for the pinned download URL and its checksum.
            //
            // Everything below is fail-closed on purpose. A release lookup that
            // does not come back is the moment to stop, not the moment to guess:
            // falling back to the tip of the default branch installed code that
            // was never released, and did so with the checksum unavailable, so
            // the integrity check disappeared exactly when something was wrong.
            $release = $this->checkForUpdates(force: true);

            if (empty($release['available'])) {
                throw new \RuntimeException('No update is available to install.');
            }

            if (empty($release['zipball_url'])) {
                throw new \RuntimeException(
                    'Could not read the release details from GitHub, so there is nothing verified to install. Try again shortly.'
                );
            }

            $zipUrl = $release['zipball_url'];
            $tempZip = storage_path('app/update.zip');
            $tempDir = storage_path('app/update-extract');

            $headers = [
                'Accept' => 'application/vnd.github.v3+json',
                'User-Agent' => config('app.name', 'ACME-Change'),
            ];
            $token = \App\Models\Setting::get('github_token');
            if ($token) {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            $response = Http::timeout(60)->withHeaders($headers)->get($zipUrl);
            if (!$response->successful()) {
                throw new \RuntimeException('Failed to download update: HTTP ' . $response->status());
            }
            file_put_contents($tempZip, $response->body());

            // 2. Verify SHA-256 integrity
            $downloadHash = hash_file('sha256', $tempZip);
            $log['steps']['download'] = 'Downloaded ' . round(filesize($tempZip) / 1024 / 1024, 1) . 'MB (SHA-256: ' . $downloadHash . ')';

            $expectedHash = null;
            if (preg_match('/SHA-?256:\s*([a-f0-9]{64})/i', $release['release_notes'] ?? '', $matches)) {
                $expectedHash = strtolower($matches[1]);
            }

            // A release with no checksum is not installed. Skipping verification
            // meant the control could be removed by whatever published the
            // release, which is the one thing it exists to check.
            if (! $expectedHash) {
                @unlink($tempZip);
                throw new \RuntimeException(
                    'This release publishes no SHA-256 checksum, so the download cannot be verified and was not installed.'
                );
            }

            if (! hash_equals($expectedHash, $downloadHash)) {
                @unlink($tempZip);
                throw new \RuntimeException("SHA-256 checksum mismatch. Expected: {$expectedHash}, Got: {$downloadHash}");
            }

            $log['steps']['verify'] = 'SHA-256 checksum verified.';

            // 3. Extract zip
            $zip = new \ZipArchive();
            if ($zip->open($tempZip) !== true) {
                throw new \RuntimeException('Failed to open zip file.');
            }
            // Clean extract dir
            if (is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }
            $zip->extractTo($tempDir);
            $zip->close();
            $log['steps']['extract'] = 'Extracted successfully.';

            // 4. Find the extracted directory (GitHub zips have a top-level folder like repo-main/)
            $extractedDirs = glob($tempDir . '/*', GLOB_ONLYDIR);
            if (empty($extractedDirs)) {
                throw new \RuntimeException('No directory found in extracted zip.');
            }
            $sourceDir = $extractedDirs[0];

            // 5. Backup current app before overwriting
            $backupDir = storage_path('app/backups');
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0775, true);
            }
            $backupZip = $backupDir . '/pre-update-' . config('version.current', 'unknown') . '-' . date('Ymd-His') . '.zip';
            $this->createBackup($backupZip);
            $log['steps']['backup'] = 'Backup created: ' . basename($backupZip);

            // 6. Copy files to app root, preserving .env, storage, and installed.lock
            $appRoot = base_path();
            $protectedPaths = ['.env', '.env.install', 'storage', '.git'];
            $this->copyDirectory($sourceDir, $appRoot, $protectedPaths);
            $log['steps']['copy'] = 'Files updated.';

            // 7. Clean up temp files
            @unlink($tempZip);
            $this->deleteDirectory($tempDir);
            $log['steps']['cleanup'] = 'Temp files removed.';

            // 8. Migrate. From here on this request is the previous version's code
            // running against the new files, so anything can throw — an Error as
            // much as an Exception. Each step catches Throwable, so the update is
            // always logged and the steps after it still run.
            try {
                Artisan::call('migrate', ['--force' => true]);
                $log['steps']['migrate'] = trim(Artisan::output()) ?: 'Nothing to migrate.';
            } catch (\Throwable $e) {
                $log['steps']['migrate'] = 'Error: ' . $e->getMessage();
            }

            // 9. Clear caches
            try {
                Artisan::call('view:clear');
                $log['steps']['view_clear'] = trim(Artisan::output());
            } catch (\Throwable $e) {
                $log['steps']['view_clear'] = 'Error: ' . $e->getMessage();
            }

            try {
                Artisan::call('config:clear');
                $log['steps']['config_clear'] = trim(Artisan::output());
            } catch (\Throwable $e) {
                $log['steps']['config_clear'] = 'Error: ' . $e->getMessage();
            }

            $log['success'] = true;

            // Store release notes so the "What's new" modal can display them
            if (!empty($release['release_notes'])) {
                \App\Models\Setting::set('release_notes', $release['release_notes']);
            }

            // Clear the update cache so the next check reflects new version
            Cache::forget('app_update_check');

            Log::info('App update installed successfully', $log);
        } catch (\Throwable $e) {
            $log['error'] = $e->getMessage();
            Log::error('App update failed', $log);

            // Clean up on failure
            @unlink($tempZip ?? '');
            if (isset($tempDir) && is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }
        }

        // Append to deploy log for history
        file_put_contents(
            storage_path('logs/deploy.log'),
            json_encode($log) . "\n",
            FILE_APPEND
        );

        return $log;
    }

    /**
     * Recursively copy directory, skipping protected paths.
     */
    protected function copyDirectory(string $source, string $dest, array $protectedPaths = []): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relativePath = substr($item->getPathname(), strlen($source) + 1);

            // Skip protected paths
            $skip = false;
            foreach ($protectedPaths as $protected) {
                if ($relativePath === $protected || str_starts_with($relativePath, $protected . '/') || str_starts_with($relativePath, $protected . DIRECTORY_SEPARATOR)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) continue;

            $targetPath = $dest . '/' . $relativePath;

            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0775, true);
                }
            } else {
                // Ensure parent directory exists
                $parentDir = dirname($targetPath);
                if (!is_dir($parentDir)) {
                    mkdir($parentDir, 0775, true);
                }
                copy($item->getPathname(), $targetPath);
            }
        }
    }

    /**
     * Recursively delete a directory.
     */
    protected function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }

    /**
     * Create a zip backup of the current app (excluding storage and .env).
     */
    protected function createBackup(string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Failed to create backup zip.');
        }

        $appRoot = base_path();
        $skipDirs = ['storage', '.git', 'node_modules'];
        $skipFiles = ['.env', '.env.install'];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appRoot, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relativePath = substr($item->getPathname(), strlen($appRoot) + 1);

            // Skip protected dirs/files
            $skip = false;
            foreach ($skipDirs as $dir) {
                if ($relativePath === $dir || str_starts_with($relativePath, $dir . '/') || str_starts_with($relativePath, $dir . DIRECTORY_SEPARATOR)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip || in_array($relativePath, $skipFiles)) continue;

            if ($item->isFile()) {
                $zip->addFile($item->getPathname(), $relativePath);
            }
        }

        $zip->close();
    }

    /**
     * Restore from a backup zip.
     */
    public function rollback(string $backupFilename): array
    {
        $backupFilename = basename($backupFilename); // strip path components
        if (!preg_match('/^pre-update-[\w.\-]+\.zip$/', $backupFilename)) {
            return ['timestamp' => date('Y-m-d H:i:s'), 'success' => false, 'error' => 'Invalid backup filename.', 'steps' => []];
        }

        $log = [
            'timestamp' => date('Y-m-d H:i:s'),
            'success' => false,
            'steps' => [],
        ];

        try {
            $backupPath = storage_path('app/backups/' . $backupFilename);
            if (!file_exists($backupPath)) {
                throw new \RuntimeException('Backup file not found: ' . $backupFilename);
            }

            // 1. Extract backup
            $tempDir = storage_path('app/rollback-extract');
            if (is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }

            $zip = new \ZipArchive();
            if ($zip->open($backupPath) !== true) {
                throw new \RuntimeException('Failed to open backup zip.');
            }
            $zip->extractTo($tempDir);
            $zip->close();
            $log['steps']['extract'] = 'Backup extracted.';

            // 2. Copy files back, preserving .env and storage
            $appRoot = base_path();
            $protectedPaths = ['.env', '.env.install', 'storage', '.git'];
            $this->copyDirectory($tempDir, $appRoot, $protectedPaths);
            $log['steps']['restore'] = 'Files restored.';

            // 3. Clean up
            $this->deleteDirectory($tempDir);
            $log['steps']['cleanup'] = 'Temp files removed.';

            // 4. Clear caches
            try {
                Artisan::call('view:clear');
                Artisan::call('config:clear');
                $log['steps']['cache'] = 'Caches cleared.';
            } catch (\Throwable $e) {
                $log['steps']['cache'] = 'Warning: ' . $e->getMessage();
            }

            $log['success'] = true;
            Cache::forget('app_update_check');
            Log::info('Rollback completed', $log);
        } catch (\Throwable $e) {
            $log['error'] = $e->getMessage();
            Log::error('Rollback failed', $log);

            if (isset($tempDir) && is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }
        }

        file_put_contents(
            storage_path('logs/deploy.log'),
            json_encode($log) . "\n",
            FILE_APPEND
        );

        return $log;
    }

    /**
     * Delete a backup zip.
     */
    public function deleteBackup(string $filename): bool
    {
        $filename = basename($filename);
        if (!preg_match('/^pre-update-[\w.\-]+\.zip$/', $filename)) {
            return false;
        }

        $path = storage_path('app/backups/' . $filename);
        if (file_exists($path)) {
            return unlink($path);
        }

        return false;
    }

    /**
     * List available backups, newest first.
     */
    public function getBackups(): array
    {
        return array_map(fn (string $file) => [
            'filename' => basename($file),
            'size' => round(filesize($file) / 1024 / 1024, 1) . ' MB',
            'date' => date('d M Y H:i', $this->backupTime($file)),
        ], $this->backupFiles());
    }

    /** How many backups the nightly clean-up keeps. */
    public const BACKUPS_KEPT = 10;

    /**
     * Delete all but the newest backups. Each is a full copy of the app, so on
     * shared hosting they add up; run nightly with the other clean-ups rather
     * than during an update, so an update never spends time on it.
     *
     * @return list<string> the filenames deleted
     */
    public function pruneBackups(int $keep = self::BACKUPS_KEPT): array
    {
        $deleted = [];

        foreach (array_slice($this->backupFiles(), max(0, $keep)) as $file) {
            if (@unlink($file)) {
                $deleted[] = basename($file);
            }
        }

        return $deleted;
    }

    /**
     * Backup zips, newest first. Ordered by the time in the name
     * (pre-update-<version>-<Ymd-His>.zip), not the name itself, which leads
     * with the version and would put 2.10.0 before 2.9.0.
     *
     * @return list<string>
     */
    protected function backupFiles(): array
    {
        $files = glob(storage_path('app/backups') . '/pre-update-*.zip') ?: [];

        usort($files, fn (string $a, string $b) => $this->backupTime($b) <=> $this->backupTime($a) ?: strcmp($b, $a));

        return $files;
    }

    protected function backupTime(string $file): int
    {
        if (preg_match('/-(\d{8}-\d{6})\.zip$/', $file, $m)
            && ($time = \DateTime::createFromFormat('Ymd-His', $m[1])) !== false) {
            return $time->getTimestamp();
        }

        return filemtime($file) ?: 0;
    }
}
