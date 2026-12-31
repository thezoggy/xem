<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/** Logging in and out, passwords and account settings. Login itself writes user_last_login. */
final class AuthTest extends WritingTestCase
{
    /** @return iterable<string, array{string, int}> */
    public static function accounts(): iterable
    {
        yield 'test_user' => ['test_user', 1];
        yield 'test_editor' => ['test_editor', 3];
        yield 'test_admin' => ['test_admin', 4];
        yield 'test_super' => ['test_super', 5];
    }

    #[DataProvider('accounts')]
    public function testEachTestAccountCanLogIn(string $nick, int $level): void
    {
        $client = self::client();
        $response = self::post($client, '/user/login', ['user' => $nick, 'pw' => self::PASSWORD]);

        self::assertRedirectsTo('/', $response);
        // CI2 sends ci_session several times while it recreates the session; only the name matters.
        self::assertSame(['ci_session'], array_values(array_unique(self::cookieNames($response))));
        $page = $client->get('/user');
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString($nick, (string) $page->getBody());
        self::assertNotNull(Database::value('SELECT user_last_login FROM users WHERE user_nick = ?', [$nick]));
        self::assertSame($level, Database::value('SELECT user_lvl FROM users WHERE user_nick = ?', [$nick]));
    }

    public function testLoginAcceptsTheEmailAddress(): void
    {
        $response = self::post(self::client(), '/user/login', ['user' => 'test_admin@example.invalid', 'pw' => self::PASSWORD]);

        self::assertRedirectsTo('/', $response);
    }

    public function testLoginReturnsToTheRequestedPage(): void
    {
        $response = self::post(self::client(), '/user/login/xem/show/5580', ['user' => 'test_user', 'pw' => self::PASSWORD]);

        self::assertRedirectsTo('/xem/show/5580', $response);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function rejectedLogins(): iterable
    {
        yield 'wrong password' => ['test_user', 'nope', 'Wrong combination of username and password.'];
        yield 'unknown user' => ['nobody', self::PASSWORD, 'Wrong combination of username and password.'];
        yield 'empty password' => ['test_user', '', 'You missed to provide important information.'];
    }

    #[DataProvider('rejectedLogins')]
    public function testRejectedLoginsShowTheReason(string $user, string $password, string $reason): void
    {
        $client = self::client();
        $response = self::post($client, '/user/login', ['user' => $user, 'pw' => $password]);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString($reason, (string) $response->getBody());
        self::assertRedirectsTo('/user/login', $client->get('/user'));
    }

    public function testUnactivatedAccountsCannotLogIn(): void
    {
        Database::execute("INSERT INTO users (user_email, user_nick, user_pass, user_lvl, user_activationcode)
                           SELECT 'new@example.invalid', 'new_user', user_pass, 0, 'abc' FROM users WHERE user_id = 1");

        $response = self::post(self::client(), '/user/login', ['user' => 'new_user', 'pw' => self::PASSWORD]);

        self::assertStringContainsString('Account not activated or is banned!', (string) $response->getBody());
    }

    public function testLogoutEndsTheSession(): void
    {
        $client = self::loginAs('test_user');

        self::assertRedirectsTo('/', $client->get('/user/logout'));
        self::assertRedirectsTo('/user/login', $client->get('/user'));
    }

    public function testChangePasswordNeedsTheCurrentPassword(): void
    {
        $client = self::loginAs('test_user');
        $response = self::post($client, '/user/changePW', ['old_pw' => 'wrong', 'new_pw' => 'changed-1', 'new_pw_check' => 'changed-1']);

        self::assertSame(200, $response->getStatusCode());
        self::assertNoPhpErrors($response);
        self::loginAs('test_user'); // old password still works
    }

    public function testChangePasswordLogsOutAndReplacesThePassword(): void
    {
        $client = self::loginAs('test_user');
        $response = self::post($client, '/user/changePW', ['old_pw' => self::PASSWORD, 'new_pw' => 'changed-1', 'new_pw_check' => 'changed-1']);

        self::assertRedirectsTo('/user/login', $response);
        self::assertRedirectsTo('/user/login', $client->get('/user'));
        self::assertSame(200, self::post(self::client(), '/user/login', ['user' => 'test_user', 'pw' => self::PASSWORD])->getStatusCode());
        self::assertRedirectsTo('/', self::post(self::client(), '/user/login', ['user' => 'test_user', 'pw' => 'changed-1']));
    }

    public function testAdminsCanChooseWhichEmailsTheyGet(): void
    {
        $response = self::post(self::loginAs('test_admin'), '/user/emailSettings', ['email_new_account' => '1', 'email_public_request' => '1']);

        self::assertRedirectsTo('/user', $response);
        self::assertSame(
            ['config_email_new_account' => 1, 'config_email_new_show' => 0, 'config_email_public_request' => 1],
            Database::row('SELECT config_email_new_account, config_email_new_show, config_email_public_request FROM users WHERE user_nick = ?', ['test_admin']),
        );
    }

    public function testEmailSettingsIgnoreNonAdmins(): void
    {
        $response = self::post(self::loginAs('test_editor'), '/user/emailSettings', ['email_new_account' => '1']);

        self::assertRedirectsTo('/user', $response);
        self::assertSame(0, Database::value('SELECT config_email_new_account FROM users WHERE user_nick = ?', ['test_editor']));
    }
}
