<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\WordpressPageValue;
use App\Services\WordpressConnector;
use App\Support\AcfMap;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Called by the ACME Change Connector plugin on each website, with that
 * website's key. Never the other way round.
 */
class WordpressConnectorController extends Controller
{
    public function __construct(private WordpressConnector $connector, private \App\Services\NewContent $newContent) {}

    /** The approved changes waiting for this website, signed. */
    public function changes(Request $request)
    {
        $site = $this->site($request);

        return $this->signed([
            'site' => $site->name,
            'generated_at' => now()->toIso8601String(),
            'changes' => $this->connector->waitingFor($site),
            // New content to make into a draft post. Plugins before 1.3 ignore it.
            'new_content' => $this->newContent->waitingFor($site),
            // Which fields to send back when a page of each type is saved.
            'read_fields' => AcfMap::readFields(),
        ]);
    }

    /** How changes went: made, made by hand, or skipped with a reason. */
    public function results(Request $request)
    {
        $site = $this->site($request);
        $data = $request->validate([
            'by' => 'nullable|string|max:200',
            'results' => 'required|array|max:200',
            'results.*.id' => 'required|integer',
            'results.*.status' => 'required|in:applied,by_hand,skipped',
            'results.*.note' => 'nullable|string|max:2000',
        ]);

        $recorded = $this->connector->record($site, $data['results'], $data['by'] ?? 'Someone in WordPress');

        return $this->signed(['recorded' => $recorded]);
    }

    /** New content drafted on the website, published there, or its draft deleted. */
    public function drafts(Request $request)
    {
        $site = $this->site($request);
        $data = $request->validate([
            'by' => 'nullable|string|max:200',
            'results' => 'required|array|max:50',
            'results.*.id' => 'required|integer',
            'results.*.status' => 'required|in:drafted,published,discarded',
            'results.*.post_id' => 'nullable|integer|min:1',
            'results.*.url' => 'nullable|string|max:2048',
            'results.*.title' => 'nullable|string|max:512',
        ]);

        $recorded = $this->newContent->record($site, $data['results'], $data['by'] ?? 'Someone in WordPress');

        return $this->signed(['recorded' => $recorded]);
    }

    /** What pages' fields hold now, sent when they're saved. */
    public function pages(Request $request)
    {
        $site = $this->site($request);
        $types = array_keys(AcfMap::readFields());
        $data = $request->validate([
            'pages' => 'required|array|max:50',
            'pages.*.path' => 'required|string|max:1024',
            'pages.*.post_id' => 'required|integer|min:1',
            'pages.*.post_type' => ['required', 'string', \Illuminate\Validation\Rule::in($types)],
            'pages.*.modified' => 'nullable|date',
            'pages.*.fields' => 'present|array',
        ]);

        $stored = 0;
        foreach ($data['pages'] as $page) {
            $allowed = AcfMap::readFields()[$page['post_type']];
            $fields = array_intersect_key($page['fields'], array_flip($allowed));
            if (strlen(json_encode($fields)) > 500_000) {
                continue;
            }
            $path = \App\Models\SharedPageLink::pathOf($page['path']);

            WordpressPageValue::updateOrCreate(
                ['site_id' => $site->id, 'path_hash' => WordpressPageValue::hashOf($path)],
                [
                    'path' => $path,
                    'post_id' => $page['post_id'],
                    'post_type' => $page['post_type'],
                    'fields' => $fields,
                    'modified_at' => isset($page['modified']) ? Carbon::parse($page['modified']) : null,
                ],
            );
            $this->connector->recheck($site, $path);
            $stored++;
        }

        return $this->signed(['stored' => $stored]);
    }

    /**
     * The plugin's "Connect to ACME Change" button ends here: it swaps the
     * one-time pass a super admin approved for this website's connection
     * code. No key yet, so this is the one call without one.
     */
    public function claim(Request $request)
    {
        $data = $request->validate(['grant' => 'required|string|max:100']);
        $site = $this->connector->claim($data['grant']);
        abort_unless($site, 404, 'That connection has expired or was already used. Click Connect to ACME Change again.');

        $code = $this->connector->newKey($site);
        \App\Services\AuditService::log(action: 'updated', model: $site, description: "Connected WordPress for {$site->name} from its Connect button");
        app(\App\Services\ConnectorAlerts::class)->codeMade($site, 'It was connected with the Connect to ACME Change button in its WordPress', null);

        return $this->signed(['code' => $code]);
    }

    /** What the plugin says about itself, for the setup checklist. */
    public function status(Request $request)
    {
        $site = $this->site($request);
        $data = $request->validate([
            'version' => 'required|string|max:20',
            'wordpress' => 'nullable|string|max:20',
            'php' => 'nullable|string|max:20',
            'auto_update' => 'required|boolean',
            'permissions' => 'present|array|max:50',
            'permissions.*.post_type' => 'required|string|max:40',
            'permissions.*.label' => 'required|string|max:100',
            'permissions.*.missing' => 'present|array|max:10',
            'permissions.*.missing.*' => 'string|max:60',
        ]);

        $site->forceFill(['connector_status' => $data, 'connector_status_at' => now()])->saveQuietly();

        return $this->signed(['ok' => true]);
    }

    /**
     * The plugin version this copy of ACME Change ships, for the website's
     * plugin to update itself to. The checksum lets it check the download.
     */
    public function plugin(Request $request)
    {
        $this->site($request);
        $zip = \App\Support\ConnectorPlugin::zip();

        return $this->signed([
            'version' => \App\Support\ConnectorPlugin::version(),
            'package' => route('connector.plugin-zip'),
            'sha256' => hash_file('sha256', $zip),
            'requires' => '6.5',
            'requires_php' => '8.2',
        ]);
    }

    public function pluginZip(Request $request)
    {
        $this->site($request);

        return response()->download(\App\Support\ConnectorPlugin::zip(), 'acme-change-connector.zip');
    }

    private function site(Request $request): Site
    {
        $site = $this->connector->siteForKey($request->bearerToken());
        abort_unless($site, 401, 'This key is not recognised. Make a new connection code in ACME Change.');

        if (! $site->plugin_seen_at || $site->plugin_seen_at->lt(now()->subMinute())) {
            $site->forceFill(['plugin_seen_at' => now()])->saveQuietly();
        }
        app(\App\Services\ConnectorAlerts::class)->seenFrom($site, (string) $request->ip());

        return $site;
    }

    private function signed(array $payload): \Illuminate\Http\Response
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response($body, 200, [
            'Content-Type' => 'application/json',
            'X-Acme-Signature' => $this->connector->sign($body),
        ])->setPrivate();
    }
}
