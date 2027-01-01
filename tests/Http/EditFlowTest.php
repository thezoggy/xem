<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/** The show editing workflow: drafts, seasons, publishing, deleting, locking, adding shows. */
final class EditFlowTest extends WritingTestCase
{
    private const DRAFT = '7032'; // active draft of Disenchantment (5330)

    public function testCreateDraftCopiesTheShowWithItsHistory(): void
    {
        $response = self::loginAs('test_user')->get('/xem/createDraft/5580');

        self::assertRedirectsTo('/xem/draft/5580', $response);
        $draft = Database::row('SELECT id, parent, status, main_name FROM elements WHERE parent = 5580 AND status = 1');
        self::assertNotNull($draft);
        self::assertSame(['parent' => 5580, 'status' => 1, 'main_name' => 'American Dad!'], array_slice($draft, 1, null, true));
        foreach (['seasons', 'names', 'directrules', 'passthrus'] as $table) {
            self::assertSame(
                Database::value("SELECT COUNT(*) FROM $table WHERE element_id = 5580"),
                Database::value("SELECT COUNT(*) FROM $table WHERE element_id = ?", [$draft['id']]),
                "$table copied",
            );
        }
        self::assertSame(
            Database::value('SELECT COUNT(*) FROM history WHERE element_id = 5580') + 1,
            Database::value('SELECT COUNT(*) FROM history WHERE element_id = ?', [$draft['id']]),
            'history copied plus a create_draft event',
        );
        self::assertSame(['user_id' => 1, 'user_lvl' => 1], Database::row(
            "SELECT user_id, user_lvl FROM history WHERE element_id = ? AND action = 'create_draft'", [$draft['id']],
        ));
        self::assertSame(200, self::loginAs('test_user')->get('/xem/draft/5580')->getStatusCode());
    }

    public function testCreateDraftNeedsALogin(): void
    {
        self::assertRedirectsTo('/user/login', self::client()->get('/xem/createDraft/5580'));
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM elements WHERE parent = 5580 AND status = 1'));
    }

    public function testNewSeasonOnADraft(): void
    {
        $form = ['element_id' => self::DRAFT, 'location_id' => '2', 'season' => '4', 'season_size' => '12', 'identifier' => '340234'];
        $response = self::post(self::loginAs('test_user'), '/xem/newSeason', $form);

        self::assertRedirectsTo('/xem/draft/5330', $response);
        self::assertSame(
            ['season_size' => 12, 'identifier' => '340234', 'absolute_start' => 0, 'episode_start' => 1],
            Database::row('SELECT season_size, identifier, absolute_start, episode_start FROM seasons WHERE element_id = ? AND location_id = 2 AND season = 4', [self::DRAFT]),
        );
    }

    public function testNewSeasonRejectsANonNumericIdentifier(): void
    {
        $form = ['element_id' => self::DRAFT, 'location_id' => '2', 'season' => '4', 'season_size' => '12', 'identifier' => 'abc'];
        self::post(self::loginAs('test_user'), '/xem/newSeason', $form);

        self::assertSame(0, Database::value('SELECT COUNT(*) FROM seasons WHERE element_id = ? AND season = 4 AND location_id = 2', [self::DRAFT]));
    }

    public function testEditAndDeleteASeasonOnADraft(): void
    {
        $user = self::loginAs('test_user');
        $season = Database::row('SELECT id FROM seasons WHERE element_id = ? AND location_id = 2 AND season = 3', [self::DRAFT]);
        $form = ['season_id' => (string) $season['id'], 'element_id' => self::DRAFT, 'season' => '3', 'size' => '15',
                 'identifier' => '340234', 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => ''];

        self::assertRedirectsTo('/xem/draft/5330', self::post($user, '/xem/editSeason', $form));
        self::assertSame(15, Database::value('SELECT season_size FROM seasons WHERE id = ?', [$season['id']]));

        self::assertRedirectsTo('/xem/draft/5330', self::post($user, '/xem/editSeason', ['delete' => 'true'] + $form));
        self::assertNull(Database::row('SELECT id FROM seasons WHERE id = ?', [$season['id']]));
    }

    public function testRequestPublicMarksTheDraftAndEmailsAdmins(): void
    {
        Database::execute("UPDATE users SET config_email_public_request = 1 WHERE user_nick = 'test_admin'");
        $mailsBefore = $this->mailsTo('test_admin@example.invalid', 'Draft Public Request | Disenchantment');

        $response = self::loginAs('test_user')->get('/xem/requestPublic/' . self::DRAFT);

        self::assertRedirectsTo('/xem/draft/5330', $response);
        self::assertSame(4, Database::value('SELECT status FROM elements WHERE id = ?', [self::DRAFT]));
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM history WHERE element_id = ? AND action = 'public_request' AND user_id = 1", [self::DRAFT]));
        self::assertSame($mailsBefore + 1, $this->mailsTo('test_admin@example.invalid', 'Draft Public Request | Disenchantment'));
    }

