<?php

declare(strict_types=1);

namespace Petitstats\Tracking;

/**
 * The AI robots a website reports (AiReads), told apart by what they come for:
 * an assistant opening a page to answer someone, or a crawler collecting pages
 * for a search index or a model.
 */
final class AiAgents
{
    /** An assistant opening the page while someone is asking it a question. */
    public const ANSWER = 'answer';
    /** A crawler collecting pages, with nobody waiting for an answer. */
    public const CRAWL = 'crawl';

    /** Google publishes several lists for the agents its users send. */
    private const GOOGLE = [
        'https://developers.google.com/static/crawling/ipranges/user-triggered-agents.json',
        'https://developers.google.com/static/crawling/ipranges/user-triggered-fetchers.json',
        'https://developers.google.com/static/crawling/ipranges/user-triggered-fetchers-google.json',
    ];
    private const ANTHROPIC = ['https://claude.com/crawling/bots.json'];

    /**
     * Checked in order. Each entry: name stored with the read, user agent token
     * (regex fragment), name shown, its domain, kind, and the lists of addresses
     * its operator publishes, when there are some.
     *
     * An assistant has the name of its traffic source (TrafficSource), so that
     * its reads and the visits it sends can be set side by side. Copilot is not
     * here: it reads pages under Bing's name.
     */
    private const AGENTS = [
        ['chatgpt-user', 'chatgpt-user', 'ChatGPT', 'chatgpt.com', self::ANSWER, ['https://openai.com/chatgpt-user.json']],
        ['claude-user', 'claude-user', 'Claude', 'claude.ai', self::ANSWER, self::ANTHROPIC],
        ['google-agent', 'google-agent', 'Gemini', 'gemini.google.com', self::ANSWER, self::GOOGLE],
        ['gemini', 'googleagent-|gemini-deep-research|gemini-cli', 'Gemini', 'gemini.google.com', self::ANSWER, null],
        ['gemini-notebook', 'google-gemininotebook|google-notebooklm', 'Gemini Notebook', 'notebooklm.google.com', self::ANSWER, self::GOOGLE],
        ['perplexity-user', 'perplexity-user', 'Perplexity', 'perplexity.ai', self::ANSWER, ['https://www.perplexity.ai/perplexity-user.json']],
        ['mistralai-user', 'mistralai-user', 'Mistral Le Chat', 'chat.mistral.ai', self::ANSWER, ['https://mistral.ai/mistralai-user-ips.json']],
        ['meta-externalfetcher', 'meta-externalfetcher', 'Meta AI', 'meta.ai', self::ANSWER, null],
        ['duckassistbot', 'duckassistbot', 'Duck.ai', 'duck.ai', self::ANSWER, ['https://duckduckgo.com/duckassistbot.json']],
        ['kimi-user', 'kimi-user|kimi-agent', 'Kimi', 'kimi.com', self::ANSWER, null],
        ['amzn-user', 'amzn-user', 'Alexa', 'amazon.com', self::ANSWER, null],
        ['manus-user', 'manus-user', 'Manus', 'manus.im', self::ANSWER, null],
        ['phindbot', 'phindbot', 'Phind', 'phind.com', self::ANSWER, null],
        ['shap-user', 'shap-user', 'Parallel', 'parallel.ai', self::ANSWER, null],
        ['oai-searchbot', 'oai-searchbot', 'ChatGPT search', 'openai.com', self::CRAWL, ['https://openai.com/searchbot.json']],
        ['claude-searchbot', 'claude-searchbot', 'Claude search', 'claude.ai', self::CRAWL, self::ANTHROPIC],
        ['perplexitybot', 'perplexitybot', 'Perplexity search', 'perplexity.ai', self::CRAWL, ['https://www.perplexity.ai/perplexitybot.json']],
        ['mistralai-index', 'mistralai-index|mistralai-training', 'Mistral', 'mistral.ai', self::CRAWL, null],
        ['meta-webindexer', 'meta-webindexer', 'Meta AI search', 'meta.ai', self::CRAWL, null],
        ['grokbot', 'grokbot|xai-grok|grok-deepsearch', 'Grok', 'grok.com', self::CRAWL, null],
        ['kimibot', 'kimi-searchbot|kimibot', 'Kimi search', 'kimi.com', self::CRAWL, null],
        ['gptbot', 'gptbot', 'GPTBot', 'openai.com', self::CRAWL, ['https://openai.com/gptbot.json']],
        ['claudebot', 'claudebot|anthropic-ai|claude-web', 'ClaudeBot', 'claude.ai', self::CRAWL, self::ANTHROPIC],
        ['ccbot', 'ccbot', 'Common Crawl', 'commoncrawl.org', self::CRAWL, ['https://index.commoncrawl.org/ccbot.json']],
        ['meta-externalagent', 'meta-externalagent', 'Meta', 'meta.com', self::CRAWL, null],
        ['applebot', 'applebot', 'Applebot', 'apple.com', self::CRAWL, ['https://search.developer.apple.com/applebot.json']],
        ['amazonbot', 'amazonbot|amzn-searchbot', 'Amazonbot', 'amazon.com', self::CRAWL, null],
        ['bytespider', 'bytespider', 'Bytespider', 'bytedance.com', self::CRAWL, null],
        ['deepseekbot', 'deepseekbot', 'DeepSeek', 'deepseek.com', self::CRAWL, null],
        ['qwenbot', 'qwenbot', 'Qwen', 'qwen.ai', self::CRAWL, null],
        ['youbot', 'youbot', 'You.com', 'you.com', self::CRAWL, null],
        ['exabot', 'exasearchbot|exabot', 'Exa', 'exa.ai', self::CRAWL, null],
        ['linkupbot', 'linkupbot', 'Linkup', 'linkup.so', self::CRAWL, null],
        ['tavilybot', 'tavilybot', 'Tavily', 'tavily.com', self::CRAWL, null],
        ['shapbot', 'shapbot', 'Parallel search', 'parallel.ai', self::CRAWL, null],
        ['cohere', 'cohere-ai|cohere-training', 'Cohere', 'cohere.com', self::CRAWL, null],
    ];

    /**
     * The AI robot this user agent belongs to, or null for anything else.
     *
     * @return array{id: string, name: string, domain: string, kind: string, ranges: ?list<string>}|null
     */
    public static function match(string $userAgent): ?array
    {
        foreach (self::AGENTS as [$id, $token, $name, $domain, $kind, $ranges]) {
            if (preg_match('~' . $token . '~i', $userAgent)) {
                // Coding tools open pages from their user's own computer, whose address is on no list.
                $anywhere = preg_match('~claude-code|gemini-cli~i', $userAgent) === 1;
                return ['id' => $id, 'name' => $name, 'domain' => $domain, 'kind' => $kind, 'ranges' => $anywhere ? null : $ranges];
            }
        }
        return null;
    }

    /**
     * A robot by the name stored with its reads.
     *
     * @return array{id: string, name: string, domain: string}
     */
    public static function find(string $id): array
    {
        static $agents = null;
        $agents ??= array_column(array_map(static fn(array $agent): array => ['id' => $agent[0], 'name' => $agent[2], 'domain' => $agent[3]], self::AGENTS), null, 'id');
        return $agents[$id] ?? ['id' => $id, 'name' => $id, 'domain' => ''];
    }

    /** @return list<string> the names stored with the reads of an AI, by the name shown */
    public static function idsOf(string $name): array
    {
        return array_column(array_filter(self::AGENTS, static fn(array $agent): bool => $agent[2] === $name), 0);
    }
}
