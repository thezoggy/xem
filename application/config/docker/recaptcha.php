<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');
/*
| reCAPTCHA settings for the Docker dev environment (CI_ENV=docker).
| Defaults are Google's public test keys: the widget always passes and shows a "testing only" banner.
| https://developers.google.com/recaptcha/docs/faq#id-like-to-run-automated-tests-with-recaptcha.-what-should-i-do
*/

$config['recaptcha_site_key'] = getenv('RECAPTCHA_SITE_KEY') ?: '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
$config['recaptcha_secret_key'] = getenv('RECAPTCHA_SECRET_KEY') ?: '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
$config['recaptcha_lang'] = 'en';


/* End of file recaptcha.php */
/* Location: ./application/config/docker/recaptcha.php */
