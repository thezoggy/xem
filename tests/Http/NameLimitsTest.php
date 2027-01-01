<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * Show names and aliases are varchar(160) in 3-byte utf8: longer names used to be cut off silently and
 * emoji stored as "????". Every way of saving a name refuses those instead, with a message.
 */
final class NameLimitsTest extends WritingTestCase
{
    private const DRAFT = '7032';
    private const TOO_LONG_MESSAGE = 'Names are limited to 160 characters.';
    private const EMOJI_MESSAGE = 'Names cannot contain emoji or other 4-byte characters.';

    public function testAnAliasOf160CharactersIsStoredInFull(): void
    {
        $name = str_repeat('é', 160);
        self::post(self::loginAs('test_user'), '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => $name, 'language' => 'us', 'season' => 'all']);

        self::assertSame($name, Database::value('SELECT name FROM names WHERE element_id = ?', [self::DRAFT]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedNames(): iterable
    {
        yield '161 characters' => [str_repeat('a', 161), self::TOO_LONG_MESSAGE];
        yield 'emoji' => ['Demon Lord 2099 😀', self::EMOJI_MESSAGE];
    }

    #[DataProvider('refusedNames')]
    public function testANewAliasIsRefusedWithAMessage(string $name, string $message): void
    {
        $user = self::loginAs('test_user');
        $response = self::post($user, '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => $name, 'language' => 'us', 'season' => 'all']);

        self::assertRedirectsTo('/xem/draft/5330', $response);
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM names WHERE element_id = ?', [self::DRAFT]));
        self::assertStringContainsString($message, (string) $user->get('/xem/draft/5330')->getBody());
        self::assertStringNotContainsString($message, (string) $user->get('/xem/draft/5330')->getBody(), 'shown once');
    }

    #[DataProvider('refusedNames')]
    public function testANewShowIsRefusedWithAMessage(string $name, string $message): void
    {
        $user = self::loginAs('test_user');
        $before = Database::value('SELECT COUNT(*) FROM elements');

        self::assertRedirectsTo('/xem/shows', self::post($user, '/xem/addShow', ['main_name' => $name]));

        self::assertSame($before, Database::value('SELECT COUNT(*) FROM elements'));
        self::assertStringContainsString($message, (string) $user->get('/xem/shows')->getBody());
    }

    #[DataProvider('refusedNames')]
    public function testRenamingAShowIsRefused(string $name, string $message): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/saveNewName', ['element_id' => self::DRAFT, 'name' => $name]);

        self::assertSame(['result' => 'failure', 'data' => [], 'message' => $message], self::json($response));
        self::assertSame('Disenchantment', Database::value('SELECT main_name FROM elements WHERE id = ?', [self::DRAFT]));
    }

    #[DataProvider('refusedNames')]
    public function testRenamingAnAliasIsRefused(string $name, string $message): void
    {
        $user = self::loginAs('test_user');
        self::post($user, '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => 'Desencanto', 'language' => 'es', 'season' => 'all']);
        $nameId = (string) Database::value('SELECT id FROM names WHERE element_id = ?', [self::DRAFT]);

        foreach (['/api/saveAltenativeName' => ['element_id' => self::DRAFT], '/api/nameUpdate' => []] as $uri => $extra) {
            $response = self::post($user, $uri, $extra + ['name_id' => $nameId, 'name' => $name]);

            self::assertSame(['result' => 'failure', 'data' => [], 'message' => $message], self::json($response), $uri);
        }
        self::assertSame('Desencanto', Database::value('SELECT name FROM names WHERE id = ?', [$nameId]));
    }

    public function testNameFieldsAllow160Characters(): void
    {
        $user = self::loginAs('test_user');
        $draft = (string) $user->get('/xem/draft/5330')->getBody();
        // adding a show whose name is taken asks again, with a second add field below the matches
        $duplicate = (string) self::post($user, '/xem/addShow', ['main_name' => 'Disenchantment'])->getBody();

        self::assertMatchesRegularExpression('~<input[^>]*id="newNameName"[^>]*maxlength="160"~', $draft, 'new alias');
        self::assertSame(2, preg_match_all('~<input[^>]*id="newElementName"[^>]*maxlength="160"~', $duplicate), 'add show: top menu and duplicate-name form');
    }

    public function testShowDropdownShortensByCharacters(): void
    {
        // 'é' is the 40th character but straddles bytes 40 and 41; cutting at 40 bytes broke it in half.
        Database::execute('UPDATE elements SET main_name = ? WHERE id = 5580', [str_repeat('a', 39) . 'é and more']);

        $body = (string) self::client()->get('/xem/shows')->getBody();

        self::assertTrue(mb_check_encoding($body, 'UTF-8'), 'page is valid UTF-8');
        self::assertStringContainsString(str_repeat('a', 39) . 'é...', $body);
    }
}
