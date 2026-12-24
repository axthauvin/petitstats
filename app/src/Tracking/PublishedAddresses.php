<?php

declare(strict_types=1);

namespace Petitstats\Tracking;

use Petitstats\Database\DataDirectory;

/**
 * The lists of addresses AI companies publish for their robots. Anyone can
 * send ChatGPT's user agent, and scanners do: the address tells them apart.
 *
 * Each list is downloaded when first needed, then once a day, and the previous
 * copy keeps being used when its website cannot be reached.
 */
final class PublishedAddresses
{
    private const MAX_AGE_SECONDS = 86400;
    private const RETRY_SECONDS = 3600;
    private const MAX_BYTES = 2_000_000;

    /**
     * Whether the address is on one of the lists, or null when that cannot be told.
     *
     * @param list<string> $listUrls
     */
    public static function contains(array $listUrls, string $ip): ?bool
    {
        // A private address is a proxy's: the website did not pass on the robot's own.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }
        $isComplete = $listUrls !== [];
        foreach ($listUrls as $listUrl) {
            $prefixes = self::prefixes($listUrl);
            foreach ($prefixes as $prefix) {
                if (self::matches($ip, $prefix)) {
                    return true;
                }
            }
            $isComplete = $isComplete && $prefixes !== [];
        }
        // Nobody is called an impostor because a list could not be downloaded.
        return $isComplete ? false : null;
    }

    /** Where the copy of a list is kept. */
    public static function path(string $listUrl): string
    {
        return DataDirectory::path() . '/ai-addresses/' . sha1($listUrl) . '.json';
    }

    /** @return list<string> address blocks, such as "104.210.139.192/28" */
    private static function prefixes(string $listUrl): array
    {
        $path = self::path($listUrl);
        clearstatcache(true, $path);
        $checked = $path . '.checked';
        $isFresh = is_file($path) && filemtime($path) >= time() - self::MAX_AGE_SECONDS;
        $justTried = is_file($checked) && filemtime($checked) >= time() - self::RETRY_SECONDS;
        if (!$isFresh && !$justTried) {
            if (!is_dir(dirname($path))) {
                @mkdir(dirname($path), 0775, true);
            }
            // Before the download, so that requests received meanwhile do not start it again.
            @touch($checked);
            $body = self::download($listUrl);
            if ($body !== null && self::parse($body) !== []) {
                @file_put_contents($path, $body, LOCK_EX);
            }
        }
        return is_file($path) ? self::parse((string) file_get_contents($path)) : [];
    }

    /** @return list<string> */
    private static function parse(string $json): array
    {
        $list = json_decode($json, true);
        $prefixes = [];
        foreach (is_array($list) && is_array($list['prefixes'] ?? null) ? $list['prefixes'] : [] as $entry) {
            $prefix = is_array($entry) ? ($entry['ipv4Prefix'] ?? $entry['ipv6Prefix'] ?? null) : null;
            if (is_string($prefix)) {
                $prefixes[] = $prefix;
            }
        }
        return $prefixes;
    }

    private static function matches(string $ip, string $prefix): bool
    {
        [$network, $length] = array_pad(explode('/', $prefix, 2), 2, null);
        $address = @inet_pton($ip);
        $network = @inet_pton((string) $network);
        if ($address === false || $network === false || strlen($address) !== strlen($network)) {
            return false;
        }
        $bits = $length === null ? strlen($network) * 8 : (int) $length;
        $bytes = intdiv($bits, 8);
        if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        $mask = 0xFF << (8 - $bits % 8) & 0xFF;
        return $bits % 8 === 0 || (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }

    private static function download(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'Petitstats']);
            $body = curl_exec($curl);
            $isOk = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200;
            curl_close($curl);
            return $isOk && is_string($body) && strlen($body) <= self::MAX_BYTES ? $body : null;
        }
        $context = stream_context_create(['http' => ['header' => 'User-Agent: Petitstats', 'timeout' => 8]]);
        $body = @file_get_contents($url, false, $context, 0, self::MAX_BYTES);
        return is_string($body) ? $body : null;
    }
}
