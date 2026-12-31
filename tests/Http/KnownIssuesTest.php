<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use Xem\Tests\Support\WritingTestCase;

/**
 * Current behavior that is wrong, recorded so it can't change unnoticed. Each test asserts today's
 * behavior; whoever fixes one should turn it into a test of the fixed behavior. Security fixes and
 * their regression tests are in SecurityTest.
 */
final class KnownIssuesTest extends WritingTestCase
{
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
}
