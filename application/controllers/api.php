<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');


class Api extends CI_Controller {

	function __construct(){
		parent::__construct();

		$this->load->helper("url");
		$this->load->model('dbobjectcache');
		$this->history = new History($this->db,$this->session);
		$this->dbcache = new DBCache($this->db);
		$this->oh = new Objectholder($this->db, $this->dbobjectcache, $this->history, $this->dbcache);
	}

	public function index(){
		redirect('xem');
	}


	public function saveCon(){
		if(!hasEditRight($this->oh, $_POST['elementID'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}

		/*
		Reg successful for: ?cmd=newCon&fromLiID=tvdb_1_5&toLiID=anidb_1_3&conID=3&paperID=paper_tvdb_anidb&fID=2&fName=tvdb&fSeason=1&fEpisode=1&tID=3&tName=anidb&tEpisode=3
		*/
		$origin = new Location($this->oh, $_POST['fID']);
		$destination = new Location($this->oh, $_POST['tID']);

		$directrule = new Directrule($this->oh);
		array('origin_id','destination_id', 'element_id', 'name_id', 'origin_season', 'origin_episode', 'destination_season',	'destination_episode');
		$directrule->origin_id = $_POST['fID'];
		$directrule->destination_id = $_POST['tID'];
		$directrule->element_id = $_POST['elementID'];
		$directrule->name_id = null;

		$directrule->origin_season = $_POST['fSeason'];
		$directrule->origin_episode = $_POST['fEpisode'];
		$directrule->destination_season = $_POST['tSeason'];
		$directrule->destination_episode = $_POST['tEpisode'];
		$directrule->save();
		if($directrule->id){
			$directrule->reverse();
			$directrule->save();
			if($directrule->id){
				$this->_fullOut('success',$_POST);
				return true;
			}
		}
		$this->_fullOut('failure',$_POST);


	}
	public function deleteCon(){
		if(!hasEditRight($this->oh, $_POST['elementID'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		$directrule = new Directrule($this->oh);
		$directrule->origin_id = $_POST['fID'];
		$directrule->destination_id = $_POST['tID'];
		$directrule->element_id = $_POST['elementID'];
		$directrule->name_id = null;

		$directrule->origin_season = $_POST['fSeason'];
		$directrule->origin_episode = $_POST['fEpisode'];
		$directrule->destination_season = $_POST['tSeason'];
		$directrule->destination_episode = $_POST['tEpisode'];


		if($directrule->delete()){
			$directrule->reverse();
			if($directrule->delete()){
				$this->_fullOut('success',$_POST);
				return true;
			}
		}
		$this->_fullOut('failure',$_POST);
	}

	public function savePassthru(){
		if(!hasEditRight($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		// An existing passthru may only be changed through the show it belongs to.
		if((int)$_POST['id'] && elementIdOf($this->db, 'passthrus', $_POST['id']) !== (int)$_POST['element_id']) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		$origin = new Location($this->oh);
		$origin->name = $_POST['origin'];
		$origin->load();
		$destination = new Location($this->oh);
		$destination->name = $_POST['destination'];
		$destination->load();
		if($origin->id && $destination->id){

			$newPass = new Passthru($this->oh, (int)$_POST['id']);
			$newPass->origin_id = $origin->id;
			$newPass->destination_id = $destination->id;
			$newPass->element_id = $_POST['element_id'];
			$newPass->load();
			$newPass->type = $_POST['type'];
			if($newPass->save()){
				$newPass->reverse();
				unset($newPass->type);
				$newPass->load();
				$newPass->type = $_POST['type'];
				if($newPass->save()){
					$this->_fullOut('success',$_POST);
					return true;
				}
			}
		}

		$this->_fullOut('failure',$_POST);
	}

	public function deletePassthru(){
		if(!hasEditRight($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}

		$origin = new Location($this->oh);
		$origin->name = $_POST['origin'];
		$origin->load();
		$destination = new Location($this->oh);
		$destination->name = $_POST['destination'];
		$destination->load();

		if($origin->id && $destination->id){
			$newPass = new Passthru($this->oh);

			$newPass->origin_id = $origin->id;
			$newPass->destination_id = $destination->id;
			$newPass->element_id = $_POST['element_id'];

			if($newPass->delete()){

				$newPass->reverse();
				if($newPass->delete()){
					$this->_fullOut('success',$_POST);
					return true;
				}
			}


		}

		$this->_fullOut('failure',$_POST);
	}
	function saveEntityOrder(){
		if(!hasEditRight($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		$element = new Element($this->oh, $_POST['element_id']);
		$element->entity_order = $_POST['order'];
		$element->save();

		$this->_fullOut('success',$_POST);

	}

	function saveNewName(){
		if(!hasEditRight($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		if($problem = nameProblem($_POST['name'])) {
			$this->_fullOut('failure',array(),$problem);
			return false;
		}
		$element = new Element($this->oh, $_POST['element_id']);
		$element->main_name = $_POST['name'];
		$element->save();

		$this->_fullOut('success',$_POST);
	}

	function saveAltenativeName(){
		if(!hasEditRight($this->oh, $_POST['element_id']) || elementIdOf($this->db, 'names', $_POST['name_id']) !== (int)$_POST['element_id']) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		if($problem = nameProblem($_POST['name'])) {
			$this->_fullOut('failure',array(),$problem);
			return false;
		}
		$name = new Name($this->oh, $_POST['name_id']);
		$name->name = $_POST['name'];
		$name->save();

		$this->_fullOut('success',$_POST);
	}

	function deleteAltenativeName(){
		if(!hasEditRight($this->oh, $_POST['element_id']) || elementIdOf($this->db, 'names', $_POST['name_id']) !== (int)$_POST['element_id']) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		$name = new Name($this->oh, $_POST['name_id']);
		$name->delete();

		$this->_fullOut('success',$_POST);
	}

	function showRevision(){
		if(!hasEditRight($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		$out = array();

		$obj_id = (int)$_POST['element_id'];

		$this->db->order_by('time', 'desc');
		$result = $this->db->get_where('history', array('element_id' => $obj_id));
		if(rows($result)){
			foreach($result->result() as $curRevsion){
				$newRaw = json_decode($curRevsion->new_data,true);
				$oldRaw = json_decode($curRevsion->old_data,true);
				$diff = array_diff($newRaw,$oldRaw);
				$old = array();
				$new = array();
				if(count($diff))
					foreach($diff as $changedKey=>$newValue){
						$new[$changedKey] = $newRaw[$changedKey];
						if(isset($oldRaw[$changedKey]))
							$old[$changedKey] = $oldRaw[$changedKey];
						else
							$old[$changedKey] = "-";
					}
				else{
					$old = $oldRaw;
					$new = $newRaw;
				}


				$userName = userNameByID($this->db,$curRevsion->user_id); // this might make it very slow
				$out[] = array("time"=>$curRevsion->time,
								"revision"=>$curRevsion->revision,
								"type"=>$curRevsion->obj_type,
								"action"=>$curRevsion->action,
								"user"=>$userName,
								"diff"=>json_encode($diff),
								"old"=>json_encode($old),
								"new"=>json_encode($new));
			}
		}

		$this->_fullOut('success',$out);
	}

	function autocomplete(){
		if(!isset($_POST['term'])){
			$this->_fullOut('failure',array(),'no search term');
			return false;
		}
		$term = $this->security->xss_clean($_POST['term']);
		$term = $this->db->escape_like_str($term);
		// like
		$out = array();

		$tmp = $this->db->query('SELECT `main_name` FROM `elements` WHERE (`main_name` LIKE "%'.$term.'%") AND `status` > 0  AND `parent` = 0 ORDER BY `main_name`');
		if(rows($tmp))
			foreach($tmp->result() as $curRow){
				array_push($out,$curRow->main_name);
			}
		$tmp = $this->db->query('SELECT DISTINCT `name` FROM `names` JOIN `elements` AS p ON names.element_id=p.id AND p.status > 0 AND p.parent = 0 WHERE name LIKE "%'.$term.'%" ORDER BY `name`');
		if(rows($tmp))
			foreach($tmp->result() as $curRow){
				array_push($out,$curRow->name);
			}

		$this->_fullOut('success',$out);
		return;

	}

	function getLanguages(){
	    $langs = $this->db->get('languages');
	    // i will let this crash when no languages are set a check does not make sense in running env
	    $out = $langs->result_array();
		$this->_fullOut('success',$out);
    }

	/**
	 * Where an episode of the show/draft being viewed lands in the other columns (the show editor's
	 * episode click). Unlike /map this also covers drafts, and for admins deleted shows and versions.
	 */
	function addresses(){
		if(!isset($_POST['element_id']) || !canViewElement($this->oh, $_POST['element_id'])) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		if(!isset($_POST['origin'])) {
			$this->_fullOut('failure',array(),"missing origin");
			return false;
		}
		$p = new Postman($this->oh, 'xem_'.(int)$_POST['element_id'], $_POST['origin'], false, false);
		if(!$p->element) {
			$this->_fullOut('failure',array(),"unknown origin");
			return false;
		}
		$season = isset($_POST['season']) ? $_POST['season'] : null;
		$episode = isset($_POST['episode']) ? $_POST['episode'] : null;
		$absolute = isset($_POST['absolute']) ? $_POST['absolute'] : null;
		$this->_fullOut('success',$p->resolveAddress($season, $episode, $absolute));
	}

    function nameUpdate(){
		if(!$this->session->userdata('logged_in')) {
			redirect('user/login');
		}
		if(!hasEditRight($this->oh, elementIdOf($this->db, 'names', $_POST['name_id']))) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		}
		if(isset($_POST['name']) && $_POST['name'] != '' && $problem = nameProblem($_POST['name'])) {
			$this->_fullOut('failure',array(),$problem);
			return false;
		}
        $name = new Name($this->oh, $_POST['name_id']);
        if(isset($_POST['name']) && $_POST['name'] != '') {
            $name->name = $_POST['name'];
        }
        if(isset($_POST['language']))
            $name->language = $_POST['language'];
        $name->save();

		$this->_fullOut('success',$_POST);

    }
    function savePage() {
        if(!userHasLvl(4)) {
			$this->_fullOut('failure',array(),"not enough rights");
			return false;
		};

		$page = $_POST['page'];
		$content = $_POST['content'];
        $c = new Content($this->oh, $page);
        $c->content = $content;
        $c->save();

		$this->_fullOut('success',$_POST);
    }

    /*
    {RESULT_SUCCESS:"success",
        RESULT_FAILURE:"failure",
        RESULT_TIMEOUT:"timeout",
        RESULT_ERROR:"error",
        RESULT_DENIED:"denied",
    }
	*/

	function _fullOut($status, $data ,$message=''){
		if(!$data)
			$data=array();
		$this->output->set_content_type('application/json')->set_output(json_encode(array('result'=>$status,'data'=>$data,'message'=>$message)));
	}

}
