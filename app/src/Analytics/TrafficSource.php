<?php

declare(strict_types=1);

namespace Petitstats\Analytics;

/** Human-friendly names for the referrers people actually recognise. */
final class TrafficSource
{
    /**
     * Sources people recognise, by the hosts (and Android app ids) their visits
     * come from. A UTM source written as a word (utm_source=tiktok) matches a
     * source by its id, its name or one of its aliases (fb, ig, li, yt...).
     *
     * @var array<string, array{name: string, domain: string, url: string, category: string, hosts: string[], aliases?: string[]}>
     */
    private const KNOWN = [
        // Search engines
        'google' => ['name' => 'Google', 'domain' => 'google.com', 'url' => 'https://www.google.com', 'category' => 'search', 'hosts' => ['google.com', 'com.google.android.googlequicksearchbox'], 'aliases' => ['adwords', 'googleads', 'gads', 'google_ads']],
        'bing' => ['name' => 'Bing', 'domain' => 'bing.com', 'url' => 'https://www.bing.com', 'category' => 'search', 'hosts' => ['bing.com']],
        'duckduckgo' => ['name' => 'DuckDuckGo', 'domain' => 'duckduckgo.com', 'url' => 'https://duckduckgo.com', 'category' => 'search', 'hosts' => ['duckduckgo.com'], 'aliases' => ['ddg']],
        'brave-search' => ['name' => 'Brave Search', 'domain' => 'search.brave.com', 'url' => 'https://search.brave.com', 'category' => 'search', 'hosts' => ['search.brave.com'], 'aliases' => ['brave']],
        'kagi' => ['name' => 'Kagi', 'domain' => 'kagi.com', 'url' => 'https://kagi.com', 'category' => 'search', 'hosts' => ['kagi.com']],
        'ecosia' => ['name' => 'Ecosia', 'domain' => 'ecosia.org', 'url' => 'https://www.ecosia.org', 'category' => 'search', 'hosts' => ['ecosia.org']],
        'qwant' => ['name' => 'Qwant', 'domain' => 'qwant.com', 'url' => 'https://www.qwant.com', 'category' => 'search', 'hosts' => ['qwant.com']],
        'startpage' => ['name' => 'Startpage', 'domain' => 'startpage.com', 'url' => 'https://www.startpage.com', 'category' => 'search', 'hosts' => ['startpage.com']],
        'yahoo' => ['name' => 'Yahoo', 'domain' => 'yahoo.com', 'url' => 'https://search.yahoo.com', 'category' => 'search', 'hosts' => ['yahoo.com', 'yahoo.co.jp']],
        'yandex' => ['name' => 'Yandex', 'domain' => 'yandex.com', 'url' => 'https://yandex.com', 'category' => 'search', 'hosts' => ['yandex.com', 'yandex.ru', 'ya.ru']],
        'baidu' => ['name' => 'Baidu', 'domain' => 'baidu.com', 'url' => 'https://www.baidu.com', 'category' => 'search', 'hosts' => ['baidu.com']],
        'naver' => ['name' => 'Naver', 'domain' => 'naver.com', 'url' => 'https://www.naver.com', 'category' => 'search', 'hosts' => ['naver.com']],
        'seznam' => ['name' => 'Seznam', 'domain' => 'seznam.cz', 'url' => 'https://www.seznam.cz', 'category' => 'search', 'hosts' => ['seznam.cz']],
        'lilo' => ['name' => 'Lilo', 'domain' => 'lilo.org', 'url' => 'https://search.lilo.org', 'category' => 'search', 'hosts' => ['lilo.org']],
        'mojeek' => ['name' => 'Mojeek', 'domain' => 'mojeek.com', 'url' => 'https://www.mojeek.com', 'category' => 'search', 'hosts' => ['mojeek.com']],
        'aol' => ['name' => 'AOL', 'domain' => 'aol.com', 'url' => 'https://search.aol.com', 'category' => 'search', 'hosts' => ['aol.com']],
        'ask' => ['name' => 'Ask', 'domain' => 'ask.com', 'url' => 'https://www.ask.com', 'category' => 'search', 'hosts' => ['ask.com']],
        'yep' => ['name' => 'Yep', 'domain' => 'yep.com', 'url' => 'https://yep.com', 'category' => 'search', 'hosts' => ['yep.com']],
        'presearch' => ['name' => 'Presearch', 'domain' => 'presearch.com', 'url' => 'https://presearch.com', 'category' => 'search', 'hosts' => ['presearch.com', 'presearch.org']],
        // AI assistants
        'chatgpt' => ['name' => 'ChatGPT', 'domain' => 'chatgpt.com', 'url' => 'https://chatgpt.com', 'category' => 'ai', 'hosts' => ['chatgpt.com', 'chat.openai.com', 'com.openai.chatgpt'], 'aliases' => ['openai']],
        'claude' => ['name' => 'Claude', 'domain' => 'claude.ai', 'url' => 'https://claude.ai', 'category' => 'ai', 'hosts' => ['claude.ai', 'com.anthropic.claude']],
        'perplexity' => ['name' => 'Perplexity', 'domain' => 'perplexity.ai', 'url' => 'https://www.perplexity.ai', 'category' => 'ai', 'hosts' => ['perplexity.ai']],
        'gemini' => ['name' => 'Gemini', 'domain' => 'gemini.google.com', 'url' => 'https://gemini.google.com', 'category' => 'ai', 'hosts' => ['gemini.google.com', 'bard.google.com']],
        'copilot' => ['name' => 'Copilot', 'domain' => 'copilot.microsoft.com', 'url' => 'https://copilot.microsoft.com', 'category' => 'ai', 'hosts' => ['copilot.microsoft.com']],
        'grok' => ['name' => 'Grok', 'domain' => 'grok.com', 'url' => 'https://grok.com', 'category' => 'ai', 'hosts' => ['grok.com']],
        'meta-ai' => ['name' => 'Meta AI', 'domain' => 'meta.ai', 'url' => 'https://www.meta.ai', 'category' => 'ai', 'hosts' => ['meta.ai']],
        'mistral' => ['name' => 'Mistral Le Chat', 'domain' => 'chat.mistral.ai', 'url' => 'https://chat.mistral.ai', 'category' => 'ai', 'hosts' => ['mistral.ai'], 'aliases' => ['lechat']],
        'deepseek' => ['name' => 'DeepSeek', 'domain' => 'deepseek.com', 'url' => 'https://chat.deepseek.com', 'category' => 'ai', 'hosts' => ['deepseek.com']],
        'duck-ai' => ['name' => 'Duck.ai', 'domain' => 'duck.ai', 'url' => 'https://duck.ai', 'category' => 'ai', 'hosts' => ['duck.ai']],
        'poe' => ['name' => 'Poe', 'domain' => 'poe.com', 'url' => 'https://poe.com', 'category' => 'ai', 'hosts' => ['poe.com']],
        'huggingchat' => ['name' => 'HuggingChat', 'domain' => 'huggingface.co', 'url' => 'https://huggingface.co/chat', 'category' => 'ai', 'hosts' => ['huggingface.co'], 'aliases' => ['huggingface']],
        'qwen' => ['name' => 'Qwen', 'domain' => 'qwen.ai', 'url' => 'https://qwen.ai', 'category' => 'ai', 'hosts' => ['qwen.ai']],
        'kimi' => ['name' => 'Kimi', 'domain' => 'kimi.com', 'url' => 'https://kimi.com', 'category' => 'ai', 'hosts' => ['kimi.com', 'moonshot.cn']],
        'you-com' => ['name' => 'You.com', 'domain' => 'you.com', 'url' => 'https://you.com', 'category' => 'ai', 'hosts' => ['you.com']],
        'phind' => ['name' => 'Phind', 'domain' => 'phind.com', 'url' => 'https://www.phind.com', 'category' => 'ai', 'hosts' => ['phind.com']],
        'pi' => ['name' => 'Pi', 'domain' => 'pi.ai', 'url' => 'https://pi.ai', 'category' => 'ai', 'hosts' => ['pi.ai']],
        'character-ai' => ['name' => 'Character.AI', 'domain' => 'character.ai', 'url' => 'https://character.ai', 'category' => 'ai', 'hosts' => ['character.ai']],
        'replika' => ['name' => 'Replika', 'domain' => 'replika.com', 'url' => 'https://replika.com', 'category' => 'ai', 'hosts' => ['replika.com']],
        'manus' => ['name' => 'Manus', 'domain' => 'manus.im', 'url' => 'https://manus.im', 'category' => 'ai', 'hosts' => ['manus.im']],
        'genspark' => ['name' => 'Genspark', 'domain' => 'genspark.ai', 'url' => 'https://www.genspark.ai', 'category' => 'ai', 'hosts' => ['genspark.ai']],
        'felo' => ['name' => 'Felo', 'domain' => 'felo.ai', 'url' => 'https://felo.ai', 'category' => 'ai', 'hosts' => ['felo.ai']],
        'andi' => ['name' => 'Andi', 'domain' => 'andisearch.com', 'url' => 'https://andisearch.com', 'category' => 'ai', 'hosts' => ['andisearch.com']],
        // Social networks and communities
        'facebook' => ['name' => 'Facebook', 'domain' => 'facebook.com', 'url' => 'https://www.facebook.com', 'category' => 'social', 'hosts' => ['facebook.com', 'fb.com', 'fb.me', 'com.facebook.katana', 'com.facebook.lite'], 'aliases' => ['fb', 'meta', 'fbads', 'facebook_ads']],
        'instagram' => ['name' => 'Instagram', 'domain' => 'instagram.com', 'url' => 'https://www.instagram.com', 'category' => 'social', 'hosts' => ['instagram.com', 'com.instagram.android'], 'aliases' => ['ig', 'insta']],
        'threads' => ['name' => 'Threads', 'domain' => 'threads.net', 'url' => 'https://www.threads.net', 'category' => 'social', 'hosts' => ['threads.net', 'threads.com']],
        'linkedin' => ['name' => 'LinkedIn', 'domain' => 'linkedin.com', 'url' => 'https://www.linkedin.com', 'category' => 'social', 'hosts' => ['linkedin.com', 'lnkd.in', 'com.linkedin.android'], 'aliases' => ['li', 'lnkd']],
        'x' => ['name' => 'X', 'domain' => 'x.com', 'url' => 'https://x.com', 'category' => 'social', 'hosts' => ['x.com', 'twitter.com', 't.co', 'com.twitter.android'], 'aliases' => ['twitter', 'tw']],
        'bluesky' => ['name' => 'Bluesky', 'domain' => 'bsky.app', 'url' => 'https://bsky.app', 'category' => 'social', 'hosts' => ['bsky.app', 'bsky.social'], 'aliases' => ['bsky']],
        'mastodon' => ['name' => 'Mastodon', 'domain' => 'mastodon.social', 'url' => 'https://mastodon.social', 'category' => 'social', 'hosts' => ['mastodon.social', 'mastodon.online', 'mstdn.social']],
        'reddit' => ['name' => 'Reddit', 'domain' => 'reddit.com', 'url' => 'https://www.reddit.com', 'category' => 'social', 'hosts' => ['reddit.com', 'redd.it', 'com.reddit.frontpage']],
        'tiktok' => ['name' => 'TikTok', 'domain' => 'tiktok.com', 'url' => 'https://www.tiktok.com', 'category' => 'social', 'hosts' => ['tiktok.com', 'com.zhiliaoapp.musically'], 'aliases' => ['tt', 'tiktok_ads', 'tiktokads']],
        'youtube' => ['name' => 'YouTube', 'domain' => 'youtube.com', 'url' => 'https://www.youtube.com', 'category' => 'social', 'hosts' => ['youtube.com', 'youtu.be', 'com.google.android.youtube'], 'aliases' => ['yt']],
        'pinterest' => ['name' => 'Pinterest', 'domain' => 'pinterest.com', 'url' => 'https://www.pinterest.com', 'category' => 'social', 'hosts' => ['pinterest.com', 'pinterest.fr', 'pinterest.co.uk', 'pinterest.de', 'pinterest.ca', 'pin.it'], 'aliases' => ['pin']],
        'snapchat' => ['name' => 'Snapchat', 'domain' => 'snapchat.com', 'url' => 'https://www.snapchat.com', 'category' => 'social', 'hosts' => ['snapchat.com'], 'aliases' => ['snap']],
        'tumblr' => ['name' => 'Tumblr', 'domain' => 'tumblr.com', 'url' => 'https://www.tumblr.com', 'category' => 'social', 'hosts' => ['tumblr.com']],
        'quora' => ['name' => 'Quora', 'domain' => 'quora.com', 'url' => 'https://www.quora.com', 'category' => 'social', 'hosts' => ['quora.com']],
        'twitch' => ['name' => 'Twitch', 'domain' => 'twitch.tv', 'url' => 'https://www.twitch.tv', 'category' => 'social', 'hosts' => ['twitch.tv']],
        'vimeo' => ['name' => 'Vimeo', 'domain' => 'vimeo.com', 'url' => 'https://vimeo.com', 'category' => 'social', 'hosts' => ['vimeo.com']],
        'dailymotion' => ['name' => 'Dailymotion', 'domain' => 'dailymotion.com', 'url' => 'https://www.dailymotion.com', 'category' => 'social', 'hosts' => ['dailymotion.com', 'dai.ly']],
        'spotify' => ['name' => 'Spotify', 'domain' => 'spotify.com', 'url' => 'https://open.spotify.com', 'category' => 'social', 'hosts' => ['spotify.com']],
        'vk' => ['name' => 'VK', 'domain' => 'vk.com', 'url' => 'https://vk.com', 'category' => 'social', 'hosts' => ['vk.com']],
        'weibo' => ['name' => 'Weibo', 'domain' => 'weibo.com', 'url' => 'https://weibo.com', 'category' => 'social', 'hosts' => ['weibo.com', 'weibo.cn']],
        'xing' => ['name' => 'XING', 'domain' => 'xing.com', 'url' => 'https://www.xing.com', 'category' => 'social', 'hosts' => ['xing.com']],
        'hacker-news' => ['name' => 'Hacker News', 'domain' => 'news.ycombinator.com', 'url' => 'https://news.ycombinator.com', 'category' => 'social', 'hosts' => ['news.ycombinator.com'], 'aliases' => ['hn', 'ycombinator']],
        'product-hunt' => ['name' => 'Product Hunt', 'domain' => 'producthunt.com', 'url' => 'https://www.producthunt.com', 'category' => 'social', 'hosts' => ['producthunt.com']],
        'lobsters' => ['name' => 'Lobsters', 'domain' => 'lobste.rs', 'url' => 'https://lobste.rs', 'category' => 'social', 'hosts' => ['lobste.rs']],
        'github' => ['name' => 'GitHub', 'domain' => 'github.com', 'url' => 'https://github.com', 'category' => 'social', 'hosts' => ['github.com']],
        'gitlab' => ['name' => 'GitLab', 'domain' => 'gitlab.com', 'url' => 'https://gitlab.com', 'category' => 'social', 'hosts' => ['gitlab.com']],
        'stack-overflow' => ['name' => 'Stack Overflow', 'domain' => 'stackoverflow.com', 'url' => 'https://stackoverflow.com', 'category' => 'social', 'hosts' => ['stackoverflow.com']],
        'dev-to' => ['name' => 'DEV', 'domain' => 'dev.to', 'url' => 'https://dev.to', 'category' => 'social', 'hosts' => ['dev.to'], 'aliases' => ['devto']],
        'medium' => ['name' => 'Medium', 'domain' => 'medium.com', 'url' => 'https://medium.com', 'category' => 'social', 'hosts' => ['medium.com']],
        'substack' => ['name' => 'Substack', 'domain' => 'substack.com', 'url' => 'https://substack.com', 'category' => 'social', 'hosts' => ['substack.com']],
        'linktree' => ['name' => 'Linktree', 'domain' => 'linktr.ee', 'url' => 'https://linktr.ee', 'category' => 'social', 'hosts' => ['linktr.ee'], 'aliases' => ['linktr']],
        'google-news' => ['name' => 'Google News', 'domain' => 'news.google.com', 'url' => 'https://news.google.com', 'category' => 'social', 'hosts' => ['news.google.com']],
        'flipboard' => ['name' => 'Flipboard', 'domain' => 'flipboard.com', 'url' => 'https://flipboard.com', 'category' => 'social', 'hosts' => ['flipboard.com']],
        'feedly' => ['name' => 'Feedly', 'domain' => 'feedly.com', 'url' => 'https://feedly.com', 'category' => 'social', 'hosts' => ['feedly.com']],
        // Messaging
        'whatsapp' => ['name' => 'WhatsApp', 'domain' => 'whatsapp.com', 'url' => 'https://www.whatsapp.com', 'category' => 'social', 'hosts' => ['whatsapp.com', 'wa.me', 'com.whatsapp'], 'aliases' => ['wa']],
        'messenger' => ['name' => 'Messenger', 'domain' => 'messenger.com', 'url' => 'https://www.messenger.com', 'category' => 'social', 'hosts' => ['messenger.com', 'm.me', 'com.facebook.orca']],
        'telegram' => ['name' => 'Telegram', 'domain' => 'telegram.org', 'url' => 'https://telegram.org', 'category' => 'social', 'hosts' => ['telegram.org', 't.me', 'telegram.me', 'org.telegram.messenger'], 'aliases' => ['tg']],
        'discord' => ['name' => 'Discord', 'domain' => 'discord.com', 'url' => 'https://discord.com', 'category' => 'social', 'hosts' => ['discord.com', 'discord.gg', 'discordapp.com']],
        'slack' => ['name' => 'Slack', 'domain' => 'slack.com', 'url' => 'https://slack.com', 'category' => 'social', 'hosts' => ['slack.com', 'com.slack']],
        'teams' => ['name' => 'Microsoft Teams', 'domain' => 'teams.microsoft.com', 'url' => 'https://teams.microsoft.com', 'category' => 'social', 'hosts' => ['teams.microsoft.com', 'teams.live.com'], 'aliases' => ['msteams']],
        'signal' => ['name' => 'Signal', 'domain' => 'signal.org', 'url' => 'https://signal.org', 'category' => 'social', 'hosts' => ['signal.org', 'signal.me']],
        // Email
        'gmail' => ['name' => 'Gmail', 'domain' => 'mail.google.com', 'url' => 'https://mail.google.com', 'category' => 'email', 'hosts' => ['mail.google.com', 'gmail.com', 'com.google.android.gm']],
        'outlook' => ['name' => 'Outlook', 'domain' => 'outlook.com', 'url' => 'https://outlook.com', 'category' => 'email', 'hosts' => ['outlook.com', 'outlook.office.com', 'outlook.office365.com', 'outlook.live.com', 'hotmail.com', 'live.com', 'com.microsoft.office.outlook']],
        'yahoo-mail' => ['name' => 'Yahoo Mail', 'domain' => 'mail.yahoo.com', 'url' => 'https://mail.yahoo.com', 'category' => 'email', 'hosts' => ['mail.yahoo.com']],
        'proton-mail' => ['name' => 'Proton Mail', 'domain' => 'proton.me', 'url' => 'https://mail.proton.me', 'category' => 'email', 'hosts' => ['mail.proton.me', 'protonmail.com', 'ch.protonmail.android']],
        'icloud-mail' => ['name' => 'iCloud Mail', 'domain' => 'icloud.com', 'url' => 'https://www.icloud.com/mail', 'category' => 'email', 'hosts' => ['icloud.com']],
        'gmx' => ['name' => 'GMX', 'domain' => 'gmx.net', 'url' => 'https://www.gmx.net', 'category' => 'email', 'hosts' => ['gmx.net', 'gmx.com', 'gmx.fr']],
        'laposte' => ['name' => 'La Poste Mail', 'domain' => 'laposte.net', 'url' => 'https://www.laposte.net', 'category' => 'email', 'hosts' => ['laposte.net']],
    ];

