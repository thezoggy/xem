<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * Current behavior that is wrong or unsafe, recorded so it can't change unnoticed. Each test asserts
 * today's behavior; whoever fixes one (phase 5 for the page cache, phase 9 for security) should turn
 * it into a test of the fixed behavior.
 */
final class KnownIssuesTest extends WritingTestCase
{
    public function testSceneExceptionsEndpointFails(): void
    {
        // Queries tables that no longer exist (`element-map`); nothing on the site calls it.
        $response = self::client()->get('/api/sceneExcpetions');

        self::assertContainsPhpError($response);
        self::assertNull(json_decode((string) $response->getBody()));
    }

    public function testEpisodeAddressEndpointFails(): void
    {
        // Marked "//old"; queries tables that no longer exist (`location`, `element-map`, ...).
        $response = self::client()->get('/api/episodeAdress?show=73141&origin=tvdb&destination=scene&season=1&episode=1');

        self::assertContainsPhpError($response);
    }

    public function testLanguagesForSelectEndpointErrors(): void
    {
        // Calls buildSimpleLanguageArray() without its argument; nothing on the site calls it.
        self::assertContainsPhpError(self::client()->get('/api/getLanguagesForSelect'));
    }

    public function testImprintPageIsMissing(): void
    {
        // Index::imprint() loads views/index/imprint.php, which doesn't exist.
        self::assertSame(500, self::client()->get('/imprint')->getStatusCode());
    }

    public function testPageCacheIgnoresPostBodies(): void
    {
        // The page cache key is the URL only, so POSTs to a cached endpoint get the first answer.
        // Never enable the page cache on /map/single: the show editor POSTs to it.
        $first = self::post(self::client(), '/map/names', ['id' => '79824', 'origin' => 'tvdb']);
        $second = self::post(self::client(), '/map/names', ['id' => '354198', 'origin' => 'tvdb']);

        self::assertSame((string) $first->getBody(), (string) $second->getBody());
    }

    public function testDeletePassthruOnlyChecksForALogin(): void
    {
        // Naruto Shippuden is locked at level 4; test_user is level 1.
        $response = self::post(self::loginAs('test_user'), '/api/deletePassthru', ['element_id' => '4945', 'origin' => 'tvdb', 'destination' => 'anidb']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame(0, Database::value("SELECT COUNT(*) FROM passthrus WHERE element_id = 4945 AND type = 'absolute'"));
    }

    public function testNameUpdateOnlyChecksForALogin(): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/nameUpdate', ['name_id' => '7848', 'name' => 'Renamed by a level 1 user']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame('Renamed by a level 1 user', Database::value('SELECT name FROM names WHERE id = 7848'));
    }

    public function testApiLetsUsersEditPublicShowsUpToTheirLevel(): void
    {
        // The UI only offers editing on drafts below level 5, but the API only compares levels.
        $response = self::post(self::loginAs('test_user'), '/api/saveNewName', ['element_id' => '5580', 'name' => 'Renamed public show']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame('Renamed public show', Database::value('SELECT main_name FROM elements WHERE id = 5580'));
    }

    public function testEditorsCanSetLockLevelsAboveTheirOwn(): void
    {
        self::post(self::loginAs('test_editor'), '/xem/setLockLevel', ['element_id' => '5580', 'lvl' => '5']);

        self::assertSame(5, Database::value('SELECT status FROM elements WHERE id = 5580'));
    }

    public function testSessionCookieHasNoSecurityAttributes(): void
    {
        $response = self::post(self::client(), '/user/login', ['user' => 'test_user', 'pw' => self::PASSWORD]);

        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            self::assertDoesNotMatchRegularExpression('/;\s*(HttpOnly|Secure|SameSite)/i', $cookie);
        }
    }
}
