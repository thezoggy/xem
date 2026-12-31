<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');
/*
| Database settings for the Docker dev environment (CI_ENV=docker, see compose.yaml).
| Values come from the container environment; prod keeps using application/config/database.php.
*/

$active_group = 'default';
$active_record = TRUE;

$db['default']['hostname'] = getenv('DB_HOST') ?: 'db';
$db['default']['username'] = getenv('DB_USER') ?: 'xem';
$db['default']['password'] = getenv('DB_PASS') ?: 'xem';
$db['default']['database'] = getenv('DB_NAME') ?: 'xem';
$db['default']['dbdriver'] = 'mysqli';
$db['default']['dbprefix'] = '';
$db['default']['pconnect'] = FALSE;
$db['default']['db_debug'] = filter_var(getenv('DB_DEBUG'), FILTER_VALIDATE_BOOLEAN);
$db['default']['cache_on'] = FALSE;
$db['default']['cachedir'] = '';
$db['default']['char_set'] = 'utf8';
$db['default']['dbcollat'] = 'utf8_unicode_ci';
$db['default']['swap_pre'] = '';
$db['default']['autoinit'] = TRUE;
$db['default']['stricton'] = FALSE;


/* End of file database.php */
/* Location: ./application/config/docker/database.php */