    /** @param array<string, mixed> $data @return array{id: string, name: string, domain: ?string, url: ?string, category: string} */
    public static function fromData(array $data): array
    {
        $referrer = trim((string) ($data['referrer'] ?? ''));
        if ($referrer !== '' && strtolower($referrer) !== 'null') {
            return self::fromValue($referrer, 'referral');
        }

        $utm = is_array($data['utm'] ?? null) ? $data['utm'] : [];
        $source = trim((string) ($data['utm_source'] ?? $utm['utm_source'] ?? ''));
        return $source !== '' ? self::fromValue($source, 'campaign') : self::direct();
    }

    /** @return array{id: string, name: string, domain: ?string, url: ?string, category: string} */
    private static function fromValue(string $value, string $fallbackCategory): array
    {
        // A plain word is a UTM source, not a website: tiktok, fb, newsletter.
        if (!str_contains($value, '.') && !str_contains($value, '://')) {
            return self::fromWord($value, $fallbackCategory);
        }
        $host = self::host($value);
        $matchedId = null;
        $matchedSource = null;
        $matchedLength = 0;
        foreach (self::KNOWN as $id => $source) {
            foreach ($source['hosts'] as $knownHost) {
                if (($host === $knownHost || str_ends_with($host, '.' . $knownHost)) && strlen($knownHost) > $matchedLength) {
                    $matchedId = $id;
                    $matchedSource = $source;
                    $matchedLength = strlen($knownHost);
                }
            }
        }
        if ($matchedId !== null && $matchedSource !== null) {
            return ['id' => $matchedId] + array_diff_key($matchedSource, ['hosts' => true, 'aliases' => true]);
        }
        if (preg_match('/(^|\.)google\.[a-z.]+$/', $host)) {
            $source = self::KNOWN['google'];
            return ['id' => 'google'] + array_diff_key($source, ['hosts' => true, 'aliases' => true]);
        }
        if ($host !== '') {
            return ['id' => $host, 'name' => $host, 'domain' => $host, 'url' => 'https://' . $host, 'category' => $fallbackCategory];
        }
        return ['id' => 'utm:' . strtolower($value), 'name' => $value, 'domain' => null, 'url' => null, 'category' => $fallbackCategory];
    }

