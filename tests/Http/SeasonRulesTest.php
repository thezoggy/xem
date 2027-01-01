<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * Direct rules belong to a season on each side (location + season number; `seasons` has a unique key
 * on location, show and season). Kaguya-sama (5616) has 8 of them between master S4 and tvdb S0,
 * edited here by test_super directly on the public show. Deleting a show takes its drafts along.
 */
final class SeasonRulesTest extends WritingTestCase
{
    private const SHOW = '5616';

    public function testDeletingASeasonDeletesItsDirectRules(): void
    {
        $other = Database::value('SELECT COUNT(*) FROM directrules WHERE element_id <> 5616');

        $this->editSeason('master', 4, ['delete' => 'true']);

        self::assertSame(0, Database::value('SELECT COUNT(*) FROM directrules WHERE element_id = 5616'));
        self::assertSame($other, Database::value('SELECT COUNT(*) FROM directrules WHERE element_id <> 5616'), 'other shows untouched');
        self::assertSame(8, Database::value("SELECT COUNT(*) FROM history WHERE element_id = 5616 AND obj_type = 'Directrule' AND action = 'delete' AND user_id = 4"));
    }

    public function testDeletingTheOtherSideAlsoDeletesTheRules(): void
    {
        $this->editSeason('tvdb', 0, ['delete' => 'true']);

        self::assertSame(0, Database::value('SELECT COUNT(*) FROM directrules WHERE element_id = 5616'));
    }

    public function testRenumberingASeasonMovesItsDirectRules(): void
    {
        $this->editSeason('master', 4, ['season' => '5']);

        self::assertSame(
            ['master S5' => 8, 'tvdb S0' => 8],
            self::ruleSides(),
        );
    }

    public function testDeletingAShowDeletesItsCurrentDrafts(): void
    {
        $admin = self::loginAs('test_admin');

        self::assertRedirectsTo('/xem/show/5330', $admin->get('/xem/deleteShow/5330'));

        self::assertSame(['5330' => 0, '7032' => 0], self::statuses(5330, 7032));
        self::assertSame(1, Database::value("SELECT COUNT(*) FROM history WHERE element_id = 7032 AND obj_type = 'Element' AND action = 'update' AND user_id = 3"));

        $admin->get('/xem/unDeleteShow/5330');
        self::assertSame(['5330' => 1, '7032' => 0], self::statuses(5330, 7032), 'undeleting the show does not bring its drafts back');
    }

    public function testDeletingAShowLeavesOldDraftsAlone(): void
    {
        // 5616 has an old version (-1) and a deleted draft (0); neither may change.
        self::loginAs('test_admin')->get('/xem/deleteShow/5616');

        self::assertSame(['5587' => -1, '5617' => 0], self::statuses(5587, 5617));
    }

    public function testADraftOfADeletedShowCannotBePublished(): void
    {
        Database::execute('UPDATE elements SET status = 0 WHERE id = 5330'); // e.g. deleted before this fix

        self::loginAs('test_admin')->get('/xem/makePublic/7032');

        self::assertSame(['parent' => 5330, 'status' => 1], Database::row('SELECT parent, status FROM elements WHERE id = 7032'));
        self::assertSame(0, Database::value('SELECT status FROM elements WHERE id = 5330'));
    }

    /** @param array<string, string> $changes */
    private function editSeason(string $location, int $season, array $changes): void
    {
        $row = Database::row(
            'SELECT s.id, s.season, s.season_size, s.identifier, s.absolute_start, s.episode_start FROM seasons s
               JOIN locations l ON l.id = s.location_id WHERE s.element_id = 5616 AND l.name = ? AND s.season = ? ORDER BY s.id LIMIT 1',
            [$location, $season],
        );
        $form = $changes + [
            'season_id' => (string) $row['id'], 'element_id' => self::SHOW, 'season' => (string) $row['season'],
            'size' => (string) $row['season_size'], 'identifier' => (string) $row['identifier'],
            'absolute_start' => (string) $row['absolute_start'], 'episode_start' => (string) $row['episode_start'], 'delete' => '',
        ];

        $response = self::post(self::loginAs('test_super'), '/xem/editSeason', $form);

        self::assertRedirectsTo('/xem/show/' . self::SHOW, $response);
    }

    /** @return array<string, int> */
    private static function ruleSides(): array
    {
        $sides = [];
        foreach (Database::rows('SELECT origin_id, origin_season, destination_id, destination_season FROM directrules WHERE element_id = 5616') as $rule) {
            foreach ([[$rule['origin_id'], $rule['origin_season']], [$rule['destination_id'], $rule['destination_season']]] as [$location, $season]) {
                $key = ($location === 6 ? 'master' : 'tvdb') . ' S' . $season;
                $sides[$key] = ($sides[$key] ?? 0) + 1;
            }
        }
        ksort($sides);

        return $sides;
    }

    /** @return array<string, int> */
    private static function statuses(int ...$ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[(string) $id] = Database::value('SELECT status FROM elements WHERE id = ?', [$id]);
        }

        return $out;
    }
}
