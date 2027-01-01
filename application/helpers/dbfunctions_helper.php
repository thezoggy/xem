<?

function userNameByID($db,$id){
	$user = $db->get_where('users',array('user_id'=>$id));
	if(rows($user)){
		$user = getFirst($user);
		return $user['user_nick'];
	}
	return 'unknown';
}

function grantAccess($lvl=0){
	if(!$lvl)
		return true;
	$CI =& get_instance();
	if($CI->session->userdata('logged_in'))
		if($CI->session->userdata('user_lvl')>=$lvl)
			return true;
	return false;
}

function getShows($db,$term=false){
    $query = "SELECT `id`, `main_name`, `last_modified`, `created` FROM `elements` WHERE `type` = 'show' AND `status` > 0 AND `parent` = 0 ORDER BY `main_name`";
    if($term) {
        $term = $db->escape_str($term);
        $query = "SELECT  e.id, e.main_name, e.last_modified, e.created, n.name FROM `elements` AS e LEFT JOIN `names` AS n ON n.element_id = e.id WHERE (n.name LIKE '%" . $term . "%' OR e.main_name LIKE '%" . $term . "%' OR n.name SOUNDS LIKE '" . $term . "' AND n.language = 'us' OR e.main_name SOUNDS LIKE '" . $term . "' AND n.language = 'us' ) AND `status` > 0  AND `parent` = 0 GROUP BY e.main_name ORDER BY e.main_name";
    }

    $shows = $db->query($query);
    // log_message('debug', $db->last_query());
    if(!$shows) {
        return array();
    }
    $shows = $shows->result();
    if($shows) {
        return $shows;
    } else {
        return array();
    }
}

function rows($db_result){
	if($db_result)
		if($db_result->num_rows())
			return $db_result->num_rows();
	return 0;
}
function buildLocations($oh, $all=false){
    if($all)
    	$locations = $oh->db->get('locations');
    else
    	$locations = $oh->db->get_where('locations',array('status'=>1));
	$locationsArray = array();
	if(rows($locations))
		foreach($locations->result_array() as $curLocation){
			$locationsArray[$curLocation['id']] = new Location($oh, $curLocation['id']);
		}
	return $locationsArray;
}

function buildSimpleLanguageArray($langs){
    $out = array();
    // i will let this crash when no languages are set a check does not make sense in running env
    foreach ($langs->result() as $curLang) {
        $out[$curLang->id] = $curLang->name;
    }
    return $out;
}

function getFirst($row){
	$row = $row->result_array();
	return $row[0];
}

function print_o($obj){
	print "<pre>".$obj."</pre>";
}

function print_query($db){
	print "<pre>";
	print_r($db->last_query());
	print "</pre>";
}

function pretty_locations($locations){
	$spans = array();
	foreach($locations as $location){
		$spans[] = '<span class="entityname '.$location->name.'">'.$location->name.'</span>';
	}
	return implode(",",$spans);
}

function startswith($haystack, $needle){
    return strpos($haystack, $needle) === 0;
}

function endswith($haystack, $needle){
    return startswith(strrev($haystack), strrev($needle));
}

function imgLazy($arg,$bool=false){
	$path = $arg;
	if(is_array($arg))
		$path = $arg['src'];
	$fullpath = substr(BASEPATH, 0, strlen(BASEPATH)-strlen('system/'))."/".$path;
	if(file_exists($fullpath))
		return img($arg,$bool);
	else
		return "<!-- no image found at ".$fullpath." -->";
}
function anchorEncode($url,$toLink=false,$attr=false){
	return anchor(htmlentities($url), $toLink, $attr);
}


function zero_pad($input, $length=2){
	return str_pad($input, $length , "0", STR_PAD_LEFT);
}

function curPageURL() {
	$pageURL = 'http';
	if (isset($_SERVER["HTTPS"]))
		if ($_SERVER["HTTPS"] == "on") {
			$pageURL .= "s";
		}

	$pageURL .= "://";
	if ($_SERVER["SERVER_PORT"] != "80") {
		$pageURL .= $_SERVER["SERVER_NAME"].":".$_SERVER["SERVER_PORT"].$_SERVER["REQUEST_URI"];
	} else {
		$pageURL .= $_SERVER["SERVER_NAME"].$_SERVER["REQUEST_URI"];
	}
	return $pageURL;
}

function seasonSort($seasonA,$seasonB) {
   	return $seasonA->season > $seasonB->season;
}

function showSort($showA,$showB) {
   	return $showA->main_name > $showB->main_name;
}

function seasonKeySort($sa,$sb){
	return $sa > $sb;
}

/**
 * May the logged-in user edit this show or draft? Same rule as the show page: public shows need
 * level 5, active drafts need at least the draft's lock level.
 */
