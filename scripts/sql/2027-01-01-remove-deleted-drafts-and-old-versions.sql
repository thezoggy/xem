-- One-off data cleanup (2027-01-01): deleted drafts and old versions. This removes data for good, so
-- take a backup first, e.g.:
--   mysqldump -u <user> -p --single-transaction --no-tablespaces <db> | gzip > ~/xem-backup-$(date +%Y%m%d).sql.gz
--
-- Dry run (shows what would change, changes nothing):
--   mysql -u <user> -p <db> < scripts/sql/2027-01-01-remove-deleted-drafts-and-old-versions.sql
-- Apply (safe to run again; a second run finds nothing to remove):
--   (echo 'SET @apply = 1;'; cat scripts/sql/2027-01-01-remove-deleted-drafts-and-old-versions.sql) | mysql -u <user> -p <db>
-- Then give the freed space back to the disk (rebuilds the tables; the site keeps working meanwhile).
-- `elements` is left out: it is small, and its '0000-00-00' defaults make a rebuild fail under the
-- default sql_mode (NO_ZERO_DATE).
--   mysql -u <user> -p <db> -e "OPTIMIZE TABLE history, directrules, seasons, names, passthrus"
--
-- Deleting a show or draft only marked it deleted, and publishing a draft kept the show it replaced as an
-- old version (status -1), each with a full copy of its seasons, names, direct rules, passthrus and
-- history. Over the years these came to hold most of the data (Pawn Stars alone: 86 old versions with
-- 115k direct rules), and /map still reads their seasons on every lookup by id.
-- Kept: live shows, open drafts, deleted shows (they can be undeleted), and for each show the old
-- version it most recently replaced. Removed, with all their rows: every deleted draft and every older
-- version. The live show keeps its full changelog, because each draft starts with a copy of the show's
-- history. History that belongs to no show (element_id NULL: site page edits, early 2012-2014 rows) stays.

SET @apply = COALESCE(@apply, 0);
SELECT IF(@apply = 1, 'APPLYING CHANGES', 'DRY RUN: nothing will change') AS mode;

-- How far each old version is from its show: 1 is the version the show most recently replaced.
CREATE TEMPORARY TABLE version_depth (id INT PRIMARY KEY, depth INT NOT NULL);
INSERT INTO version_depth
WITH RECURSIVE chain AS (
  SELECT id, 0 AS depth FROM elements WHERE parent = 0 AND status >= 0
  UNION ALL
  SELECT e.id, c.depth + 1 FROM elements e JOIN chain c ON e.parent = c.id WHERE e.status = -1
)
SELECT id, depth FROM chain;

CREATE TEMPORARY TABLE removed_elements (id INT PRIMARY KEY, reason VARCHAR(20) NOT NULL);
INSERT INTO removed_elements SELECT id, 'older version' FROM version_depth WHERE depth > 1;
INSERT INTO removed_elements SELECT id, 'deleted draft' FROM elements WHERE parent > 0 AND status = 0;

SELECT r.reason, COUNT(*) AS elements,
       SUM((SELECT COUNT(*) FROM seasons s WHERE s.element_id = r.id)) AS seasons,
       SUM((SELECT COUNT(*) FROM names n WHERE n.element_id = r.id)) AS names,
       SUM((SELECT COUNT(*) FROM directrules d WHERE d.element_id = r.id)) AS directrules,
       SUM((SELECT COUNT(*) FROM passthrus p WHERE p.element_id = r.id)) AS passthrus,
       SUM((SELECT COUNT(*) FROM history h WHERE h.element_id = r.id)) AS history
  FROM removed_elements r GROUP BY r.reason WITH ROLLUP;
SELECT COUNT(*) AS old_versions_kept FROM version_depth WHERE depth = 1;
SELECT COUNT(*) AS old_versions_outside_any_show_left_alone FROM elements e
 WHERE e.status = -1 AND NOT EXISTS (SELECT 1 FROM version_depth v WHERE v.id = e.id);

-- Children first (each table has an element_id index), then the elements. Each statement commits on
-- its own; if the run stops part-way, running it again finishes the job.
DELETE d FROM directrules d JOIN removed_elements r ON r.id = d.element_id WHERE @apply = 1;
DELETE p FROM passthrus p JOIN removed_elements r ON r.id = p.element_id WHERE @apply = 1;
DELETE s FROM seasons s JOIN removed_elements r ON r.id = s.element_id WHERE @apply = 1;
DELETE n FROM names n JOIN removed_elements r ON r.id = n.element_id WHERE @apply = 1;
DELETE h FROM history h JOIN removed_elements r ON r.id = h.element_id WHERE @apply = 1;
DELETE c FROM cache c JOIN removed_elements r ON r.id = c.namespace WHERE @apply = 1;
DELETE e FROM elements e JOIN removed_elements r ON r.id = e.id WHERE @apply = 1;

SELECT (SELECT COUNT(*) FROM elements WHERE parent > 0 AND status = 0) AS deleted_drafts_left,
       (SELECT COUNT(*) FROM elements e JOIN version_depth v ON v.id = e.id WHERE v.depth > 1) AS older_versions_left,
       (SELECT COUNT(*) FROM elements e WHERE e.parent > 0
           AND NOT EXISTS (SELECT 1 FROM elements p WHERE p.id = e.parent)) AS elements_with_missing_parent;
SELECT (SELECT COUNT(*) FROM elements) AS elements, (SELECT COUNT(*) FROM seasons) AS seasons,
       (SELECT COUNT(*) FROM names) AS names, (SELECT COUNT(*) FROM directrules) AS directrules,
       (SELECT COUNT(*) FROM passthrus) AS passthrus, (SELECT COUNT(*) FROM history) AS history;

DROP TEMPORARY TABLE removed_elements;
DROP TEMPORARY TABLE version_depth;
