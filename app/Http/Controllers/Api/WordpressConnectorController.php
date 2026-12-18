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
    public function __construct(private WordpressConnector $connector) {}

    /** The approved changes waiting for this website, signed. */
    public function changes(Request $request)
    {
        $site = $this->site($request);

        return $this->signed([
            'site' => $site->name,
            'generated_at' => now()->toIso8601String(),
            'changes' => $this->connector->waitingFor($site),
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
            $stored++;
        }

        return $this->signed(['stored' => $stored]);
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
