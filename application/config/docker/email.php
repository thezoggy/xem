<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');
/*
| Email settings for the Docker dev environment (CI_ENV=docker): all mail goes to Mailpit.
*/

$config['protocol'] = 'smtp';

$config['smtp_host'] = getenv('SMTP_HOST') ?: 'mailpit';
$config['smtp_user'] = '';
$config['smtp_pass'] = '';
$config['smtp_port'] = (int) (getenv('SMTP_PORT') ?: 1025);
$config['smtp_timeout'] = 5;

$config['charset'] = 'utf-8';
$config['wordwrap'] = FALSE;
$config['mailtype'] = 'html';
// Double quotes matter: '\r\n' would be a literal backslash sequence and break SMTP.
$config['crlf'] = "\r\n";
$config['newline'] = "\r\n";


/* End of file email.php */
/* Location: ./application/config/docker/email.php */
