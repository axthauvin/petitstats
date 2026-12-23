<?php

declare(strict_types=1);

namespace Petitstats\Tests\Http;

use Petitstats\Tests\PhpServer;
use PHPUnit\Framework\TestCase;

/** Importing creates websites and changes their settings, so it is reserved to administrators. */
final class ImportAuthTest extends TestCase
{
    private const API = '/dashboard/src/api/import.php';

    private string $dataDir;
    private PhpServer $server;
    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/petitstats-import-auth-' . bin2hex(random_bytes(6));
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

    public function testAMemberCannotUseTheImport(): void
    {
        $admin = $this->signUpAdmin();
        $this->signUpMember();
        $csrf = $this->csrf();
        $sitesBefore = (string) @file_get_contents($this->dataDir . '/sites.json');

        $refused = [
            'providers' => $this->request(self::API . '?action=providers'),
            'inspect' => $this->request(self::API . '?action=inspect', ['csrf' => $csrf, 'provider' => 'petitstats', 'server_path' => 'composer.json']),
            'import' => $this->request(self::API, ['csrf' => $csrf, 'provider' => 'petitstats', 'server_path' => 'composer.json', 'site_id' => 'member_site', 'retention_days' => '1']),
        ];
        foreach ($refused as $action => $response) {
            $this->assertSame(403, $response['status'], "{$action}: {$response['body']}");
            $this->assertSame(['error' => 'Administrator access required.'], json_decode($response['body'], true), $action);
        }
        $this->assertSame($sitesBefore, (string) @file_get_contents($this->dataDir . '/sites.json'));

        $this->cookies = $admin;
        $providers = $this->request(self::API . '?action=providers');
        $this->assertSame(200, $providers['status'], $providers['body']);
        $this->assertTrue(json_decode($providers['body'], true)['success'] ?? false);
    }

    public function testTheDashboardOffersTheImportToAdministratorsOnly(): void
    {
        $buttons = ['btnWebsitesAddSite', 'btnPortalImport', 'btnSidebarImport'];
        $this->signUpAdmin();
        $page = $this->request('/dashboard/')['body'];
        foreach ($buttons as $button) {
            $this->assertStringContainsString("id=\"{$button}\"", $page);
        }

        $this->signUpMember();
        $page = $this->request('/dashboard/')['body'];
        $this->assertStringContainsString('window.PETITSTATS_ADMIN = false', $page);
        foreach ($buttons as $button) {
            $this->assertStringNotContainsString($button, $page);
        }
    }

    public function testAVisitorMustSignIn(): void
    {
        $this->signUpAdmin();
        $this->cookies = [];
        $this->assertSame(401, $this->request(self::API . '?action=providers')['status']);
    }

    /**
     * Creates the first account through the onboarding.
     *
     * @return array<string, string> its session cookies
     */
    private function signUpAdmin(): array
    {
        $page = '/dashboard/onboarding.php?step=account';
        preg_match('/name="csrf" value="([^"]+)"/', $this->request($page)['body'], $csrf);
        $created = $this->request($page, ['csrf' => $csrf[1] ?? '', 'email' => 'admin@example.com', 'password' => 'Aa1!' . bin2hex(random_bytes(8))]);
        $this->assertSame(302, $created['status'], $created['body']);
        return $this->cookies;
    }

    /** Invites a member as the administrator, then signs in as that member. */
    private function signUpMember(): void
    {
        $invite = $this->request('/dashboard/src/api/users.php', json: ['email' => 'member@example.com'], headers: ['X-CSRF-Token: ' . $this->csrf()]);
        parse_str((string) parse_url((string) (json_decode($invite['body'], true)['invite_url'] ?? ''), PHP_URL_QUERY), $query);
        $this->assertIsString($query['token'] ?? null, $invite['body']);

        $this->cookies = [];
        $page = '/dashboard/accept-invite.php?token=' . urlencode($query['token']);
        preg_match('/name="csrf" value="([^"]+)"/', $this->request($page)['body'], $csrf);
        $accepted = $this->request($page, ['csrf' => $csrf[1] ?? '', 'token' => $query['token'], 'password' => 'Bb2@' . bin2hex(random_bytes(8))]);
        $this->assertSame('/dashboard/#websites', $accepted['location'], $accepted['body']);
    }

    /** The CSRF token of the signed-in session, as the dashboard gives it to its API client. */
    private function csrf(): string
    {
        preg_match('/<meta name="csrf-token" content="([^"]+)"/', $this->request('/dashboard/')['body'], $csrf);
        $this->assertNotEmpty($csrf[1] ?? '');
        return $csrf[1];
    }

    /**
     * @param array<string, string>|null $fields a form to POST
     * @param array<string, mixed>|null $json a JSON body to POST
     * @param list<string> $headers
     * @return array{status: int, body: string, location: string}
     */
    private function request(string $path, ?array $fields = null, ?array $json = null, array $headers = []): array
    {
        $headers[] = 'Cookie: ' . http_build_query($this->cookies, '', '; ');
        $headers[] = 'Content-Type: ' . ($json === null ? 'application/x-www-form-urlencoded' : 'application/json');
        $body = (string) file_get_contents($this->server->url . $path, false, stream_context_create(['http' => [
            'method' => $fields === null && $json === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $json === null ? http_build_query($fields ?? []) : json_encode($json),
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]));
        $status = 0;
        $location = '';
        foreach ($http_response_header as $header) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $header, $line)) {
                $status = (int) $line[1];
            } elseif (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $cookie)) {
                $this->cookies[$cookie[1]] = urldecode($cookie[2]);
            } elseif (preg_match('/^Location: (.+)$/i', $header, $target)) {
                $location = $target[1];
            }
        }
        return ['status' => $status, 'body' => $body, 'location' => $location];
    }
}
