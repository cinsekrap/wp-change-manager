<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\WordpressConnector;
use Illuminate\Http\Request;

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
        app(\App\Services\ConnectorAlerts::class)->codeMade($site, ($replacing ? 'A replacement' : 'A').' connection code was made on its settings page', auth()->user()?->name);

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
        $site->forceFill(['plugin_key_hash' => null, 'plugin_seen_at' => null, 'plugin_last_ip' => null])->save();
        app(\App\Services\ConnectorAlerts::class)->disconnected($site, auth()->user()?->name);

        AuditService::log(action: 'updated', model: $site, description: "Disconnected WordPress for {$site->name}");

        return redirect()->to(route('admin.sites.edit', $site).'#connector')->with('success', 'Disconnected. The plugin on that website can no longer fetch changes.');
    }

    /** Step-by-step setup for a website's plugin, ticked off as it happens. */
    public function setup(Site $site)
    {
        return view('admin.sites.wordpress-setup', [
            'site' => $site,
            'steps' => \App\Support\ConnectorSetup::steps($site),
        ]);
    }

    public function setupStatus(Site $site)
    {
        $steps = \App\Support\ConnectorSetup::steps($site);

        return response()->json([
            'html' => view('admin.sites._wordpress-setup-steps', ['site' => $site, 'steps' => $steps])->render(),
            'done' => collect($steps)->every('done'),
        ]);
    }

    /**
     * The plugin's "Connect to ACME Change" button opens this. A super admin
     * approves the website, and the browser carries a one-time pass back.
     */
    public function connect(Request $request)
    {
        $data = $this->connectRequest($request);
        $site = Site::where('is_active', true)->orderBy('name')->get()
            ->first(fn (Site $site) => WordpressConnector::isOnSite($data['return'], $site));

        return view('admin.connector.connect', [
            'site' => $site,
            'host' => parse_url($data['return'], PHP_URL_HOST),
            'return' => $data['return'],
            'state' => $data['state'],
        ]);
    }

    public function approve(Request $request, WordpressConnector $connector)
    {
        $data = $this->connectRequest($request);
        $site = Site::where('is_active', true)->findOrFail($request->validate(['site_id' => 'required|integer'])['site_id']);
        abort_unless(WordpressConnector::isOnSite($data['return'], $site), 422, 'That WordPress address isn\'t '.$site->name.'.');

        $grant = $connector->grantFor($site);
        AuditService::log(action: 'updated', model: $site, description: "Approved connecting {$site->name}'s WordPress");

        $back = $data['return'].(str_contains($data['return'], '?') ? '&' : '?').http_build_query(['acme_grant' => $grant, 'state' => $data['state']]);

        // A page of our own sends the browser on, since this site's security
        // rules stop a form redirecting straight to another website.
        return redirect()->route('admin.connector.returning')->with('connector_return', $back)->with('connector_site', $site->name);
    }

    public function returning()
    {
        $back = session('connector_return');
        abort_unless($back, 404);

        return view('admin.connector.returning', ['back' => $back, 'siteName' => session('connector_site')]);
    }

    /** @return array{return: string, state: string} */
    private function connectRequest(Request $request): array
    {
        $data = $request->validate([
            'return' => 'required|string|max:500',
            'state' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16,64}$/'],
        ]);
        $scheme = parse_url($data['return'], PHP_URL_SCHEME);
        abort_unless(in_array($scheme, ['https', 'http'], true) && parse_url($data['return'], PHP_URL_HOST), 422, 'That isn\'t a WordPress address.');

        return $data;
    }

    /** The plugin, zipped from the copy in this release. */
    public function plugin()
    {
        return response()->download(\App\Support\ConnectorPlugin::zip(), 'acme-change-connector.zip');
    }
}