    public function testMakePublicReplacesTheShowWithTheDraft(): void
    {
        // Edit the draft first: tvdb season 3 grows from 10 to 12 episodes.
        $season = Database::row('SELECT id FROM seasons WHERE element_id = ? AND location_id = 2 AND season = 3', [self::DRAFT]);
        self::post(self::loginAs('test_user'), '/xem/editSeason', ['season_id' => (string) $season['id'], 'element_id' => self::DRAFT,
            'season' => '3', 'size' => '12', 'identifier' => '340234', 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => '']);
        Database::clearCaches();
        self::assertCount(50, self::json(self::client()->get('/map/all?id=340234&origin=tvdb'))['data'], 'drafts are not public');

        $response = self::loginAs('test_admin')->get('/xem/makePublic/' . self::DRAFT);

        self::assertRedirectsTo('/xem/show/' . self::DRAFT, $response);
        self::assertSame(
            [['id' => 5330, 'parent' => 7032, 'status' => -1], ['id' => 7032, 'parent' => 0, 'status' => 1]],
            Database::rows('SELECT id, parent, status FROM elements WHERE id IN (5330, 7032) ORDER BY id'),
        );
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM history WHERE element_id = ? AND action = 'draft_accepted' AND user_id = 3", [self::DRAFT]));

        Database::clearCaches();
        $map = self::client()->get('/map/all?id=340234&origin=tvdb');
        self::assertNoPhpErrors($map);
        self::assertCount(52, self::json($map)['data']);
        $this->assertMatchesSnapshot('map-all-tvdb-340234-after-make-public', self::summarize('GET', '/map/all?id=340234&origin=tvdb', $map));
    }

    public function testMakePublicIsForAdminsOnly(): void
    {
        self::assertRedirectsTo('/user/login', self::loginAs('test_editor')->get('/xem/makePublic/' . self::DRAFT));
        self::assertSame(5330, Database::value('SELECT parent FROM elements WHERE id = ?', [self::DRAFT]));
    }

    public function testPublishingAPendingDraftLeavesTheShowUnlocked(): void
    {
        // "Public request" marks the draft pending (4); the published show must not keep that.
        self::loginAs('test_user')->get('/xem/requestPublic/' . self::DRAFT);
        self::assertSame(4, Database::value('SELECT status FROM elements WHERE id = ?', [self::DRAFT]));

        self::loginAs('test_admin')->get('/xem/makePublic/' . self::DRAFT);

        self::assertSame(['parent' => 0, 'status' => 1], Database::row('SELECT parent, status FROM elements WHERE id = ?', [self::DRAFT]));
    }

    public function testPublishingALockedDraftKeepsItsLock(): void
    {
        self::post(self::loginAs('test_editor'), '/xem/setLockLevel', ['element_id' => self::DRAFT, 'lvl' => '2']);

        self::loginAs('test_admin')->get('/xem/makePublic/' . self::DRAFT);

        self::assertSame(['parent' => 0, 'status' => 2], Database::row('SELECT parent, status FROM elements WHERE id = ?', [self::DRAFT]));
    }

    /**
     * Changing a season, name, rule or passthru changes the show, so its last_modified must move
     * (it used to move only when the show's own row was saved).
     *
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function showContentChanges(): iterable
    {
        $draft = self::DRAFT;
        yield 'add a name' => [$draft, '/xem/newAlternativeName', ['element_id' => $draft, 'name' => 'Desencanto', 'language' => 'es', 'season' => 'all']];
        yield 'add a season' => [$draft, '/xem/newSeason', ['element_id' => $draft, 'location_id' => '2', 'season' => '4', 'season_size' => '10', 'identifier' => '340234']];
        yield 'edit a season' => [$draft, '/xem/editSeason', ['season_id' => 'tvdb season 3', 'element_id' => $draft, 'season' => '3', 'size' => '12', 'identifier' => '340234', 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => '']];
        yield 'delete a season' => [$draft, '/xem/editSeason', ['season_id' => 'tvdb season 3', 'element_id' => $draft, 'delete' => 'true']];
        yield 'add a rule' => [$draft, '/api/saveCon', ['elementID' => $draft, 'fID' => '2', 'tID' => '6', 'fSeason' => '1', 'fEpisode' => '1', 'tSeason' => '1', 'tEpisode' => '2']];
        yield 'add a passthru' => [$draft, '/api/savePassthru', ['element_id' => $draft, 'id' => '0', 'origin' => 'tvdb', 'destination' => 'scene', 'type' => 'sxxexx']];
        yield 'delete a passthru' => [$draft, '/api/deletePassthru', ['element_id' => $draft, 'origin' => 'tvdb', 'destination' => 'master']];
        yield 'super user edits a public show directly' => ['5580', '/api/savePassthru', ['element_id' => '5580', 'id' => '0', 'origin' => 'tvdb', 'destination' => 'scene', 'type' => 'full']];
    }

    /** @param array<string, string> $form */
    #[DataProvider('showContentChanges')]
    public function testChangesToAShowsContentUpdateItsLastModified(string $element, string $uri, array $form): void
    {
        if (($form['season_id'] ?? null) === 'tvdb season 3') {
            $form['season_id'] = (string) Database::value('SELECT id FROM seasons WHERE element_id = ? AND location_id = 2 AND season = 3', [$element]);
        }
        Database::execute("UPDATE elements SET last_modified = '2001-01-01 00:00:00' WHERE id = ?", [$element]);

        self::post(self::loginAs($element === self::DRAFT ? 'test_user' : 'test_super'), $uri, $form);

        self::assertGreaterThan('2001-01-01 00:00:00', Database::value('SELECT last_modified FROM elements WHERE id = ?', [$element]));
    }

