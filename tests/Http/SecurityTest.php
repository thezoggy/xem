<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * Regression tests for the security fixes. Edit rights follow the show page's rule: public shows
 * can be edited by level 5 only, active drafts by anyone at or above the draft's lock level.
 */
final class SecurityTest extends WritingTestCase
{
    /** The key that used to be committed in application/config/config.php. */
    private const OLD_COMMITTED_KEY = 'dfghjklkjhgfzuioiugfi';

    /** Placeholder for the ID of one of Naruto Shippuden's (4945, locked at 4) seasons. */
    private const SEASON_OF_4945 = 'season of 4945';

    public function testSessionCookiesSignedWithTheOldCommittedKeyAreRejected(): void
    {
        $userdata = [
            'session_id' => md5('forged'), 'ip_address' => '0.0.0.0', 'user_agent' => 'xem-tests', 'last_activity' => time(),
            'logged_in' => true, 'user_id' => '4', 'user_nick' => 'test_super', 'user_email' => 'test_super@example.invalid', 'user_lvl' => '5',
        ];
        $payload = serialize($userdata);
        $cookie = $payload . hash_hmac('sha1', $payload, self::OLD_COMMITTED_KEY);

        $response = self::client()->get('/user', [RequestOptions::HEADERS => ['Cookie' => 'ci_session=' . rawurlencode($cookie)]]);

        self::assertRedirectsTo('/user/login', $response);
    }

    public function testMapDestinationCannotInjectSql(): void
    {
        self::client()->get('/map/all?id=73141&origin=tvdb'); // caches American Dad!'s mapping in the DB cache
        $injected = self::json(self::client()->get('/map/all?id=79824&origin=tvdb&destination=' . rawurlencode("x' OR '1'='1")));
        Database::clearCaches();
        $plain = self::json(self::client()->get('/map/all?id=79824&origin=tvdb&destination=x'));

        self::assertSame('full mapping for 79824 on tvdb.', $injected['message']);
        self::assertSame($plain['data'], $injected['data']);
    }

