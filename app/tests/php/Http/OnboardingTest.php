<?php

declare(strict_types=1);

namespace Petitstats\Tests\Http;

use Petitstats\Tests\PhpServer;
use PHPUnit\Framework\TestCase;

/** The first run, on an instance with no data at all. */
final class OnboardingTest extends TestCase
{
    private const PAGE = '/dashboard/onboarding.php';

    private string $dataDir;
    private PhpServer $server;
    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/petitstats-onboarding-' . bin2hex(random_bytes(6));
        mkdir($this->dataDir);
        $this->server = PhpServer::start(dirname(__DIR__, 3), ['PETITSTATS_DATA_DIR' => $this->dataDir] + getenv());
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        foreach (array_diff(scandir($this->dataDir) ?: [], ['.', '..']) as $file) {
            @unlink("{$this->dataDir}/{$file}");
        }
        @rmdir($this->dataDir);
    }

    public function testLeadsFromTheAccountToTheTrackingTag(): void
    {
        $this->assertStringContainsString('Welcome to Petitstats', $this->get(self::PAGE)['body']);
        $this->createAccount();
        $this->assertSame(self::PAGE . '?step=website', $this->submit('?step=database', ['driver' => 'sqlite'])['location']);

        $created = $this->submit('?step=website', ['domain' => 'https://Example.com/blog', 'name' => 'My blog']);
        $this->assertSame(self::PAGE . '?step=install&site=my_blog', $created['location']);
        $install = $this->get($created['location'])['body'];
        $this->assertStringContainsString('data-site-id=&quot;my_blog&quot;', $install);

        // Going back and sending the same domain again must not create a second website.
        $this->assertSame($created['location'], $this->submit('?step=website', ['domain' => 'example.com'])['location']);
    }

    public function testEveryStepLeadsBackToThePreviousOne(): void
    {
        $this->assertStringContainsString('id="backLink" href="/dashboard/onboarding.php"', $this->get(self::PAGE . '?step=account')['body']);
        $this->createAccount();
        $this->submit('?step=website', ['domain' => 'exmaple.com']);

        foreach (['install' => 'website', 'website' => 'database', 'database' => 'account'] as $step => $previous) {
            $page = $this->get(self::PAGE . "?step={$step}&site=exmaple_com")['body'];
            $this->assertStringContainsString("id=\"backLink\" href=\"/dashboard/onboarding.php?step={$previous}&amp;site=exmaple_com\"", $page);
        }
        $account = $this->get(self::PAGE . '?step=account&site=exmaple_com')['body'];
        $this->assertStringContainsString('Your account is ready', $account);
        $this->assertStringNotContainsString('name="password"', $account);
        $this->assertSame(self::PAGE . '?step=website&site=exmaple_com', $this->submit('?step=database&site=exmaple_com', ['driver' => 'sqlite'])['location']);

        // Correcting the domain changes the website instead of adding a second one.
        $this->assertStringContainsString('value="exmaple.com"', $this->get(self::PAGE . '?step=website&site=exmaple_com')['body']);
        $this->submit('?step=website&site=exmaple_com', ['domain' => 'example.com', 'name' => 'My blog']);
        $sites = json_decode((string) file_get_contents($this->dataDir . '/sites.json'), true);
        $this->assertSame([['My blog', 'example.com', ['example.com']]], array_map(static fn(array $site): array => [$site['name'], $site['domain'], $site['allowed_domains']], $sites));
    }

    public function testExplainsAVisitRefusedBecauseOfItsDomainAndAllowsIt(): void
    {
        $this->createAccount();
        $this->submit('?step=website', ['domain' => 'example.com']);
        $site = json_decode((string) file_get_contents($this->dataDir . '/sites.json'), true)[0];
        $visit = ['site_id' => $site['id'], 'site_key' => $site['write_key'], 'name' => 'pageview', 'data' => ['url' => '/']];
        $status = fn(): array => json_decode($this->get('/dashboard/src/api/sites.php?action=install-status&id=example_com')['body'], true);
        $this->assertNull($status()['refused_host']);

        $this->sendJson('POST', '/track.php', $visit, ['Origin: http://localhost:5500']);
        $this->assertSame([false, 'localhost', true], [$status()['received'], $status()['refused_host'], $status()['refused_is_local']]);

        preg_match('/data-csrf="([^"]+)"/', $this->get(self::PAGE . '?step=install&site=example_com')['body'], $csrf);
        $this->sendJson('PATCH', '/dashboard/src/api/sites.php', ['id' => $site['id'], 'allow_localhost' => true], ['X-CSRF-Token: ' . ($csrf[1] ?? '')]);
        $this->assertNull($status()['refused_host']);

        $this->sendJson('POST', '/track.php', $visit, ['Origin: http://localhost:5500']);
        $this->assertTrue($status()['received']);

        $this->cookies = [];
        $this->assertStringNotContainsString('refused_host', $this->get('/dashboard/src/api/sites.php?action=install-status&id=example_com')['body']);
    }

    public function testExplainsWhatIsWrongAndKeepsWhatWasTyped(): void
    {
        $account = $this->submit('?step=account', ['email' => 'admin@example.com', 'password' => 'too-weak-password'])['body'];
        $this->assertStringContainsString('Use uppercase', $account);
        $this->assertStringContainsString('value="admin@example.com"', $account);

        $this->createAccount();
        $website = $this->submit('?step=website', ['domain' => 'not a domain'])['body'];
        $this->assertStringContainsString('Enter the domain of your website', $website);
        $this->assertStringContainsString('value="not a domain"', $website);
    }

    public function testOnlyTheAdministratorReachesTheOtherSteps(): void
    {
        foreach (['database', 'website', 'install'] as $step) {
            $this->assertSame('/dashboard/login.php', $this->get(self::PAGE . "?step={$step}")['location']);
        }
        $this->createAccount();
        $this->cookies = [];
        foreach (['', '?step=account', '?step=database', '?step=website', '?step=install'] as $query) {
            $this->assertSame('/dashboard/login.php', $this->get(self::PAGE . $query)['location']);
        }
    }

    private function createAccount(): void
    {
        $password = 'Aa1!' . bin2hex(random_bytes(8));
        $this->assertSame(self::PAGE . '?step=database', $this->submit('?step=account', ['email' => 'admin@example.com', 'password' => $password])['location']);
    }

    /**
     * @param array<string, string> $fields
     * @return array{body: string, location: string}
     */
    private function submit(string $query, array $fields): array
    {
        preg_match('/name="csrf" value="([^"]+)"/', $this->get(self::PAGE . $query)['body'], $csrf);
        return $this->request(self::PAGE . $query, ['csrf' => $csrf[1] ?? ''] + $fields);
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $headers
     */
    private function sendJson(string $method, string $path, array $body, array $headers): void
    {
        file_get_contents($this->server->url . $path, false, stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", [
                'Cookie: ' . http_build_query($this->cookies, '', '; '),
                'Content-Type: application/json',
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
                ...$headers,
            ]),
            'content' => json_encode($body),
            'ignore_errors' => true,
        ]]));
    }

    /** @return array{body: string, location: string} */
    private function get(string $path): array
    {
        return $this->request($path);
    }

    /**
     * @param array<string, string>|null $fields
     * @return array{body: string, location: string}
     */
    private function request(string $path, ?array $fields = null): array
    {
        $cookies = http_build_query($this->cookies, '', '; ');
        $body = (string) file_get_contents($this->server->url . $path, false, stream_context_create(['http' => [
            'method' => $fields === null ? 'GET' : 'POST',
            'header' => "Cookie: {$cookies}\r\nContent-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($fields ?? []),
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]));
        $location = '';
        foreach ($http_response_header as $header) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $cookie)) {
                $this->cookies[$cookie[1]] = urldecode($cookie[2]);
            } elseif (preg_match('/^Location: (.+)$/i', $header, $target)) {
                $location = $target[1];
            }
        }
        return ['body' => $body, 'location' => $location];
    }
}
