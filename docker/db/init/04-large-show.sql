-- Synthetic load-test show for the local dev database; not a copy of any real show.
-- Loaded after 03-fixtures.sql by docker compose and scripts/reset-db.sh. The test suite does not load it.
--
-- Shaped like prod's largest mapping (Pawn Stars): tvdb numbers seasons by year while master and scene
-- number them 1..n, so nearly every tvdb episode needs a direct rule to master, and master and scene
-- split a stretch of seasons differently. Each connection is stored in both directions, as the editor
-- saves them.
--   element 90000 "XEM Load Test (synthetic)", tvdb id 9990001
--   4 locations, 71 seasons, ~2,100 episodes, ~2,000 direct rules, 4 passthrus, 4 names
SET NAMES utf8mb4;

INSERT INTO elements (id, type, main_name, entity_order, status, parent, last_modified, created)
VALUES (90000, 'show', 'XEM Load Test (synthetic)', '1,6,2,3', 1, 0, '2026-12-31 00:00:00', '2026-12-31 00:00:00');

INSERT INTO names (element_id, season, name, language) VALUES
  (90000, -1, 'XEM Load Test', 'us'),
  (90000, -1, 'XEM Lasttest', 'de'),
  (90000, 5, 'XEM Load Test: Big Season', 'us'),
  (90000, 20, 'XEM Load Test Returns', 'us');

-- (location_id, identifier, season, season_size): scene 1, tvdb 2, anidb 3, master 6
INSERT INTO seasons (location_id, element_id, identifier, season, season_size, absolute_start, episode_start) VALUES
  -- tvdb: specials plus one season per year, 678 regular episodes
  (2, 90000, '9990001', 0, 12, 0, 1),
  (2, 90000, '9990001', 2009, 14, 0, 1), (2, 90000, '9990001', 2010, 30, 0, 1), (2, 90000, '9990001', 2011, 62, 0, 1),
  (2, 90000, '9990001', 2012, 96, 0, 1), (2, 90000, '9990001', 2013, 64, 0, 1), (2, 90000, '9990001', 2014, 52, 0, 1),
  (2, 90000, '9990001', 2015, 48, 0, 1), (2, 90000, '9990001', 2016, 44, 0, 1), (2, 90000, '9990001', 2017, 40, 0, 1),
  (2, 90000, '9990001', 2018, 36, 0, 1), (2, 90000, '9990001', 2019, 32, 0, 1), (2, 90000, '9990001', 2020, 30, 0, 1),
  (2, 90000, '9990001', 2021, 28, 0, 1), (2, 90000, '9990001', 2022, 26, 0, 1), (2, 90000, '9990001', 2023, 24, 0, 1),
  (2, 90000, '9990001', 2024, 22, 0, 1), (2, 90000, '9990001', 2025, 20, 0, 1), (2, 90000, '9990001', 2026, 10, 0, 1),
  -- master: 24 numbered seasons, 684 episodes
  (6, 90000, NULL, 1, 20, 0, 1), (6, 90000, NULL, 2, 34, 0, 1), (6, 90000, NULL, 3, 40, 0, 1), (6, 90000, NULL, 4, 44, 0, 1),
  (6, 90000, NULL, 5, 88, 0, 1), (6, 90000, NULL, 6, 40, 0, 1), (6, 90000, NULL, 7, 36, 0, 1), (6, 90000, NULL, 8, 36, 0, 1),
  (6, 90000, NULL, 9, 30, 0, 1), (6, 90000, NULL, 10, 28, 0, 1), (6, 90000, NULL, 11, 26, 0, 1), (6, 90000, NULL, 12, 26, 0, 1),
  (6, 90000, NULL, 13, 24, 0, 1), (6, 90000, NULL, 14, 24, 0, 1), (6, 90000, NULL, 15, 22, 0, 1), (6, 90000, NULL, 16, 22, 0, 1),
  (6, 90000, NULL, 17, 20, 0, 1), (6, 90000, NULL, 18, 20, 0, 1), (6, 90000, NULL, 19, 20, 0, 1), (6, 90000, NULL, 20, 24, 0, 1),
  (6, 90000, NULL, 21, 22, 0, 1), (6, 90000, NULL, 22, 16, 0, 1), (6, 90000, NULL, 23, 12, 0, 1), (6, 90000, NULL, 24, 10, 0, 1),
  -- scene: same as master except master S5-S13 (334 episodes) are split into scene S5-S14
  (1, 90000, NULL, 1, 20, 0, 1), (1, 90000, NULL, 2, 34, 0, 1), (1, 90000, NULL, 3, 40, 0, 1), (1, 90000, NULL, 4, 44, 0, 1),
  (1, 90000, NULL, 5, 44, 0, 1), (1, 90000, NULL, 6, 44, 0, 1), (1, 90000, NULL, 7, 40, 0, 1), (1, 90000, NULL, 8, 36, 0, 1),
  (1, 90000, NULL, 9, 36, 0, 1), (1, 90000, NULL, 10, 30, 0, 1), (1, 90000, NULL, 11, 28, 0, 1), (1, 90000, NULL, 12, 26, 0, 1),
  (1, 90000, NULL, 13, 26, 0, 1), (1, 90000, NULL, 14, 24, 0, 1), (1, 90000, NULL, 15, 24, 0, 1), (1, 90000, NULL, 16, 22, 0, 1),
  (1, 90000, NULL, 17, 22, 0, 1), (1, 90000, NULL, 18, 20, 0, 1), (1, 90000, NULL, 19, 20, 0, 1), (1, 90000, NULL, 20, 20, 0, 1),
  (1, 90000, NULL, 21, 24, 0, 1), (1, 90000, NULL, 22, 22, 0, 1), (1, 90000, NULL, 23, 16, 0, 1), (1, 90000, NULL, 24, 12, 0, 1),
  (1, 90000, NULL, 25, 10, 0, 1),
  -- anidb: three entries with their own ids
  (3, 90000, '99901', 1, 12, 0, 1), (3, 90000, '99902', 2, 12, 0, 1), (3, 90000, '99903', 3, 13, 0, 1);

