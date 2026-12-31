<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use Xem\Tests\Support\Database;
use Xem\Tests\Support\HttpTestCase;

/**
 * How /map responses are cached. Two layers sit behind Cloudflare: CodeIgniter's page cache
 * (files keyed by URL, 30 min) and the DB `cache` table (3 days, `map_out` rows).
 *
 * Cloudflare skips caching (cf-cache-status: BYPASS) any response that sets a cookie. Because the
 * session library is autoloaded, every response CodeIgniter builds sets `ci_session`; only page
 * cache hits don't. Phase 5 (CI3) stops /map from loading the session and gives successful
 * /map/single responses `Cache-Control: max-age=3600, public`; update these tests then.
 */
final class MapCachingTest extends HttpTestCase
{
    private const ALL = '/map/all?id=73141&origin=tvdb';

    protected function setUp(): void
    {
        Database::clearCaches();
    }

    public function testFreshResponseSetsSessionCookieButPageCacheHitDoesNot(): void
    {
        $first = self::client()->get(self::ALL);
        $second = self::client()->get(self::ALL);

        self::assertSame(['ci_session'], self::cookieNames($first));
        self::assertSame([], self::cookieNames($second));
        self::assertSame('max-age=3600, public', $first->getHeaderLine('Cache-Control'));
        self::assertSame('max-age=3600, public', $second->getHeaderLine('Cache-Control'));
        self::assertSame('application/json', $second->getHeaderLine('Content-Type'));
        self::assertSame((string) $first->getBody(), (string) $second->getBody());
        self::assertCount(1, Database::pageCacheFiles());
    }

    public function testPageCacheIsKeyedByFullUrlIncludingQueryString(): void
    {
        self::client()->get(self::ALL);
        self::client()->get(self::ALL . '&destination=scene');
        self::client()->get(self::ALL);

        self::assertCount(2, Database::pageCacheFiles());
    }

    public function testDbCacheAnswersWhenPageCacheIsGone(): void
    {
        $first = self::json(self::client()->get(self::ALL));
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM `cache` WHERE `type` = 'map_out' AND `namespace` = 5580"));

        foreach (Database::pageCacheFiles() as $file) {
            unlink($file);
        }
        $second = self::json(self::client()->get(self::ALL));

        self::assertSame('full mapping for 73141 on tvdb.', $first['message']);
        self::assertSame('full mapping for 73141 on tvdb. this was a cached version', $second['message']);
        self::assertSame($first['data'], $second['data']);
    }

    public function testSingleIsNeverCached(): void
    {
        $uri = '/map/single?id=73141&origin=tvdb&season=1&episode=1';
        $first = self::client()->get($uri);
        $second = self::client()->get($uri);

        foreach ([$first, $second] as $response) {
            self::assertSame(['ci_session'], self::cookieNames($response));
            self::assertFalse($response->hasHeader('Cache-Control'));
        }
        self::assertSame([], Database::pageCacheFiles());
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM `cache`'));
    }

    public function testFailureResponsesAreNotCached(): void
    {
        $response = self::client()->get('/map/all?id=1&origin=tvdb');

        self::assertSame('failure', self::json($response)['result']);
        self::assertFalse($response->hasHeader('Cache-Control'));
        self::assertSame(['ci_session'], self::cookieNames($response));
        self::assertSame([], Database::pageCacheFiles());
    }

    public function testDbCacheIsClearedWhenTheShowChanges(): void
    {
        self::client()->get(self::ALL);
        self::assertSame(1, Database::value('SELECT COUNT(*) FROM `cache` WHERE `namespace` = 5580'));

        $editor = self::loginAs('test_super');
        self::post($editor, '/api/saveEntityOrder', ['element_id' => '5580', 'order' => '1,2,3,4,6']);
        Database::markDirty();

        self::assertSame(0, Database::value('SELECT COUNT(*) FROM `cache` WHERE `namespace` = 5580'));
    }
}
