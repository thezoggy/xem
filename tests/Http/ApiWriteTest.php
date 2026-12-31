<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * The /api edit endpoints the show editor calls (js/shows.js), used on the active Disenchantment
 * draft (7032, status 1) by test_user, the lowest level allowed to edit it.
 */
final class ApiWriteTest extends WritingTestCase
{
    private const DRAFT = '7032';
    private const RULE = ['elementID' => self::DRAFT, 'fID' => '2', 'tID' => '6', 'fSeason' => '1', 'fEpisode' => '1', 'tSeason' => '1', 'tEpisode' => '2'];

    public function testSaveConAddsTheRuleAndItsReverse(): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/saveCon', self::RULE);

        self::assertNoPhpErrors($response);
        self::assertSame(['result' => 'success', 'data' => self::RULE, 'message' => ''], self::json($response));
        self::assertSame(
            [
                ['origin_id' => 2, 'destination_id' => 6, 'origin_season' => 1, 'origin_episode' => 1, 'destination_season' => 1, 'destination_episode' => 2],
                ['origin_id' => 6, 'destination_id' => 2, 'origin_season' => 1, 'origin_episode' => 2, 'destination_season' => 1, 'destination_episode' => 1],
            ],
            Database::rows('SELECT origin_id, destination_id, origin_season, origin_episode, destination_season, destination_episode
                              FROM directrules WHERE element_id = ? ORDER BY id', [self::DRAFT]),
        );
        self::assertSame(2, Database::value("SELECT COUNT(*) FROM history WHERE obj_type = 'Directrule' AND action = 'insert' AND user_id = 1 AND element_id = ?", [self::DRAFT]));
    }

    public function testDeleteConRemovesTheRuleAndItsReverse(): void
    {
        $user = self::loginAs('test_user');
        self::post($user, '/api/saveCon', self::RULE);
        $response = self::post($user, '/api/deleteCon', self::RULE);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM directrules WHERE element_id = ?', [self::DRAFT]));
        self::assertSame(2, Database::value("SELECT COUNT(*) FROM history WHERE obj_type = 'Directrule' AND action = 'delete' AND element_id = ?", [self::DRAFT]));
    }

    public function testSavePassthruAddsBothDirections(): void
    {
        $form = ['element_id' => self::DRAFT, 'id' => '0', 'origin' => 'tvdb', 'destination' => 'scene', 'type' => 'sxxexx'];
        $response = self::post(self::loginAs('test_user'), '/api/savePassthru', $form);

        self::assertSame(['result' => 'success', 'data' => $form, 'message' => ''], self::json($response));
        self::assertSame(
            [['origin_id' => 1, 'destination_id' => 2, 'type' => 'sxxexx'], ['origin_id' => 2, 'destination_id' => 1, 'type' => 'sxxexx']],
            Database::rows('SELECT origin_id, destination_id, type FROM passthrus WHERE element_id = ? AND 1 IN (origin_id, destination_id) AND 2 IN (origin_id, destination_id) ORDER BY origin_id', [self::DRAFT]),
        );
    }

    public function testDeletePassthruRemovesBothDirections(): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/deletePassthru', ['element_id' => self::DRAFT, 'origin' => 'tvdb', 'destination' => 'master']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame([25375, 25376], array_column(Database::rows('SELECT id FROM passthrus WHERE element_id = ? ORDER BY id', [self::DRAFT]), 'id'));
    }

    public function testSaveEntityOrder(): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/saveEntityOrder', ['element_id' => self::DRAFT, 'order' => '6,2']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame('6,2', Database::value('SELECT entity_order FROM elements WHERE id = ?', [self::DRAFT]));
    }

    public function testSaveNewNameRenamesTheShow(): void
    {
        $response = self::post(self::loginAs('test_user'), '/api/saveNewName', ['element_id' => self::DRAFT, 'name' => 'Disenchantment (draft)']);

        self::assertSame('success', self::json($response)['result']);
        self::assertSame('Disenchantment (draft)', Database::value('SELECT main_name FROM elements WHERE id = ?', [self::DRAFT]));
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM history WHERE obj_type = 'Element' AND action = 'update' AND element_id = ? AND new_data LIKE '%(draft)%'", [self::DRAFT]));
    }

    public function testAlternativeNameLifecycle(): void
    {
        $user = self::loginAs('test_user');
        $created = self::post($user, '/xem/newAlternativeName', ['element_id' => self::DRAFT, 'name' => '  Disenchantment Alt  ', 'language' => 'us', 'season' => 'all']);
        self::assertRedirectsTo('/xem/draft/5330', $created);
        $nameId = (string) Database::value("SELECT id FROM names WHERE element_id = ? AND name = 'Disenchantment Alt' AND season = -1", [self::DRAFT]);
        self::assertNotSame('', $nameId, 'name is stored trimmed, season "all" as -1');

        $renamed = self::post($user, '/api/saveAltenativeName', ['element_id' => self::DRAFT, 'name_id' => $nameId, 'name' => 'Desencanto']);
        self::assertSame('success', self::json($renamed)['result']);

        $relabelled = self::post($user, '/api/nameUpdate', ['name_id' => $nameId, 'language' => 'es']);
        self::assertSame('success', self::json($relabelled)['result']);
        self::assertSame(['name' => 'Desencanto', 'language' => 'es'], Database::row('SELECT name, language FROM names WHERE id = ?', [$nameId]));

        $deleted = self::post($user, '/api/deleteAltenativeName', ['element_id' => self::DRAFT, 'name_id' => $nameId]);
        self::assertSame('success', self::json($deleted)['result']);
        self::assertNull(Database::row('SELECT id FROM names WHERE id = ?', [$nameId]));
    }

    public function testSavePageUpdatesDocumentationForAdmins(): void
    {
        $refused = self::post(self::loginAs('test_editor'), '/api/savePage', ['page' => 'index/doc', 'content' => '<p>editor</p>']);
        self::assertSame('not enough rights', self::json($refused)['message']);

        $saved = self::post(self::loginAs('test_admin'), '/api/savePage', ['page' => 'index/doc', 'content' => '<p>New docs</p>']);
        self::assertSame('success', self::json($saved)['result']);
        self::assertSame('<p>New docs</p>', Database::value("SELECT content FROM contents WHERE id = 'index/doc'"));
        self::assertStringContainsString('<p>New docs</p>', (string) self::client()->get('/doc')->getBody());
    }
}