    public function testAliasesThatDifferOnlyInAccentsAreBothKept(): void
    {
        $user = self::loginAs('test_user');
        foreach (['Maô 2099', 'Mao 2099'] as $name) {
            self::post($user, '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => $name, 'language' => 'us', 'season' => 'all']);
        }

        self::assertSame(['Mao 2099', 'Maô 2099'], self::draftNames());
    }

    public function testAnAliasThatDiffersOnlyInCaseIsNotAddedAgain(): void
    {
        $user = self::loginAs('test_user');
        foreach (['Maô 2099', 'MAÔ 2099', 'maô 2099'] as $name) {
            self::post($user, '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => $name, 'language' => 'us', 'season' => 'all']);
        }

        self::assertSame(['Maô 2099'], self::draftNames(), 'the first spelling is kept');
    }

    /** @return list<string> */
    private static function draftNames(): array
    {
        $names = array_column(Database::rows('SELECT name FROM names WHERE element_id = ?', [self::DRAFT]), 'name');
        sort($names, SORT_STRING);

        return $names;
    }

    public function testDeleteAndRestoreAShow(): void
    {
        $admin = self::loginAs('test_admin');

        self::assertRedirectsTo('/xem/show/5616', $admin->get('/xem/deleteShow/5616'));
        self::assertSame(0, Database::value('SELECT status FROM elements WHERE id = 5616'));
        Database::clearCaches();
        self::assertSame('failure', self::json(self::client()->get('/map/all?id=354198&origin=tvdb'))['result']);
        self::assertNotContains('354198', self::json(self::client()->get('/map/havemap?origin=tvdb'))['data']);

        self::assertRedirectsTo('/xem/show/5616', $admin->get('/xem/unDeleteShow/5616'));
        self::assertSame(1, Database::value('SELECT status FROM elements WHERE id = 5616'));
        Database::clearCaches();
        self::assertSame('success', self::json(self::client()->get('/map/all?id=354198&origin=tvdb'))['result']);
    }

    public function testDeletingADraftReturnsToItsShow(): void
    {
        self::assertRedirectsTo('/xem/show/5330', self::loginAs('test_admin')->get('/xem/deleteShow/' . self::DRAFT));
        self::assertSame(0, Database::value('SELECT status FROM elements WHERE id = ?', [self::DRAFT]));
    }

    public function testDeleteShowIsForAdminsOnly(): void
    {
        self::assertRedirectsTo('/user/login', self::loginAs('test_editor')->get('/xem/deleteShow/5616'));
        self::assertSame(1, Database::value('SELECT status FROM elements WHERE id = 5616'));
    }

    public function testEditorsCanSetTheLockLevel(): void
    {
        self::assertRedirectsTo('/user/login', self::post(self::loginAs('test_user'), '/xem/setLockLevel', ['element_id' => '5580', 'lvl' => '3']));
        self::assertSame(1, Database::value('SELECT status FROM elements WHERE id = 5580'));

        self::assertRedirectsTo('/xem/show/5580', self::post(self::loginAs('test_editor'), '/xem/setLockLevel', ['element_id' => '5580', 'lvl' => '3']));
        self::assertSame(3, Database::value('SELECT status FROM elements WHERE id = 5580'));
    }

    /** @return iterable<string, array{string, string, ?int, list<array{string, string}>}> */
    public static function lockMenus(): iterable
    {
        yield 'editor, unlocked show' => ['test_editor', '/xem/show/5580', null, [
            ['', 'Keep: not locked (level 1)'], ['2', 'Lock to level 2 and up'], ['3', 'Lock to level 3 and up']]];
        yield 'editor, show locked at 3' => ['test_editor', '/xem/show/500', null, [
            ['', 'Keep: level 3 and up'], ['2', 'Lock to level 2 and up'], ['1', 'Clear lock: anyone logged in']]];
        yield 'editor, show locked above them' => ['test_editor', '/xem/show/4945', null, [['', 'Keep: level 4 and up']]];
        yield 'admin, show locked at 4' => ['test_admin', '/xem/show/4945', null, [
            ['', 'Keep: level 4 and up'], ['2', 'Lock to level 2 and up'], ['3', 'Lock to level 3 and up'], ['1', 'Clear lock: anyone logged in']]];
        yield 'editor, pending draft' => ['test_editor', '/xem/draft/5330', 4, [['', 'Keep: public request pending (level 4)']]];
        yield 'admin, pending draft' => ['test_admin', '/xem/draft/5330', 4, [
            ['', 'Keep: public request pending (level 4)'],
            ['2', 'Lock to level 2 and up (withdraws the public request)'],
            ['3', 'Lock to level 3 and up (withdraws the public request)'],
            ['1', 'Clear lock: anyone logged in (withdraws the public request)']]];
        yield 'admin, deleted show' => ['test_admin', '/xem/show/234', null, []];
    }

    /** @param list<array{string, string}> $expected value and label of each option, keep (selected) first */
    #[DataProvider('lockMenus')]
    public function testTheLockMenuOffersKeepChangeOrClear(string $user, string $page, ?int $draftStatus, array $expected): void
    {
        if ($draftStatus !== null) {
            Database::execute('UPDATE elements SET status = ? WHERE id = ?', [$draftStatus, self::DRAFT]);
        }
        $html = (string) self::loginAs($user)->get($page)->getBody();

        preg_match_all('~<select name="lvl"[^>]*>(.*?)</select>~s', $html, $selects);
        $menus = array_map(static function (string $select): array {
            preg_match_all('~<option value="([^"]*)"( selected="selected")?>([^<]*)</option>~', $select, $options, PREG_SET_ORDER);
            return array_map(static fn (array $o): array => [$o[1], trim($o[3]), $o[2] !== ''], $options);
        }, $selects[1]);
        $expected = array_map(static fn (array $o): array => [$o[0], $o[1], $o[0] === ''], $expected);

        self::assertSame($expected === [] ? [] : [$expected, $expected], $menus, 'menu and toolbox');
    }

    public function testAddShow(): void
    {
        $response = self::post(self::loginAs('test_user'), '/xem/addShow', ['main_name' => ' XEM Test Show ']);

        $show = Database::row("SELECT id, status, parent, created FROM elements WHERE main_name = 'XEM Test Show'");
        self::assertNotNull($show);
        self::assertRedirectsTo('/xem/show/' . $show['id'], $response);
        self::assertSame([1, 0], [$show['status'], $show['parent']]);
        self::assertNotSame('0000-00-00 00:00:00', $show['created']);
    }

    public function testAddShowAsksBeforeAddingADuplicateName(): void
    {
        $user = self::loginAs('test_user');
        $response = self::post($user, '/xem/addShow', ['main_name' => 'Naruto']);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('forceAdd', (string) $response->getBody());
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM elements WHERE main_name = 'Naruto'"));

        self::post($user, '/xem/addShow', ['main_name' => 'Naruto', 'forceAdd' => '1']);
        self::assertSame(2, Database::value("SELECT COUNT(*) FROM elements WHERE main_name = 'Naruto'"));
    }

    public function testClearCacheDropsTheShowsCachedMappings(): void
    {
        self::client()->get('/map/all?id=73141&origin=tvdb');
        self::assertSame(1, Database::value('SELECT COUNT(*) FROM `cache` WHERE `namespace` = 5580'));

        self::assertRedirectsTo('/xem/show/5580', self::loginAs('test_editor')->get('/xem/clearCache/5580'));
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM `cache` WHERE `namespace` = 5580'));
    }

    public function testPruneCacheExpiresEveryCachedMapping(): void
    {
        self::client()->get('/map/all?id=73141&origin=tvdb');

        self::assertRedirectsTo('/xem/show/5580', self::loginAs('test_admin')->get('/xem/pruneCache/5580'));
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM `cache` WHERE best_before > NOW()'));
    }

    private function mailsTo(string $address, string $subject): int
    {
        $mailpit = new Client(['base_uri' => getenv('XEM_MAILPIT_URL') ?: 'http://mailpit:8025']);
        $messages = json_decode((string) $mailpit->get('/api/v1/messages', ['query' => ['limit' => 500]])->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return count(array_filter(
            $messages['messages'],
            static fn (array $m): bool => $m['Subject'] === $subject && in_array($address, array_column($m['To'], 'Address'), true),
        ));
    }
}
