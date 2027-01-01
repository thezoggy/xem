<?php

declare(strict_types=1);

namespace Xem\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Xem\Tests\Support\Database;
use Xem\Tests\Support\WritingTestCase;

/**
 * tvdb and anidb seasons need their own numeric identifier. An empty one used to mean "same as the
 * previous season", but only the editor showed it that way: /map looks up stored identifiers only.
 */
final class SeasonIdentifierTest extends WritingTestCase
{
    private const DRAFT = '7032'; // active draft of Disenchantment (5330): tvdb S1=340234 S2=340234 S3 inherits
    private const KAGUYA = '5616'; // tvdb S0 and S2-S3 inherit 354198 from S1; anidb S1-S4 = 14111 15207 15806 17477

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedNewSeasons(): iterable
    {
        yield 'tvdb without an id' => ['2', '', 'Enter the tvdb id for this season.'];
        yield 'anidb without an id' => ['3', '', 'Enter the anidb id for this season.'];
        yield 'tvdb id that is not a number' => ['2', 'abc', 'The tvdb id must be a number.'];
        yield 'anidb id that is not a number' => ['3', 'a8865', 'The anidb id must be a number.'];
    }

    #[DataProvider('refusedNewSeasons')]
    public function testANewSeasonNeedsANumericId(string $location, string $identifier, string $message): void
    {
        $user = self::loginAs('test_user');
        $form = ['element_id' => self::DRAFT, 'location_id' => $location, 'season' => '4', 'season_size' => '10', 'identifier' => $identifier];

        self::assertRedirectsTo('/xem/draft/5330', self::post($user, '/xem/newSeason', $form));
        self::assertSame(0, Database::value('SELECT COUNT(*) FROM seasons WHERE element_id = ? AND location_id = ? AND season = 4', [self::DRAFT, $location]));
        self::assertStringContainsString($message, (string) $user->get('/xem/draft/5330')->getBody());
    }

    public function testSceneAndMasterSeasonsNeedNoId(): void
    {
        $user = self::loginAs('test_user');
        foreach (['1', '6'] as $location) { // scene, master: the form disables the field, so it isn't sent
            self::post($user, '/xem/newSeason', ['element_id' => self::DRAFT, 'location_id' => $location, 'season' => '9', 'season_size' => '10']);
        }

        self::assertSame(2, Database::value('SELECT COUNT(*) FROM seasons WHERE element_id = ? AND season = 9', [self::DRAFT]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedSeasonEdits(): iterable
    {
        yield 'without an id' => ['', 'Enter the tvdb id for this season.'];
        yield 'id that is not a number' => ['abc', 'The tvdb id must be a number.'];
    }

    #[DataProvider('refusedSeasonEdits')]
    public function testEditingASeasonNeedsANumericId(string $identifier, string $message): void
    {
        $user = self::loginAs('test_user');
        $season = (string) Database::value('SELECT id FROM seasons WHERE element_id = ? AND location_id = 2 AND season = 3', [self::DRAFT]);
        $form = ['season_id' => $season, 'element_id' => self::DRAFT, 'season' => '3', 'size' => '15', 'identifier' => $identifier,
                 'absolute_start' => 'auto', 'episode_start' => '1', 'delete' => ''];

        self::assertRedirectsTo('/xem/draft/5330', self::post($user, '/xem/editSeason', $form));
        self::assertSame(['season_size' => 10, 'identifier' => ''], Database::row('SELECT season_size, identifier FROM seasons WHERE id = ?', [$season]));
        self::assertStringContainsString($message, (string) $user->get('/xem/draft/5330')->getBody());
    }

    public function testTheFormsFillInTheTvdbIdAndOnlyHintTheAnidbId(): void
    {
        // tvdb uses one id for the whole series; anidb usually has a separate id per season.
        Database::execute("UPDATE seasons SET identifier = '' WHERE element_id = ? AND location_id = 3 AND season = 2", [self::KAGUYA]);
        $html = (string) self::loginAs('test_super')->get('/xem/show/' . self::KAGUYA)->getBody();

        self::assertSame(['value' => '354198', 'placeholder' => null], self::identifierInput($html, 'seasonEditForm_tvdb_2'), 'tvdb season that inherits');
        self::assertSame(['value' => '354198', 'placeholder' => null], self::identifierInput($html, 'newSeason_tvdb'), 'new tvdb season');
        self::assertSame(['value' => '', 'placeholder' => '14111'], self::identifierInput($html, 'seasonEditForm_anidb_2'), 'anidb season without its own id');
        self::assertSame(['value' => '15806', 'placeholder' => null], self::identifierInput($html, 'seasonEditForm_anidb_3'), 'anidb season with its own id');
        self::assertSame(['value' => '', 'placeholder' => '17477'], self::identifierInput($html, 'newSeason_anidb'), 'new anidb season');
    }

    /** @return array{value: string, placeholder: ?string} the identifier field of one season form */
    private static function identifierInput(string $html, string $formId): array
    {
        self::assertMatchesRegularExpression('~<form[^>]*id="' . $formId . '"~', $html, "form $formId");
        preg_match('~<form[^>]*id="' . $formId . '".*?</form>~s', $html, $form);
        preg_match('~<input[^>]*name="identifier"[^>]*>~', $form[0], $input);
        self::assertMatchesRegularExpression('~\brequired\b~', $input[0], "$formId: required");
        self::assertMatchesRegularExpression('~inputmode="numeric"~', $input[0], "$formId: numeric keypad");
        preg_match('~\bvalue="([^"]*)"~', $input[0], $value);
        preg_match('~\bplaceholder="([^"]*)"~', $input[0], $placeholder);

        return ['value' => $value[1] ?? '', 'placeholder' => $placeholder[1] ?? null];
    }
}
