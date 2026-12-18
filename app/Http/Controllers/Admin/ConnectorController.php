<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\WordpressConnector;

/**
 * Connecting a website's WordPress to ACME Change: a connection code to
 * paste into the plugin, and the plugin itself. Super admins only, because
 * the code lets a website fetch its approved changes and report on them.
 */
class ConnectorController extends Controller
{
    public const PLUGIN_DIR = 'wordpress/acme-change-connector';

    public function key(Site $site, WordpressConnector $connector)
    {
        $replacing = (bool) $site->plugin_key_hash;
        $code = $connector->newKey($site);

        AuditService::log(
            action: 'updated',
            model: $site,
            description: ($replacing ? 'Replaced' : 'Made')." the WordPress connection code for {$site->name}",
        );

        return redirect()->to(route('admin.sites.edit', $site).'#connector')
            ->with('connection_code', $code)
            ->with('success', $replacing ? 'New connection code made. The old one has stopped working.' : 'Connection code made.');
    }

    public function disconnect(Site $site)
    {
        $site->forceFill(['plugin_key_hash' => null, 'plugin_seen_at' => null])->save();

        AuditService::log(action: 'updated', model: $site, description: "Disconnected WordPress for {$site->name}");

        return redirect()->to(route('admin.sites.edit', $site).'#connector')->with('success', 'Disconnected. The plugin on that website can no longer fetch changes.');
    }

    /** The plugin, zipped from the copy in this release. */
    public function plugin()
    {
        $dir = base_path(self::PLUGIN_DIR);
        $zipPath = tempnam(sys_get_temp_dir(), 'acme-connector');
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $zip->addFile($file->getPathname(), 'acme-change-connector/'.ltrim(substr($file->getPathname(), strlen($dir)), '/'));
        }
        $zip->close();

        return response()->download($zipPath, 'acme-change-connector.zip')->deleteFileAfterSend();
    }
}