INSERT INTO passthrus (origin_id, destination_id, element_id, type) VALUES
  (1, 6, 90000, 'sxxexx'), (6, 1, 90000, 'sxxexx'),
  (6, 3, 90000, 'absolute'), (3, 6, 90000, 'absolute');

-- Every regular episode of each location, numbered in order (pos) across its seasons.
CREATE TABLE _load_test_numbers (n INT PRIMARY KEY);
INSERT INTO _load_test_numbers
SELECT a.d + 10 * b.d + 100 * c.d + 1
  FROM (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
 CROSS JOIN (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
 CROSS JOIN (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) c;

CREATE TABLE _load_test_episodes AS
SELECT s.location_id, s.season, n.n AS episode,
       ROW_NUMBER() OVER (PARTITION BY s.location_id ORDER BY s.season, n.n) AS pos
  FROM seasons s JOIN _load_test_numbers n ON n.n <= s.season_size
 WHERE s.element_id = 90000 AND s.season > 0;

-- tvdb <-> master for every regular tvdb episode (678 connections), then master <-> scene for master
-- S5-S13 (334 connections). Master and scene S1-S4 are the same size, so equal pos lines them up.
INSERT INTO directrules (origin_id, destination_id, element_id, name_id, origin_season, origin_episode, destination_season, destination_episode)
SELECT IF(dir = 0, a.location_id, b.location_id), IF(dir = 0, b.location_id, a.location_id), 90000, NULL,
       IF(dir = 0, a.season, b.season), IF(dir = 0, a.episode, b.episode),
       IF(dir = 0, b.season, a.season), IF(dir = 0, b.episode, a.episode)
  FROM _load_test_episodes a
  JOIN _load_test_episodes b ON b.pos = a.pos
       AND ((a.location_id = 2 AND b.location_id = 6) OR (a.location_id = 6 AND b.location_id = 1 AND a.season BETWEEN 5 AND 13))
 CROSS JOIN (SELECT 0 AS dir UNION ALL SELECT 1) d
 ORDER BY a.location_id = 6, a.pos, dir;

DROP TABLE _load_test_episodes;
DROP TABLE _load_test_numbers;
