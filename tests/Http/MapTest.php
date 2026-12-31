<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\HttpTestCase;

/**
 * The public mapping API. External tools depend on these responses (body and caching headers),
 * so every upgrade must keep them identical. Show IDs are prod IDs; see scripts/build-fixtures.sh.
 */
final class MapTest extends HttpTestCase
{
    protected function setUp(): void
    {
        // Start every case cold, like the first request for a URL: no page cache, no DB cache.
        Database::clearCaches();
    }

    /** @return iterable<string, array{string}> */
    public static function getRequests(): iterable
    {
        yield 'index' => ['/map'];

        yield 'all-tvdb-73141' => ['/map/all?id=73141&origin=tvdb'];                 // American Dad!
        yield 'all-tvdb-73141-destination-scene' => ['/map/all?id=73141&origin=tvdb&destination=scene'];
        yield 'all-tvdb-79824' => ['/map/all?id=79824&origin=tvdb'];                 // Naruto Shippuden (locked)
        yield 'all-tvdb-78857' => ['/map/all?id=78857&origin=tvdb'];                 // Naruto
        yield 'all-anidb-239' => ['/map/all?id=239&origin=anidb'];
        yield 'all-anidb-9031' => ['/map/all?id=9031&origin=anidb'];                 // Lupin III: "no show found", as on prod
        yield 'all-tvdb-257875' => ['/map/all?id=257875&origin=tvdb'];
        yield 'all-tvdb-354198' => ['/map/all?id=354198&origin=tvdb'];               // Kaguya-sama
        yield 'all-anidb-15207' => ['/map/all?id=15207&origin=anidb'];               // Kaguya-sama S2 has its own anidb ID
        yield 'all-tvdb-78812' => ['/map/all?id=78812&origin=tvdb'];                 // Gunslinger Girl (specials)
        yield 'all-anidb-5418' => ['/map/all?id=5418&origin=anidb'];
        yield 'all-tvdb-173211' => ['/map/all?id=173211&origin=tvdb'];               // Mitsudomoe (5 locations)
        yield 'all-tvdb-76156' => ['/map/all?id=76156&origin=tvdb'];                 // Scrubs (lock level 3)
        yield 'all-tvdb-340234' => ['/map/all?id=340234&origin=tvdb'];               // Disenchantment (has an active draft)
        yield 'all-tvdb-110381' => ['/map/all?id=110381&origin=tvdb'];               // Archer (deleted)
        yield 'all-xem-5580' => ['/map/all?id=xem_5580&origin=tvdb'];                // internal element ID
        yield 'all-unknown-id' => ['/map/all?id=1&origin=tvdb'];
        yield 'all-unknown-origin' => ['/map/all?id=73141&origin=nope'];
        yield 'all-missing-origin' => ['/map/all?id=73141'];
        yield 'all-missing-params' => ['/map/all'];

        yield 'single-tvdb-73141-s1e1' => ['/map/single?id=73141&origin=tvdb&season=1&episode=1'];
        yield 'single-tvdb-73141-s1e1-destination-scene' => ['/map/single?id=73141&origin=tvdb&season=1&episode=1&destination=scene'];
        yield 'single-tvdb-73141-s1e99' => ['/map/single?id=73141&origin=tvdb&season=1&episode=99'];
        yield 'single-tvdb-73141-absolute-20' => ['/map/single?id=73141&origin=tvdb&absolute=20'];
        yield 'single-tvdb-73141-no-episode' => ['/map/single?id=73141&origin=tvdb'];
        yield 'single-anidb-239-absolute-5' => ['/map/single?id=239&origin=anidb&absolute=5'];
        yield 'single-anidb-239-s1e5' => ['/map/single?id=239&origin=anidb&season=1&episode=5'];
        yield 'single-tvdb-354198-s2e5' => ['/map/single?id=354198&origin=tvdb&season=2&episode=5'];
        yield 'single-anidb-15207-s1e3' => ['/map/single?id=15207&origin=anidb&season=1&episode=3'];
        yield 'single-tvdb-173211-s2e1' => ['/map/single?id=173211&origin=tvdb&season=2&episode=1'];
        yield 'single-tvdb-78812-s0e1' => ['/map/single?id=78812&origin=tvdb&season=0&episode=1'];
        yield 'single-xem-5580-s1e1' => ['/map/single?id=xem_5580&origin=tvdb&season=1&episode=1'];
        yield 'single-unknown-id' => ['/map/single?id=1&origin=tvdb&season=1&episode=1'];
        yield 'single-missing-params' => ['/map/single'];

        yield 'names-tvdb-79824' => ['/map/names?id=79824&origin=tvdb'];
        yield 'names-tvdb-79824-defaultNames' => ['/map/names?id=79824&origin=tvdb&defaultNames=1'];
        yield 'names-tvdb-354198' => ['/map/names?id=354198&origin=tvdb'];        // per-season names
        yield 'names-anidb-1002' => ['/map/names?id=1002&origin=anidb'];
        yield 'names-tvdb-73141' => ['/map/names?id=73141&origin=tvdb'];          // no alternative names
        yield 'names-tvdb-73141-defaultNames' => ['/map/names?id=73141&origin=tvdb&defaultNames=1'];
        yield 'names-unknown-id' => ['/map/names?id=1&origin=tvdb'];
        yield 'names-missing-params' => ['/map/names'];

        yield 'allNames-tvdb' => ['/map/allNames?origin=tvdb'];
        yield 'allNames-tvdb-season-le1' => ['/map/allNames?origin=tvdb&season=le1'];
        yield 'allNames-tvdb-season-gt1' => ['/map/allNames?origin=tvdb&season=gt1'];
        yield 'allNames-tvdb-season-ne-1' => ['/map/allNames?origin=tvdb&season=ne-1'];
        yield 'allNames-tvdb-season-2' => ['/map/allNames?origin=tvdb&season=2'];
        yield 'allNames-tvdb-season-1-and-3' => ['/map/allNames?origin=tvdb&season=1,3'];
        yield 'allNames-tvdb-season-invalid' => ['/map/allNames?origin=tvdb&season=xx1'];
        yield 'allNames-tvdb-language-jp' => ['/map/allNames?origin=tvdb&language=jp'];
        yield 'allNames-tvdb-defaultNames' => ['/map/allNames?origin=tvdb&defaultNames=1'];
        yield 'allNames-tvdb-seasonNumbers' => ['/map/allNames?origin=tvdb&seasonNumbers=1'];
        yield 'allNames-anidb' => ['/map/allNames?origin=anidb'];
        yield 'allNames-scene' => ['/map/allNames?origin=scene'];
        yield 'allNames-unknown-origin' => ['/map/allNames?origin=nope'];
        yield 'allNames-missing-origin' => ['/map/allNames'];

        yield 'havemap-tvdb' => ['/map/havemap?origin=tvdb'];
        yield 'havemap-anidb' => ['/map/havemap?origin=anidb'];
        yield 'havemap-scene' => ['/map/havemap?origin=scene'];
        yield 'havemap-rage' => ['/map/havemap?origin=rage'];                    // inactive location
        yield 'havemap-unknown-origin' => ['/map/havemap?origin=nope'];
        yield 'havemap-missing-origin' => ['/map/havemap'];
    }

    #[DataProvider('getRequests')]
    public function testGetMatchesSnapshot(string $uri): void
    {
        $response = self::client()->get($uri);

        self::assertNoPhpErrors($response);
        $this->assertMatchesSnapshot((string) $this->dataName(), self::summarize('GET', $uri, $response));
    }

    public function testPostSingleAsTheShowEditorSendsIt(): void
    {
        // js/shows.js getAdresses() -> genericMapRequest("single", ...): a form POST with the internal ID.
        $form = ['id' => 'xem_5580', 'origin' => 'tvdb', 'season' => '1', 'episode' => '1'];
        $response = self::post(self::client(), '/map/single', $form);

        self::assertNoPhpErrors($response);
        $this->assertMatchesSnapshot('post-single-xem-5580-s1e1', self::summarize('POST', '/map/single', $response, $form));
        $get = self::client()->get('/map/single?id=73141&origin=tvdb&season=1&episode=1');
        self::assertSame(self::json($get)['data'], self::json($response)['data'], 'POST by internal ID and GET by tvdb ID agree');
    }
}
