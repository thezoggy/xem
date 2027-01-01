<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\HttpTestCase;

/**
 * /map is the external API for other services: it only answers for public shows, whether asked by an
 * outside id (tvdb, anidb, ...) or by XEM's own id (xem_<element id>). The show editor's lookups go
 * through /api instead (see EditorAddressesTest).
 */
final class MapVisibilityTest extends HttpTestCase
{
    protected function setUp(): void
    {
        Database::clearCaches();
    }

    /** @return iterable<string, array{string, string}> */
    public static function xemIds(): iterable
    {
        yield 'public show' => ['xem_5330', 'success'];
        yield 'active draft' => ['xem_7032', 'failure'];
        yield 'deleted show' => ['xem_234', 'failure'];
        yield 'replaced version' => ['xem_5587', 'failure'];
        yield 'deleted draft' => ['xem_5617', 'failure'];
        yield 'unknown id' => ['xem_999999', 'failure'];
        yield 'not a number' => ['xem_abc', 'failure'];
    }

    #[DataProvider('xemIds')]
    public function testXemIdsOnlyReachPublicShows(string $id, string $expected): void
    {
        foreach (['/map/all?origin=tvdb&id=', '/map/single?origin=tvdb&season=1&episode=1&id=', '/map/names?origin=tvdb&defaultNames=1&id='] as $uri) {
            $response = self::client()->get($uri . $id);

            self::assertNoPhpErrors($response);
            self::assertSame($expected, self::json($response)['result'], $uri . $id);
        }
    }

    public function testOutsideIdsOnlyReachPublicShows(): void
    {
        // Archer (234) is deleted; Disenchantment's draft shares tvdb 340234 with the public show.
        self::assertSame('failure', self::json(self::client()->get('/map/all?origin=tvdb&id=110381'))['result']);
        self::assertSame(50, count(self::json(self::client()->get('/map/all?origin=tvdb&id=340234'))['data']));
    }
}
