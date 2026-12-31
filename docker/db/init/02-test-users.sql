-- Local-only test accounts; password for all of them is `xem-dev`.
-- Levels: 1 = user, 3 = editor, 4 = admin, 5 = super admin.
-- IDs are fixed because 03-fixtures.sql maps history rows onto them.
INSERT INTO `users`
  (`user_id`, `user_email`, `user_nick`, `user_pass`, `user_lvl`, `user_date`, `user_modified`, `user_activationcode`,
   `config_email_new_account`, `config_email_new_show`, `config_email_public_request`)
VALUES
  (1, 'test_user@example.invalid',   'test_user',   '$2y$08$TpZpSDBjhz3YOxWLpyuNMOlbeiC2QATDy1K0MfRzyR6eWChsbZSQK', 1, NOW(), NOW(), 'xxx', 0, 0, 0),
  (2, 'test_editor@example.invalid', 'test_editor', '$2y$08$TpZpSDBjhz3YOxWLpyuNMOlbeiC2QATDy1K0MfRzyR6eWChsbZSQK', 3, NOW(), NOW(), 'xxx', 0, 0, 0),
  (3, 'test_admin@example.invalid',  'test_admin',  '$2y$08$TpZpSDBjhz3YOxWLpyuNMOlbeiC2QATDy1K0MfRzyR6eWChsbZSQK', 4, NOW(), NOW(), 'xxx', 0, 0, 0),
  (4, 'test_super@example.invalid',  'test_super',  '$2y$08$TpZpSDBjhz3YOxWLpyuNMOlbeiC2QATDy1K0MfRzyR6eWChsbZSQK', 5, NOW(), NOW(), 'xxx', 0, 0, 0);