function hasEditRight($oh, $element_id){
    $CI =& get_instance();
    if (!$CI->session->userdata('logged_in') || !is_numeric($element_id)) {
        return false;
    }
    $element = $oh->db->get_where('elements', array('id' => (int)$element_id));
    if (!rows($element)) {
        return false;
    }
    $element = getFirst($element);
    $level = (int)$CI->session->userdata('user_lvl');
    $status = (int)$element['status'];
    if ($element['parent'] != 0) {
        return $status >= 1 && $level >= $status;
    }
    return $level >= 5 && $level >= $status;
}

/**
 * The show/draft a `names`, `seasons` or `passthrus` row belongs to (0 if there is no such row).
 * Edit actions must check rights on this, not on an element_id sent alongside the row's id.
 */
function elementIdOf($db, $table, $id){
    if (!is_numeric($id)) {
        return 0;
    }
    $db->select('element_id');
    $row = $db->get_where($table, array('id' => (int)$id));
    if (!rows($row)) {
        return 0;
    }
    $row = getFirst($row);
    return (int)$row['element_id'];
}

/**
 * May the visitor look at this show or draft? Public shows and active drafts are public pages;
 * deleted shows, replaced versions and deleted drafts are for admins (level 4) only.
 */
function canViewElement($oh, $element_id){
    if (!is_numeric($element_id)) {
        return false;
    }
    $element = $oh->db->get_where('elements', array('id' => (int)$element_id));
    if (!rows($element)) {
        return false;
    }
    $element = getFirst($element);
    return $element['status'] > 0 || userHasLvl(4);
}

/**
 * Why a show name or alias can't be stored as given, or '' if it can. The columns hold 160
 * characters of 3-byte UTF-8: longer names used to be cut off and emoji turned into "????".
 */
function nameProblem($name){
    if (preg_match('//u', $name) !== 1) {
        return 'Names must be valid UTF-8 text.';
    }
    if (preg_match('/[^\x{0}-\x{FFFF}]/u', $name)) {
        return 'Names cannot contain emoji or other 4-byte characters.';
    }
    if (preg_match_all('/./us', $name) > 160) {
        return 'Names are limited to 160 characters.';
    }
    return '';
}

/** Shortens text to $max characters (not bytes, so multi-byte characters are never cut in half). */
function shortenText($text, $max){
    if (preg_match_all('/./us', $text, $chars) <= $max) {
        return $text;
    }
    return implode('', array_slice($chars[0], 0, $max)).'...';
}

/**
 * Why a season's identifier can't be stored as given, or '' if it can. Identifiers are numbers. Every
 * location other than scene and master needs one: /map only finds a season by its stored identifier.
 */
function seasonIdentifierProblem($db, $location_id, $identifier){
    $location = $db->get_where('locations', array('id' => (int)$location_id));
    if (!rows($location)) {
        return 'Unknown location.';
    }
    $location = getFirst($location);
    if ($identifier === null || $identifier === '') {
        return in_array($location['name'], array('scene', 'master')) ? '' : 'Enter the '.$location['name'].' id for this season.';
    }
    if (!preg_match('/^\d+$/', $identifier)) {
        return 'The '.$location['name'].' id must be a number.';
    }
    return '';
}

/**
 * The lock-level menu for a show or draft at lock level $status, as value => label. '' keeps the current
 * lock; the other choices are the levels setLockLevel accepts (1-3) up to the user's own level, and none
 * when the lock is above the user's level. Setting a level on a pending draft (4) withdraws its request.
 */
function lockLevelOptions($status, $isDraft, $userLevel){
    $status = (int)$status;
    if ($status == 1) {
        $keep = 'Keep: not locked (level 1)';
    } elseif ($status == 4 && $isDraft) {
        $keep = 'Keep: public request pending (level 4)';
    } else {
        $keep = 'Keep: level '.$status.' and up';
    }
    $options = array('' => $keep);
    if ($status > $userLevel) {
        return $options;
    }
    $note = ($status == 4 && $isDraft) ? ' (withdraws the public request)' : '';
    for ($level = 2; $level <= 3 && $level <= $userLevel; $level++) {
        if ($level != $status) {
            $options[$level] = 'Lock to level '.$level.' and up'.$note;
        }
    }
    if ($status != 1) {
        $options[1] = 'Clear lock: anyone logged in'.$note;
    }
    return $options;
}

function userHasLvl($level){
    $CI =& get_instance();
    if (!$CI->session->userdata('logged_in')) {
        return false;
    }
    return  ($CI->session->userdata('user_lvl') >= $level && $level > 0);
}

function justNames($objs) {
    $out = array();
    foreach ($objs as $obj)
        $out[] = $obj->name;
   return $out;
}

?>