    /**
     * A UTM source written as a word: the known source it names, or the word
     * itself, without a website to link to.
     *
     * @return array{id: string, name: string, domain: ?string, url: ?string, category: string}
     */
    private static function fromWord(string $value, string $fallbackCategory): array
    {
        $word = self::word($value);
        if ($word === '') {
            return ['id' => 'utm:' . strtolower(trim($value)), 'name' => trim($value), 'domain' => null, 'url' => null, 'category' => $fallbackCategory];
        }
        foreach (self::KNOWN as $id => $source) {
            $names = array_merge([$id, $source['name']], $source['aliases'] ?? []);
            foreach ($names as $name) {
                if (self::word($name) === $word) {
                    return ['id' => $id] + array_diff_key($source, ['hosts' => true, 'aliases' => true]);
                }
            }
        }
        return ['id' => strtolower(trim($value)), 'name' => trim($value), 'domain' => null, 'url' => null, 'category' => $fallbackCategory];
    }

    /** "Hacker News", "hacker-news" and "hackernews" are the same word. */
    private static function word(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($value)) ?? '';
    }

    /** @return array{id: string, name: string, domain: ?string, url: ?string, category: string} */
    private static function direct(): array
    {
        return ['id' => 'direct', 'name' => 'Direct / None', 'domain' => null, 'url' => null, 'category' => 'direct'];
    }

    private static function host(string $value): string
    {
        $value = strtolower(trim($value));
        $url = str_contains($value, '://') ? $value : 'https://' . $value;
        $host = (string) (parse_url($url, PHP_URL_HOST) ?: '');
        return preg_replace('/^www\./', '', $host) ?? '';
    }
}
