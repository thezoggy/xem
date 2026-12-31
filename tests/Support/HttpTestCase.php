<?php

declare(strict_types=1);

namespace Xem\Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

abstract class HttpTestCase extends TestCase
{
    /** Password of the test accounts in docker/db/init/02-test-users.sql. */
    protected const PASSWORD = 'xem-dev';

    /** Headers that matter to API clients and Cloudflare; dates are recorded as present/absent only. */
    private const SUMMARY_HEADERS = ['Cache-Control', 'Content-Type', 'Location', 'Pragma', 'Vary'];
    private const SUMMARY_DATE_HEADERS = ['Expires', 'Last-Modified'];

    private const PHP_ERROR_PATTERN = '~A PHP Error was encountered|A Database Error Occurred'
        . '|<b>(?:Fatal error|Parse error|Warning|Notice|Deprecated)</b>:|^(?:PHP )?(?:Fatal error|Warning|Notice|Deprecated): ~m';

    public static function setUpBeforeClass(): void
    {
        Database::ensureClean();
    }

    /** A fresh, anonymous browser: own cookie jar, no redirect following. */
    protected static function client(): Client
    {
        return new Client([
            'base_uri' => getenv('XEM_BASE_URL') ?: 'http://app-test',
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::ALLOW_REDIRECTS => false,
            RequestOptions::COOKIES => new CookieJar(),
            RequestOptions::DECODE_CONTENT => true,
            RequestOptions::TIMEOUT => 60,
            RequestOptions::HEADERS => [
                'Accept-Encoding' => 'gzip', // what Cloudflare sends to the origin
                'User-Agent' => 'xem-tests',
            ],
        ]);
    }

    protected static function loginAs(string $nick): Client
    {
        $client = self::client();
        $response = $client->post('/user/login', [RequestOptions::FORM_PARAMS => ['user' => $nick, 'pw' => self::PASSWORD]]);
        self::assertSame(302, $response->getStatusCode(), "login as $nick should redirect");

        return $client;
    }

    /** @param array<string, scalar> $form */
    protected static function post(Client $client, string $uri, array $form): ResponseInterface
    {
        return $client->post($uri, [RequestOptions::FORM_PARAMS => $form]);
    }

    protected static function assertNoPhpErrors(ResponseInterface $response): void
    {
        $body = (string) $response->getBody();
        if (preg_match(self::PHP_ERROR_PATTERN, $body, $match) === 1) {
            self::fail('Response contains a PHP/database error (' . $match[0] . "):\n" . self::excerpt($body, $match[0]));
        }
        self::assertLessThan(500, $response->getStatusCode(), 'server error');
    }

    protected static function assertContainsPhpError(ResponseInterface $response): void
    {
        self::assertMatchesRegularExpression(self::PHP_ERROR_PATTERN, (string) $response->getBody());
    }

    protected static function assertRedirectsTo(string $location, ResponseInterface $response): void
    {
        self::assertSame(302, $response->getStatusCode(), 'expected a redirect');
        self::assertSame($location, $response->getHeaderLine('Location'));
    }

    /** @return mixed The decoded JSON body (objects as arrays). */
    protected static function json(ResponseInterface $response): mixed
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    protected static function cookieNames(ResponseInterface $response): array
    {
        return array_map(static fn (string $cookie): string => strtok($cookie, '='), $response->getHeader('Set-Cookie'));
    }

    /**
     * What a client sees: status, the relevant headers and the body (decoded when it is JSON).
     *
     * @return array<string, mixed>
     */
    protected static function summarize(string $method, string $uri, ResponseInterface $response, array $form = []): array
    {
        $headers = [];
        foreach (self::SUMMARY_HEADERS as $name) {
            if ($response->hasHeader($name)) {
                $headers[$name] = $response->getHeaderLine($name);
            }
        }
        foreach (self::SUMMARY_DATE_HEADERS as $name) {
            if ($response->hasHeader($name)) {
                $headers[$name] = '(present)';
            }
        }
        // Guzzle moves Content-Encoding aside when it decodes the body.
        $encoding = $response->getHeaderLine('x-encoded-content-encoding') ?: $response->getHeaderLine('Content-Encoding');
        if ($encoding !== '') {
            $headers['Content-Encoding'] = $encoding;
        }
        $cookies = self::cookieNames($response);
        if ($cookies !== []) {
            $headers['Set-Cookie'] = $cookies; // names only, values are random
        }
        ksort($headers);

        $body = (string) $response->getBody();
        $decoded = json_decode($body);
        $summary = ['request' => trim("$method $uri"), 'status' => $response->getStatusCode(), 'headers' => $headers];
        if ($form !== []) {
            $summary['form'] = $form;
        }
        $summary += json_last_error() === JSON_ERROR_NONE && $body !== '' ? ['json' => $decoded] : ['text' => $body];

        return $summary;
    }

    /**
     * Compares $actual with tests/snapshots/<TestClass>/<name>.json. Object key order is ignored,
     * value types are not. Run with UPDATE_SNAPSHOTS=1 to (re)write the files.
     */
    protected function assertMatchesSnapshot(string $name, mixed $actual): void
    {
        $file = dirname(__DIR__) . '/snapshots/' . (new \ReflectionClass($this))->getShortName() . '/' . $name . '.json';
        $actualJson = self::encode($actual);

        if (filter_var(getenv('UPDATE_SNAPSHOTS'), FILTER_VALIDATE_BOOLEAN)) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0o777, true);
            }
            file_put_contents($file, $actualJson . "\n");
            $this->addToAssertionCount(1);

            return;
        }

        self::assertFileExists($file, 'Snapshot missing; run the suite with UPDATE_SNAPSHOTS=1 to create it');
        self::assertSame(
            self::encode(self::canonical(json_decode((string) file_get_contents($file)))),
            self::encode(self::canonical(json_decode($actualJson))),
            "Response differs from snapshot $name",
        );
    }

    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);

            return (object) array_map(self::canonical(...), $properties);
        }
        if (is_array($value)) {
            return array_map(self::canonical(...), $value);
        }

        return $value;
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function excerpt(string $body, string $needle): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));
        $at = strpos($text, strip_tags($needle)) ?: 0;

        return substr($text, max(0, $at - 50), 400);
    }
}
