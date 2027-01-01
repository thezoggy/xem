-- One-off data fix (2026-12-31): direct rules left behind by deleted seasons.
--
-- Dry run (shows what would change, changes nothing):
--   mysql -u <user> -p <db> < scripts/sql/2026-12-31-fix-leftover-direct-rules.sql
-- Apply. History entries are attributed to @user_id, which must be an existing account (foreign key);
-- it defaults to the lowest-id level 5 account, which the output shows:
--   mysql -u <user> -p <db> -e "SET @apply = 1; SET @user_id = <your user_id>; SOURCE scripts/sql/2026-12-31-fix-leftover-direct-rules.sql"
--
-- Deleting a season used to leave its direct rules behind (fixed in Season::delete()). They are invisible
-- in the editor but /map still follows them. Checked against /map/all for every origin before choosing:
--  * Jeff Ross Presents Roast Battle (3309): its master S1 (5 episodes, deleted 2016-08-01) is what the
--    10 rules hang off, and they are right. Re-adding the season keeps tvdb-origin output identical,
--    fixes the scene-origin absolute numbers (all 0 today) and makes the rules editable again.
--  * Pawn Stars (4943): the rules point at tvdb S1-S3, which no longer exist (tvdb numbers it by year);
--    deleting them corrects 215 scene/master-origin entries.
--  * Prince of Tennis (6061), Sayonara Zetsubou Sensei (1622), Nova (6132), Steven Universe (5994):
--    deleting them changes no /map output.

SET @apply = COALESCE(@apply, 0);
SET @user_id = COALESCE(@user_id, (SELECT MIN(user_id) FROM users WHERE user_lvl >= 5));
SET @user_lvl = (SELECT user_lvl FROM users WHERE user_id = @user_id);
SELECT IF(@apply = 1, 'APPLYING CHANGES', 'DRY RUN: nothing will change') AS mode;
SELECT user_id, user_nick, user_lvl, 'history entries are attributed to this account' AS note FROM users WHERE user_id = @user_id;

SELECT id, main_name, parent, status FROM elements WHERE id IN (3309, 4943, 6061, 1622, 6132, 5994) ORDER BY id;

CREATE TEMPORARY TABLE leftover_rules AS
SELECT d.* FROM directrules d
 WHERE d.element_id IN (4943, 6061, 1622, 6132, 5994)
   AND (NOT EXISTS (SELECT 1 FROM seasons s WHERE s.element_id = d.element_id AND s.location_id = d.origin_id AND s.season = d.origin_season)
     OR NOT EXISTS (SELECT 1 FROM seasons s WHERE s.element_id = d.element_id AND s.location_id = d.destination_id AND s.season = d.destination_season));

SELECT element_id, COUNT(*) AS leftover_rules_to_delete FROM leftover_rules GROUP BY element_id ORDER BY element_id;
SELECT COUNT(*) = 0 AS jeff_ross_master_s1_to_add FROM seasons WHERE element_id = 3309 AND location_id = 6 AND season = 1;

START TRANSACTION;

-- 1. Jeff Ross: re-add master S1 with the values recorded when it was deleted.
INSERT INTO seasons (location_id, element_id, identifier, season, season_size, absolute_start, episode_start)
SELECT 6, 3309, NULL, 1, 5, 0, 1 FROM DUAL
 WHERE @apply = 1
   AND EXISTS (SELECT 1 FROM elements WHERE id = 3309 AND parent = 0 AND status > 0)
   AND NOT EXISTS (SELECT 1 FROM seasons WHERE element_id = 3309 AND location_id = 6 AND season = 1);
SET @season_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), NULL);
INSERT INTO history (user_id, user_lvl, obj_id, element_id, obj_type, action, time, revision, old_data, new_data, silent)
SELECT @user_id, @user_lvl, @season_id, 3309, 'Season', 'insert', NOW(), 1, '[]',
       JSON_OBJECT('location_id', 6, 'element_id', 3309, 'identifier', NULL, 'season', 1, 'season_size', 5, 'absolute_start', 0, 'episode_start', 1), 1
  FROM DUAL WHERE @season_id IS NOT NULL;

-- 2. The other five shows: delete the leftover rules, recording each in the history like an edit would.
INSERT INTO history (user_id, user_lvl, obj_id, element_id, obj_type, action, time, revision, old_data, new_data, silent)
SELECT @user_id, @user_lvl, r.id, r.element_id, 'Directrule', 'delete', NOW(),
       COALESCE((SELECT MAX(h.revision) FROM history h WHERE h.obj_type = 'Directrule' AND h.obj_id = r.id), 0) + 1,
       JSON_OBJECT('origin_id', r.origin_id, 'destination_id', r.destination_id, 'element_id', r.element_id, 'name_id', r.name_id,
                   'origin_season', r.origin_season, 'origin_episode', r.origin_episode,
                   'destination_season', r.destination_season, 'destination_episode', r.destination_episode),
       JSON_OBJECT('origin_id', r.origin_id, 'destination_id', r.destination_id, 'element_id', r.element_id, 'name_id', r.name_id,
                   'origin_season', r.origin_season, 'origin_episode', r.origin_episode,
                   'destination_season', r.destination_season, 'destination_episode', r.destination_episode),
       1
  FROM leftover_rules r WHERE @apply = 1;
DELETE d FROM directrules d JOIN leftover_rules r ON r.id = d.id WHERE @apply = 1;

-- 3. The shows changed: update last_modified (shown as UTC) and drop their cached /map results.
UPDATE elements SET last_modified = UTC_TIMESTAMP() WHERE @apply = 1 AND id IN (3309, 4943, 6061, 1622, 6132, 5994);
DELETE FROM cache WHERE @apply = 1 AND namespace IN (3309, 4943, 6061, 1622, 6132, 5994);

COMMIT;

SELECT COUNT(*) AS jeff_ross_master_s1_present FROM seasons WHERE element_id = 3309 AND location_id = 6 AND season = 1;
SELECT COUNT(*) AS leftover_rules_remaining FROM directrules d
 WHERE d.element_id IN (3309, 4943, 6061, 1622, 6132, 5994)
   AND (NOT EXISTS (SELECT 1 FROM seasons s WHERE s.element_id = d.element_id AND s.location_id = d.origin_id AND s.season = d.origin_season)
     OR NOT EXISTS (SELECT 1 FROM seasons s WHERE s.element_id = d.element_id AND s.location_id = d.destination_id AND s.season = d.destination_season));
DROP TEMPORARY TABLE leftover_rules;
