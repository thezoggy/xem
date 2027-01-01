<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\HttpTestCase;

/**
 * Clicking an episode in the show editor asks /api/addresses where it lands in the other columns.
 * It answers for whatever the visitor may view on the site: public shows and active drafts for
 * everyone; deleted shows, replaced versions and deleted drafts for admins only.
 */
final class EditorAddressesTest extends HttpTestCase
{
    private const EPISODE = ['origin' => 'tvdb', 'season' => '1', 'episode' => '1'];

    /** @return iterable<string, array{?string, string, string}> */
    public static function lookups(): iterable
    {
        yield 'anyone, public show' => [null, '5330', 'success'];
        yield 'anyone, active draft' => [null, '7032', 'success'];
        yield 'anyone, deleted show' => [null, '234', 'failure'];
        yield 'anyone, replaced version' => [null, '5587', 'failure'];
        yield 'anyone, deleted draft' => [null, '5617', 'failure'];
        yield 'editor, deleted show' => ['test_editor', '234', 'failure'];
        yield 'admin, deleted show' => ['test_admin', '234', 'success'];
        yield 'admin, replaced version' => ['test_admin', '5587', 'success'];
        yield 'admin, deleted draft' => ['test_admin', '5617', 'success'];
        yield 'admin, unknown id' => ['test_admin', '999999', 'failure'];
        yield 'admin, not a number' => ['test_admin', 'abc', 'failure'];
    }

    #[DataProvider('lookups')]
    public function testAddressesFollowWhatTheVisitorMayView(?string $user, string $element, string $expected): void
    {
        $client = $user === null ? self::client() : self::loginAs($user);
        $response = self::post($client, '/api/addresses', ['element_id' => $element] + self::EPISODE);

        self::assertNoPhpErrors($response);
        self::assertSame($expected, self::json($response)['result']);
    }

    public function testAnswersLikeMapSingleDoesForPublicShows(): void
    {
        $api = self::json(self::post(self::client(), '/api/addresses', ['element_id' => '5580'] + self::EPISODE));
        $map = self::json(self::client()->get('/map/single?id=73141&origin=tvdb&season=1&episode=1'));

        self::assertSame($map['data'], $api['data']);
    }

    public function testUnknownOriginIsRefused(): void
    {
        $response = self::post(self::client(), '/api/addresses', ['element_id' => '5580', 'origin' => 'nope', 'season' => '1', 'episode' => '1']);

        self::assertSame('failure', self::json($response)['result']);
    }
}
