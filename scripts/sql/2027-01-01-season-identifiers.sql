-- One-off data fix (2027-01-01): season identifiers.
--
-- Dry run (shows what would change, changes nothing):
--   mysql -u <user> -p <db> < scripts/sql/2027-01-01-season-identifiers.sql
-- Apply:
--   (echo 'SET @apply = 1;'; cat scripts/sql/2027-01-01-season-identifiers.sql) | mysql -u <user> -p <db>
--
-- tvdb and anidb seasons now need their own numeric identifier (xem/newSeason, xem/editSeason). An empty
-- one used to mean "same as the previous season", but only the editor showed it that way; /map looks up
-- stored identifiers only.
--  1. tvdb seasons of public shows and open drafts that inherit an id get it stored. tvdb uses one id per
--     series, and the id comes from the same show, so the editor and /map show exactly what they did.
--  2. Non-numeric identifiers on deleted shows and old versions (anidb "a8865", TVRage slugs) are cleared.
--     None exist on public shows or open drafts.
-- Neither changes a mapping, so there are no history entries, last_modified stays and no cache is cleared.
-- anidb seasons without their own id need the right id looked up by hand; they are listed at the end.

SET @apply = COALESCE(@apply, 0);
SET @tvdb = (SELECT id FROM locations WHERE name = 'tvdb');
SELECT IF(@apply = 1, 'APPLYING CHANGES', 'DRY RUN: nothing will change') AS mode;

CREATE TEMPORARY TABLE inherited_tvdb_ids AS
SELECT s.id, s.element_id,
       (SELECT p.identifier FROM seasons p
         WHERE p.element_id = s.element_id AND p.location_id = s.location_id AND p.season < s.season
           AND COALESCE(p.identifier, '') <> ''
         ORDER BY p.season DESC LIMIT 1) AS identifier
  FROM seasons s JOIN elements e ON e.id = s.element_id
 WHERE s.location_id = @tvdb AND COALESCE(s.identifier, '') = '' AND e.status > 0;
DELETE FROM inherited_tvdb_ids WHERE identifier IS NULL;

CREATE TEMPORARY TABLE bad_identifiers AS
SELECT s.id FROM seasons s JOIN elements e ON e.id = s.element_id
 WHERE e.status < 1 AND COALESCE(s.identifier, '') <> '' AND s.identifier NOT REGEXP '^[0-9]+$';

SELECT IF(e.parent = 0, 'public show', 'open draft') AS kind, COUNT(*) AS tvdb_seasons_to_fill, COUNT(DISTINCT i.element_id) AS shows
  FROM inherited_tvdb_ids i JOIN elements e ON e.id = i.element_id GROUP BY kind ORDER BY kind DESC;
SELECT s.element_id, e.main_name, e.parent, e.status, l.name AS location, s.season, s.identifier AS identifier_to_clear
  FROM bad_identifiers b JOIN seasons s ON s.id = b.id JOIN elements e ON e.id = s.element_id JOIN locations l ON l.id = s.location_id
 ORDER BY l.name, s.element_id, s.season;

START TRANSACTION;
UPDATE seasons s JOIN inherited_tvdb_ids i ON i.id = s.id SET s.identifier = i.identifier WHERE @apply = 1;
UPDATE seasons s JOIN bad_identifiers b ON b.id = s.id SET s.identifier = '' WHERE @apply = 1;
COMMIT;

SELECT COUNT(*) AS tvdb_seasons_still_inheriting FROM seasons s JOIN elements e ON e.id = s.element_id
 WHERE s.location_id = @tvdb AND COALESCE(s.identifier, '') = '' AND e.status > 0
   AND EXISTS (SELECT 1 FROM seasons p WHERE p.element_id = s.element_id AND p.location_id = s.location_id
                  AND p.season < s.season AND COALESCE(p.identifier, '') <> '');
SELECT COUNT(*) AS non_numeric_identifiers_left FROM seasons
 WHERE COALESCE(identifier, '') <> '' AND identifier NOT REGEXP '^[0-9]+$';

-- To fix by hand: seasons of public shows and open drafts that will still have no id of their own (the
-- tvdb ones have nothing to inherit). The editor asks for the id the next time the season is saved.
SELECT s.element_id, e.main_name, IF(e.parent = 0, 'public show', 'open draft') AS kind, l.name AS location, s.season,
       (SELECT p.identifier FROM seasons p WHERE p.element_id = s.element_id AND p.location_id = s.location_id
           AND p.season < s.season AND COALESCE(p.identifier, '') <> '' ORDER BY p.season DESC LIMIT 1) AS inherits
  FROM seasons s JOIN elements e ON e.id = s.element_id JOIN locations l ON l.id = s.location_id
 WHERE e.status > 0 AND l.name NOT IN ('scene', 'master') AND l.status = 1 AND COALESCE(s.identifier, '') = ''
   AND s.id NOT IN (SELECT id FROM inherited_tvdb_ids)
 ORDER BY l.name, s.element_id, s.season;

DROP TEMPORARY TABLE inherited_tvdb_ids;
DROP TEMPORARY TABLE bad_identifiers;
