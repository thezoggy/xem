<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\HttpTestCase;

/** The /api endpoints behind the site's JavaScript: lookups and permission checks (no writes). */
final class ApiTest extends HttpTestCase
{
    public function testIndexRedirectsToShowList(): void
    {
        self::assertRedirectsTo('/xem', self::client()->get('/api'));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function autocompleteTerms(): iterable
    {
        yield 'naruto' => [['term' => 'naruto']];
        yield 'kaguya' => [['term' => 'kaguya']];
        yield 'japanese' => [['term' => '疾風']];
        yield 'no-match' => [['term' => 'zzzz']];
        yield 'like-wildcards' => [['term' => '%_']];
        yield 'quotes' => [['term' => 'Don\'t "x"']];
        yield 'missing-term' => [[]];
    }

    /** @param array<string, string> $form */
    #[DataProvider('autocompleteTerms')]
    public function testAutocompleteMatchesSnapshot(array $form): void
    {
        $response = self::post(self::client(), '/api/autocomplete', $form);

        self::assertNoPhpErrors($response);
        $this->assertMatchesSnapshot('autocomplete-' . $this->dataName(), self::summarize('POST', '/api/autocomplete', $response, $form));
    }

    public function testGetLanguagesMatchesSnapshot(): void
    {
        $response = self::client()->get('/api/getLanguages');

        self::assertNoPhpErrors($response);
        $this->assertMatchesSnapshot('getLanguages', self::summarize('GET', '/api/getLanguages', $response));
    }

    /**
     * Edit endpoints aimed at Naruto Shippuden (4945, locked at level 4).
     *
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function editRequests(): iterable
    {
        $rule = ['elementID' => '4945', 'fID' => '2', 'tID' => '3', 'fSeason' => '1', 'fEpisode' => '1', 'tSeason' => '1', 'tEpisode' => '1'];
        yield 'saveCon' => ['/api/saveCon', $rule];
        yield 'deleteCon' => ['/api/deleteCon', $rule];
        yield 'savePassthru' => ['/api/savePassthru', ['element_id' => '4945', 'id' => '0', 'origin' => 'tvdb', 'destination' => 'scene', 'type' => 'full']];
        yield 'saveEntityOrder' => ['/api/saveEntityOrder', ['element_id' => '4945', 'order' => '1,2,3']];
        yield 'saveNewName' => ['/api/saveNewName', ['element_id' => '4945', 'name' => 'Renamed']];
        yield 'saveAltenativeName' => ['/api/saveAltenativeName', ['element_id' => '4945', 'name_id' => '7848', 'name' => 'Renamed']];
        yield 'deleteAltenativeName' => ['/api/deleteAltenativeName', ['element_id' => '4945', 'name_id' => '7848']];
        yield 'showRevision' => ['/api/showRevision', ['element_id' => '4945']];
        yield 'savePage' => ['/api/savePage', ['page' => 'index/doc', 'content' => '<p>replaced</p>']];
    }

    /** @param array<string, string> $form */
    #[DataProvider('editRequests')]
    public function testEditEndpointsRefuseAnonymousVisitors(string $uri, array $form): void
    {
        $this->assertRefused('anonymous', $uri, $form);
    }

    /** @param array<string, string> $form */
    #[DataProvider('editRequests')]
    public function testEditEndpointsRefuseUsersBelowTheShowsLockLevel(string $uri, array $form): void
    {
        $this->assertRefused('test_user', $uri, $form);
    }

    public function testDeletePassthruRefusesAnonymousVisitors(): void
    {
        $this->assertRefused('anonymous', '/api/deletePassthru', ['element_id' => '4945', 'origin' => 'tvdb', 'destination' => 'anidb']);
    }

    public function testNameUpdateSendsAnonymousVisitorsToLogin(): void
    {
        $response = self::post(self::client(), '/api/nameUpdate', ['name_id' => '7848', 'name' => 'Renamed']);

        self::assertRedirectsTo('/user/login', $response);
        self::assertSame('Naruto Shippuuden', Database::value('SELECT name FROM names WHERE id = 7848'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function revisionViewers(): iterable
    {
        yield 'super user on a public show' => ['test_super', '5616'];
        yield 'editor on a draft' => ['test_editor', '7032'];
    }

    #[DataProvider('revisionViewers')]
    public function testShowRevisionListsTheShowsHistory(string $user, string $element): void
    {
        $response = self::post(self::loginAs($user), '/api/showRevision', ['element_id' => $element]);
        $json = self::json($response);

        self::assertNoPhpErrors($response);
        self::assertSame('success', $json['result']);
        self::assertCount(Database::value('SELECT COUNT(*) FROM history WHERE element_id = ?', [$element]), $json['data']);
        foreach ($json['data'] as $revision) {
            self::assertSame(['time', 'revision', 'type', 'action', 'user', 'diff', 'old', 'new'], array_keys($revision));
            self::assertContains($revision['user'], ['test_user', 'test_editor', 'test_admin', 'test_super']);
        }
    }

    /** @param array<string, string> $form */
    private function assertRefused(string $user, string $uri, array $form): void
    {
        $before = self::fingerprint();
        $client = $user === 'anonymous' ? self::client() : self::loginAs($user);
        $response = self::post($client, $uri, $form);

        self::assertNoPhpErrors($response);
        $name = $user . '-' . basename($uri);
        $this->assertMatchesSnapshot($name, self::summarize('POST', $uri, $response, $form));
        self::assertSame($before, self::fingerprint(), 'a refused request must not change data');
    }

    private static function fingerprint(): string
    {
        return json_encode(Database::rows(
            'SELECT (SELECT COUNT(*) FROM directrules) rules, (SELECT COUNT(*) FROM passthrus) passthrus,
                    (SELECT COUNT(*) FROM names) names, (SELECT COUNT(*) FROM history) history,
                    (SELECT CONCAT(main_name, entity_order) FROM elements WHERE id = 4945) element,
                    (SELECT name FROM names WHERE id = 7848) name, (SELECT content FROM contents WHERE id = \'index/doc\') doc',
        ), JSON_THROW_ON_ERROR);
    }
}
