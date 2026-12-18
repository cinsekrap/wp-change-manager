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
        return response()->download(\App\Support\ConnectorPlugin::zip(), 'acme-change-connector.zip');
    }
}
