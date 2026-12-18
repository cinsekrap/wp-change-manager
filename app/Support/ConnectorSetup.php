<?php

namespace App\Support;

use App\Models\SitemapPage;
use App\Models\Site;
use App\Models\WordpressPageValue;

/**
 * The steps to set up the WordPress plugin on a website, each ticked off by
 * what ACME Change can see for itself: a connection, pages received, and
 * what the plugin last said about itself.
 */
class ConnectorSetup
{
    /** @return list<array{key: string, title: string, done: bool, body: string, problems?: list<string>, action?: array{label: string, url: string, external: bool}}> */
    public static function steps(Site $site): array
    {
        $connected = (bool) ($site->plugin_key_hash && $site->plugin_seen_at);
        $status = $site->connector_status ?? [];
        $received = WordpressPageValue::where('site_id', $site->id)->count();
        $listed = SitemapPage::where('site_id', $site->id)->whereIn('cpt_slug', array_keys(AcfMap::all()))->count();
        $missing = collect($status['permissions'] ?? [])->filter(fn ($p) => ! empty($p['missing']));
        $adminsBlocked = $missing->contains(fn ($p) => in_array('administrator', $p['missing'], true));
        $roles = fn (array $r) => collect($r)->map(fn ($role) => ['administrator' => 'Administrators', 'editor' => 'Editors'][$role] ?? ucfirst($role))->join(' and ');
        $current = ConnectorPlugin::version();
        $upToDate = isset($status['version']) && version_compare($status['version'], $current, '>=');

        $steps = [
            [
                'key' => 'download',
                'title' => 'Download the plugin',
                'done' => $connected,
                'body' => 'It downloads as a zip file. Leave it zipped.',
                'action' => ['label' => 'Download the plugin', 'url' => route('admin.connector.plugin'), 'external' => false],
            ],
            [
                'key' => 'install',
                'title' => "Install it in {$site->name}'s WordPress",
                'done' => $connected,
                'body' => 'Sign in to WordPress as an administrator. On the page that opens, choose the zip file, click Install Now, then Activate Plugin. WordPress then takes you to the plugin\'s settings.',
                'action' => ['label' => 'Open WordPress’s upload page', 'url' => self::wpAdmin($site, 'plugin-install.php?tab=upload'), 'external' => true],
            ],
            [
                'key' => 'connect',
                'title' => 'Connect it to ACME Change',
                'done' => $connected,
                'body' => 'Click Connect to ACME Change. You\'ll come back here for a moment to approve it, then go straight back to WordPress.',
                'action' => ['label' => 'Open the plugin’s settings', 'url' => self::wpAdmin($site, 'options-general.php?page=acme-change-connector'), 'external' => true],
            ],
            [
                'key' => 'pages',
                'title' => 'Send each page’s wording',
                'done' => $received > 0,
                'body' => $received > 0
                    ? "Received the wording of {$received} ".str('page')->plural($received).($listed ? " (the website's list has {$listed} pages of the types ACME Change can change)" : '').'. Pages also send their wording whenever they\'re saved.'
                    : 'This happens by itself straight after connecting. If nothing arrives, click Send all pages now on the plugin\'s settings.',
            ],
            [
                'key' => 'permissions',
                'title' => 'Check administrators and editors can make the changes',
                // Editors may be kept off some types on purpose: only administrators must manage.
                'done' => $status !== [] && ! $adminsBlocked,
                'body' => match (true) {
                    $status === [] => 'The plugin reports this once it\'s connected.',
                    $missing->isEmpty() => 'They can edit every type of page that ACME Change makes changes to.',
                    $adminsBlocked => 'Administrators can\'t edit some types of page, so the plugin would refuse those changes. On the plugin\'s settings, click Give administrators these permissions.',
                    default => 'Administrators can edit every type of page. Editors can\'t edit the types below, so only administrators can make those changes. That\'s fine if it\'s on purpose.',
                },
                'problems' => $missing->map(fn ($p) => "{$p['label']}: ".$roles($p['missing']).' can\'t edit these')->values()->all(),
            ],
            [
                'key' => 'updates',
                'title' => 'Keep the plugin up to date',
                'done' => $upToDate && ($status['auto_update'] ?? false),
                'body' => match (true) {
                    $status === [] => 'The plugin reports this once it\'s connected.',
                    ! $upToDate => "It's on version {$status['version']}. Version {$current} will be offered under Dashboard › Updates within half a day.",
                    ! ($status['auto_update'] ?? false) => 'Automatic updates are off. On WordPress\'s Plugins page, click Enable auto-updates next to ACME Change Connector.',
                    default => "Version {$status['version']}, with automatic updates on. New versions install themselves.",
                },
            ],
        ];

        return $steps;
    }

    public static function allDone(Site $site): bool
    {
        return collect(self::steps($site))->every('done');
    }

    public static function wpAdmin(Site $site, string $path): string
    {
        return 'https://'.$site->domain.'/wp-admin/'.$path;
    }
}
