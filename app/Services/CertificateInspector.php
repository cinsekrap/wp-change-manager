<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Reads when a site's SSL certificate expires. Kept apart from the page checks
 * so tests can swap it out: it opens a raw socket, which Http::fake can't see.
 */
class CertificateInspector
{
    public const TIMEOUT_SECONDS = 10;

    /**
     * When the certificate served for this host expires, or null when it
     * can't be read (no OpenSSL, outbound 443 blocked, nothing listening).
     * Not knowing is not a failure: the page checks already catch a site
     * that can't be reached.
     */
    public function expiresAt(string $host): ?Carbon
    {
        // The domain may carry a port; certificates are on 443 regardless.
        $host = preg_replace('/:\d+$/', '', trim($host));

        if ($host === '' || ! function_exists('stream_socket_client') || ! function_exists('openssl_x509_parse')) {
            return null;
        }

        try {
            // Verification is off on purpose: an expired or mismatched
            // certificate is exactly the one whose date we want to read.
            $context = stream_context_create(['ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ]]);

            $client = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, self::TIMEOUT_SECONDS, STREAM_CLIENT_CONNECT, $context);

            if ($client === false) {
                return null;
            }

            $params = stream_context_get_params($client);
            fclose($client);

            $certificate = $params['options']['ssl']['peer_certificate'] ?? null;
            $parsed = $certificate ? openssl_x509_parse($certificate) : false;

            return isset($parsed['validTo_time_t']) ? Carbon::createFromTimestamp($parsed['validTo_time_t']) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
