<?php

namespace Tey\Kit\Features\EarlyAccess\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Adds this app's hostname to the shared Turnstile widget (`kit.early_access.site_key`) through Cloudflare's API, keeping every hostname already on it.
 * Run by hand, once per app, with CLOUDFLARE_API_TOKEN (Turnstile edit) and CLOUDFLARE_ACCOUNT_ID in the environment. The app keeps neither.
 */
class HostnameCommand extends Command
{
    /** Widget fields Cloudflare sets itself (API: Update a Turnstile Widget), never sent back. */
    public const READ_ONLY = ['sitekey', 'secret', 'created_on', 'modified_on', 'deployed_via', 'last_modified_via'];

    /** The most hostnames one widget takes (the update's `domains` maxLength). */
    public const MAX_DOMAINS = 10;

    protected $signature = 'kit:early-access:hostname {hostname? : The hostname to add (default: app.url\'s host)}';

    protected $description = 'Add this app\'s hostname to the shared Turnstile widget (Cloudflare API).';

    public function handle(): int
    {
        $token = (string) getenv('CLOUDFLARE_API_TOKEN');
        $account = (string) getenv('CLOUDFLARE_ACCOUNT_ID');
        if ($token === '' || $account === '') {
            $this->error('Set CLOUDFLARE_API_TOKEN and CLOUDFLARE_ACCOUNT_ID in the environment for this run.');

            return self::FAILURE;
        }
        $hostname = strtolower((string) ($this->argument('hostname') ?? parse_url((string) config('app.url'), PHP_URL_HOST)));
        if (! preg_match('/\A[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/', $hostname)) {
            $this->error('Not a hostname: '.($hostname === '' ? '(none; set app.url or pass one)' : $hostname));

            return self::FAILURE;
        }
        $url = 'https://api.cloudflare.com/client/v4/accounts/'.rawurlencode($account).'/challenges/widgets/'.rawurlencode((string) config('kit.early_access.site_key'));
        $read = Http::withToken($token)->acceptJson()->get($url);
        $widget = $read->json('result');
        if (! $read->successful() || ! is_array($widget)) {
            $this->error('Cloudflare would not read the widget (HTTP '.$read->status().').');

            return self::FAILURE;
        }
        $domains = array_values((array) ($widget['domains'] ?? []));
        if (in_array($hostname, $domains, true)) {
            $this->info($hostname.' is already on the widget.');

            return self::SUCCESS;
        }
        if (count($domains) >= self::MAX_DOMAINS) {
            $this->error('The widget already has '.count($domains).' hostnames, Cloudflare\'s most ('.self::MAX_DOMAINS.'). Remove one in the dashboard first.');

            return self::FAILURE;
        }
        // Every field the widget has, sent back as read, less those Cloudflare sets itself; only domains changes.
        $body = array_diff_key($widget, array_flip(self::READ_ONLY));
        $body['domains'] = [...$domains, $hostname];
        $write = Http::withToken($token)->acceptJson()->asJson()->put($url, $body);
        if (! $write->successful() || $write->json('success') !== true) {
            $this->error('Cloudflare refused the change (HTTP '.$write->status().').');

            return self::FAILURE;
        }
        $this->info('Added '.$hostname.' to the widget ('.count($body['domains']).' hostnames).');

        return self::SUCCESS;
    }
}
