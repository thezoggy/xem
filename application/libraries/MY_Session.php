<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class MY_Session extends CI_Session {

	public function __construct($params = array())
	{
		if (config_item('encryption_key_missing'))
		{
			log_message('error', 'No encryption key configured (XEM_ENCRYPTION_KEY or application/config/encryption_key.php); logins will not persist.');
		}
		parent::__construct($params);
	}

    // --------------------------------------------------------------------

    /**
     * sess_update()
     *
     * Do not update an existing session on ajax or xajax calls
     *
     * @access    public
     * @return    void
     */
	public function sess_update()
	{
		$CI =& get_instance();

		if ( ! $CI->input->is_ajax_request())
		{
			parent::sess_update();
		}
	}

	/**
	 * Same as CI_Session::sess_destroy(), but expires the cookie through _send_cookie().
	 */
	public function sess_destroy()
	{
		if ($this->sess_use_database === TRUE && isset($this->userdata['session_id']))
		{
			$this->CI->db->where('session_id', $this->userdata['session_id']);
			$this->CI->db->delete($this->sess_table_name);
		}

		$this->_send_cookie(addslashes(serialize(array())), $this->now - 31500000);

		$this->userdata = array();
	}

	/**
	 * Same as CI_Session::_set_cookie(), but sends the cookie through _send_cookie().
	 */
	public function _set_cookie($cookie_data = NULL)
	{
		if (is_null($cookie_data))
		{
			$cookie_data = $this->userdata;
		}

		$cookie_data = $this->_serialize($cookie_data);

		if ($this->sess_encrypt_cookie == TRUE)
		{
			$cookie_data = $this->CI->encrypt->encode($cookie_data);
		}

		$cookie_data .= hash_hmac('sha1', $cookie_data, $this->encryption_key);

		$expire = ($this->sess_expire_on_close === TRUE) ? 0 : $this->sess_expiration + time();

		$this->_send_cookie($cookie_data, $expire);
	}

	/**
	 * setcookie() on PHP 5 can't set SameSite, so build the header ourselves:
	 * HttpOnly (no script access), SameSite=Lax (not sent on cross-site POSTs or
	 * embedded requests) and Secure whenever the visitor is on HTTPS.
	 */
	private function _send_cookie($value, $expire)
	{
		$cookie = $this->sess_cookie_name.'='.rawurlencode($value);
		if ($expire)
		{
			$cookie .= '; expires='.gmdate('D, d-M-Y H:i:s', $expire).' GMT; Max-Age='.max(0, $expire - time());
		}
		$cookie .= '; path='.$this->cookie_path;
		if ($this->cookie_domain != '')
		{
			$cookie .= '; domain='.$this->cookie_domain;
		}
		if ($this->cookie_secure || $this->_is_https())
		{
			$cookie .= '; secure';
		}
		$cookie .= '; HttpOnly; SameSite=Lax';

		header('Set-Cookie: '.$cookie, FALSE);
	}

	private function _is_https()
	{
		if ( ! empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
		{
			return TRUE;
		}
		// Behind Cloudflare the origin is reached over HTTP; the visitor's scheme arrives in this header.
		return isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
	}
}

// ------------------------------------------------------------------------
/* End of file MY_Session.php */
/* Location: ./application/libraries/MY_Session.php */