<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Xem\Tests\Support\HttpTestCase;

/**
 * Every page, as each kind of visitor sees it. Snapshots hold a summary rather than the HTML, so
 * markup changes during the upgrades don't break them: status, redirect, title, whether the visitor
 * is logged in, which shows the page links to and which forms (edit controls) it offers.
 */
final class PagesTest extends HttpTestCase
{
    /** @return iterable<string, array{?string, string}> */
    public static function pages(): iterable
    {
        $anonymous = [
            '/', '/index', '/faq', '/doc', '/index/faq', '/index/doc', '/does/not/exist',
            '/search?q=naruto', '/search?q=American+Dad', '/search?q=5580', '/search?q=zzz', '/search',
            '/xem', '/xem/shows',
            '/xem/show/5580', '/xem/show/4945', '/xem/show/5616', '/xem/show/1525', '/xem/show/1829',
            '/xem/show/500', '/xem/show/25', '/xem/show/26', '/xem/show/5330',
            '/xem/show/234',        // deleted
            '/xem/show/7032',       // a draft's own ID
            '/xem/show/Naruto',     // by name
            '/xem/show/999999',
            '/xem/draft/5330',      // has an active draft
            '/xem/draft/5580',      // has none
            '/xem/changelog/5616', '/xem/changelog',
            '/xem/adminShows', '/xem/adminShow/5580', '/xem/createDraft/5580',
            '/user', '/user/login', '/user/register', '/user/activate/0123456789abcdef0123456789abcdef', '/user/logout',
        ];
        foreach ($anonymous as $path) {
            yield 'anonymous ' . $path => [null, $path];
        }

        foreach (['/user', '/xem/show/5580', '/xem/show/4945', '/xem/draft/5330', '/xem/draft/5580', '/xem/adminShows'] as $path) {
            yield 'test_user ' . $path => ['test_user', $path];
        }
        foreach (['/user', '/xem/show/500', '/xem/draft/5330'] as $path) {
            yield 'test_editor ' . $path => ['test_editor', $path];
        }
        foreach (['/', '/user', '/xem/show/234', '/xem/show/4945', '/xem/draft/5330', '/xem/adminShows', '/xem/adminShow/5580', '/xem/changelog/5616'] as $path) {
            yield 'test_admin ' . $path => ['test_admin', $path];
        }
        foreach (['/xem/show/5580', '/xem/show/4945'] as $path) {
            yield 'test_super ' . $path => ['test_super', $path];
        }
    }

    #[DataProvider('pages')]
    public function testPageMatchesSnapshot(?string $user, string $path): void
    {
        $client = $user === null ? self::client() : self::loginAs($user);
        $response = $client->get($path);

        self::assertNoPhpErrors($response);
        $name = ($user ?? 'anonymous') . preg_replace('/[^A-Za-z0-9]+/', '-', $path);
        $this->assertMatchesSnapshot(rtrim($name, '-'), self::pageSummary($path, $response));
    }

    public function testRegistrationIsClosed(): void
    {
        $body = (string) self::client()->get('/user/register')->getBody();

        self::assertStringContainsString('Registration closed!!', $body);
    }

    public function testShowListHasEveryPublicShowButNotDeletedOnes(): void
    {
        $ids = self::showIds((string) self::client()->get('/xem/shows')->getBody());

        self::assertSame([25, 26, 500, 1525, 1829, 4945, 5330, 5580, 5616], $ids);
    }

    public function testDeletedShowMappingIsOnlyShownToAdmins(): void
    {
        $anonymous = (string) self::client()->get('/xem/show/234')->getBody();
        $admin = (string) self::loginAs('test_admin')->get('/xem/show/234')->getBody();

        self::assertGreaterThan(strlen($anonymous) * 1.5, strlen($admin));
    }

    /** @return array<string, mixed> */
    private static function pageSummary(string $path, ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        preg_match('~<title>(.*?)</title>~s', $body, $title);
        preg_match_all('~<form[^>]*\saction="([^"]*)"~i', $body, $forms);

        $summary = [
            'request' => "GET $path",
            'status' => $response->getStatusCode(),
            'location' => $response->getHeaderLine('Location') ?: null,
            'set_cookie' => self::cookieNames($response),
            'title' => isset($title[1]) ? html_entity_decode(trim($title[1])) : null,
            'logged_in' => str_contains($body, 'user/logout'),
            'show_links' => self::showIds($body),
            'forms' => array_values(array_unique($forms[1])),
        ];
        sort($summary['forms']);

        return $summary;
    }

    /** @return list<int> */
    private static function showIds(string $body): array
    {
        preg_match_all('~href="[^"]*/xem/show/(\d+)"~', $body, $matches);
        $ids = array_map('intval', array_unique($matches[1]));
        sort($ids);

        return $ids;
    }
}
