<?php

namespace App\Support;

/**
 * The WordPress plugin this copy of ACME Change ships, so every website
 * runs the version that matches it. Each website's plugin asks for the
 * latest version and updates itself from here.
 */
class ConnectorPlugin
{
    public const DIR = 'wordpress/acme-change-connector';

    /** Holds this copy of ACME Change's address, added to each download. */
    public const ADDRESS_FILE = 'acme-change-address.txt';

    public static function address(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** The version in the plugin's header. */
    public static function version(): string
    {
        $header = file_get_contents(base_path(self::DIR.'/acme-change-connector.php'), length: 2048);

        return preg_match('/^\s*\*\s*Version:\s*([0-9.]+)/m', $header, $m) ? $m[1] : '0.0.0';
    }

    /**
     * The plugin as a zip, built once per version of its files, so every
     * download of it is the same file, with the same checksum. It carries
     * this ACME Change's address.
     */
    public static function zip(): string
    {
        $dir = base_path(self::DIR);
        $files = collect(iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS))))
            ->map(fn ($file) => $file->getPathname())
            ->sort()->values();
        $address = self::address();
        $fingerprint = sha1($files->map(fn ($path) => substr($path, strlen($dir)).':'.sha1_file($path))->join('|').'|'.$address);

        $zipPath = storage_path("app/connector/acme-change-connector-{$fingerprint}.zip");
        if (! is_file($zipPath)) {
            @mkdir(dirname($zipPath), 0775, true);
            $tmp = $zipPath.'.'.getmypid().'.tmp';
            $zip = new \ZipArchive;
            $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach ($files as $path) {
                $zip->addFile($path, 'acme-change-connector/'.ltrim(substr($path, strlen($dir)), '/'));
            }
            // So the plugin's Connect button already knows where to connect.
            $zip->addFromString('acme-change-connector/'.self::ADDRESS_FILE, $address."\n");
            $zip->close();
            rename($tmp, $zipPath);
            // Older builds aren't needed.
            foreach (glob(dirname($zipPath).'/acme-change-connector-*.zip') as $old) {
                if ($old !== $zipPath) {
                    @unlink($old);
                }
            }
        }

        return $zipPath;
    }
}