    public function testShowRevisionCannotInjectSql(): void
    {
        $response = self::post(self::loginAs('test_super'), '/api/showRevision', ['element_id' => "5616' OR '1'='1"]);

        // Refused, or limited to show 5616; never other shows' history.
        self::assertLessThanOrEqual(Database::value('SELECT COUNT(*) FROM history WHERE element_id = 5616'), count(self::json($response)['data']));
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function editsOfPublicShows(): iterable
    {
        yield 'user renames a public show' => ['test_user', '/api/saveNewName', ['element_id' => '5580', 'name' => 'Changed']];
        yield 'admin renames a public show' => ['test_admin', '/api/saveNewName', ['element_id' => '5580', 'name' => 'Changed']];
        yield 'user reorders a public show' => ['test_user', '/api/saveEntityOrder', ['element_id' => '5580', 'order' => '1']];
        yield 'user adds a rule to a public show' => ['test_user', '/api/saveCon', ['elementID' => '5580', 'fID' => '2', 'tID' => '1', 'fSeason' => '1', 'fEpisode' => '1', 'tSeason' => '1', 'tEpisode' => '2']];
        yield 'user deletes a passthru of a locked show' => ['test_user', '/api/deletePassthru', ['element_id' => '4945', 'origin' => 'tvdb', 'destination' => 'anidb']];
        yield 'user renames a name of a locked show' => ['test_user', '/api/nameUpdate', ['name_id' => '7848', 'name' => 'Changed']];
        // Edit rights on draft 7032 must not reach rows that belong to Naruto Shippuden (4945).
        yield 'name of another show via a draft' => ['test_user', '/api/saveAltenativeName', ['element_id' => '7032', 'name_id' => '7848', 'name' => 'Changed']];
        yield 'delete name of another show via a draft' => ['test_user', '/api/deleteAltenativeName', ['element_id' => '7032', 'name_id' => '7848']];
        yield 'passthru of another show via a draft' => ['test_user', '/api/savePassthru', ['element_id' => '7032', 'id' => '17273', 'origin' => 'tvdb', 'destination' => 'scene', 'type' => 'full']];
    }

    /** @param array<string, string> $form */
    #[DataProvider('editsOfPublicShows')]
    public function testApiRefusesEditsWithoutTheRight(string $user, string $uri, array $form): void
    {
        $before = self::fingerprint();
        $response = self::post(self::loginAs($user), $uri, $form);

        self::assertNoPhpErrors($response);
        self::assertSame(['result' => 'failure', 'data' => [], 'message' => 'not enough rights'], self::json($response));
        self::assertSame($before, self::fingerprint());
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function xemEditsWithoutTheRight(): iterable
    {
        yield 'name on a locked show' => ['/xem/newAlternativeName', ['element_id' => '4945', 'name' => 'Changed', 'language' => 'us', 'season' => 'all']];
        yield 'season on a locked show' => ['/xem/newSeason', ['element_id' => '4945', 'location_id' => '2', 'season' => '30', 'season_size' => '1', 'identifier' => '']];
        yield 'season of a locked show' => ['/xem/editSeason', ['season_id' => self::SEASON_OF_4945, 'element_id' => '4945', 'season' => '1', 'size' => '1', 'identifier' => '', 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => 'true']];
        yield 'season of another show via a draft' => ['/xem/editSeason', ['season_id' => self::SEASON_OF_4945, 'element_id' => '7032', 'season' => '1', 'size' => '1', 'identifier' => '', 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => 'true']];
    }

    /** @param array<string, string> $form */
    #[DataProvider('xemEditsWithoutTheRight')]
    public function testShowEditFormsRefuseEditsWithoutTheRight(string $uri, array $form): void
    {
        if (($form['season_id'] ?? null) === self::SEASON_OF_4945) {
            $form['season_id'] = (string) Database::value('SELECT MIN(id) FROM seasons WHERE element_id = 4945');
        }
        $before = self::fingerprint();

        $response = self::post(self::loginAs('test_user'), $uri, $form);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame($before, self::fingerprint());
    }

    public function testDraftsLockedAboveTheUsersLevelCannotBeEdited(): void
    {
        Database::execute('UPDATE elements SET status = 4 WHERE id = 7032'); // as after "request public"

        $refused = self::post(self::loginAs('test_user'), '/api/saveNewName', ['element_id' => '7032', 'name' => 'Changed']);
        $allowed = self::post(self::loginAs('test_admin'), '/api/saveNewName', ['element_id' => '7032', 'name' => 'Changed']);

        self::assertSame('not enough rights', self::json($refused)['message']);
        self::assertSame('success', self::json($allowed)['result']);
    }

    public function testSuperUsersCanStillEditPublicShows(): void
    {
        $response = self::post(self::loginAs('test_super'), '/api/saveNewName', ['element_id' => '5580', 'name' => 'American Dad']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame('American Dad', Database::value('SELECT main_name FROM elements WHERE id = 5580'));
    }

    /** @return iterable<string, array{string, string, string, int}> */
    public static function lockLevelChanges(): iterable
    {
        yield 'above the form range' => ['test_editor', '5580', '5', 1];
        yield 'zero would delete the show' => ['test_editor', '5580', '0', 1];
        yield 'show locked above the editor' => ['test_editor', '4945', '1', 4];
        yield 'deleted show would be restored' => ['test_editor', '234', '1', 0];
        yield 'within the rules' => ['test_editor', '5580', '2', 2];
        yield 'admin unlocks a level 4 show' => ['test_admin', '4945', '2', 2];
        // The form's "Choose" option submits an empty value; (int) '' is 0, which used to delete the show.
        yield 'empty "Choose" option' => ['test_editor', '5580', '', 1];
    }

    #[DataProvider('lockLevelChanges')]
    public function testLockLevelsStayWithinTheFormsRangeAndTheUsersLevel(string $user, string $element, string $level, int $expected): void
    {
        $response = self::post(self::loginAs($user), '/xem/setLockLevel', ['element_id' => $element, 'lvl' => $level]);

        self::assertRedirectsTo('/xem/show/' . $element, $response);
        self::assertSame($expected, Database::value('SELECT status FROM elements WHERE id = ?', [$element]));
    }

    public function testSessionCookieIsHttpOnlyAndSameSite(): void
    {
        $response = self::post(self::client(), '/user/login', ['user' => 'test_user', 'pw' => self::PASSWORD]);

        self::assertNotSame([], $response->getHeader('Set-Cookie'));
        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            self::assertMatchesRegularExpression('/;\s*HttpOnly/i', $cookie);
            self::assertMatchesRegularExpression('/;\s*SameSite=Lax/i', $cookie);
            self::assertDoesNotMatchRegularExpression('/;\s*Secure/i', $cookie, 'plain HTTP must not get Secure cookies');
        }
    }

    public function testSessionCookieIsSecureBehindHttps(): void
    {
        // Cloudflare tells the origin the visitor used HTTPS.
        $response = self::client()->get('/', [RequestOptions::HEADERS => ['X-Forwarded-Proto' => 'https']]);

        self::assertMatchesRegularExpression('/;\s*Secure/i', $response->getHeaderLine('Set-Cookie'));
    }

    /** @return iterable<string, array{string}> */
    public static function removedEndpoints(): iterable
    {
        yield ['/api/sceneExcpetions'];
        yield ['/api/episodeAdress?show=73141&origin=tvdb&destination=scene&season=1&episode=1'];
        yield ['/api/getLanguagesForSelect'];
    }

    #[DataProvider('removedEndpoints')]
    public function testBrokenEndpointsAreGone(string $uri): void
    {
        self::assertSame(404, self::client()->get($uri)->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function dotPaths(): iterable
    {
        yield ['/.git/HEAD'];
        yield ['/.git/config'];
        yield ['/.gitignore'];
        yield ['/.env.example'];
        yield ['/application/.htaccess'];
    }

    #[DataProvider('dotPaths')]
    public function testDotFilesAreNotServed(string $uri): void
    {
        self::assertSame(403, self::client()->get($uri)->getStatusCode());
    }

    private static function fingerprint(): string
    {
        return json_encode(Database::rows(
            'SELECT (SELECT COUNT(*) FROM directrules) rules, (SELECT COUNT(*) FROM seasons) seasons,
                    (SELECT GROUP_CONCAT(id, origin_id, destination_id, element_id, type) FROM passthrus WHERE element_id IN (4945, 7032)) passthrus,
                    (SELECT GROUP_CONCAT(id, name, language) FROM names WHERE element_id IN (4945, 7032)) names,
                    (SELECT GROUP_CONCAT(id, season, season_size) FROM seasons WHERE element_id IN (4945, 7032)) season_rows,
                    (SELECT GROUP_CONCAT(id, main_name, entity_order, status) FROM elements WHERE id IN (5580, 4945, 7032)) elements',
        ), JSON_THROW_ON_ERROR);
    }
}
