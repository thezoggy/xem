-- One-off data fix (2026-12-31), run once on prod:
--   mysql -u <user> -p xem < scripts/sql/2026-12-31-unlock-shows-published-from-pending-drafts.sql
--
-- Publishing a draft that had a pending public request (status 4) used to leave the public show at
-- status 4, which the lock-level form (1-3) can't show or change, and which editors can't unlock.
-- None of these shows had been deliberately locked above 1 before, so they all go back to 1.
-- Fixed in code by xem/makePublic. last_modified is left alone: no mapping changes.

SELECT COUNT(*) AS public_shows_at_status_4 FROM elements WHERE parent = 0 AND status = 4;

START TRANSACTION;
UPDATE elements SET status = 1 WHERE parent = 0 AND status = 4;
SELECT ROW_COUNT() AS shows_unlocked;
COMMIT;

SELECT COUNT(*) AS remaining_public_shows_at_status_4 FROM elements WHERE parent = 0 AND status = 4;
