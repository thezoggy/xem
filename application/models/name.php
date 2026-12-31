<?
class Name extends DBObject{
	
	function __construct($oh, $id=0){
		$dataFields = array("element_id","season","name","language");

      	parent::__construct($oh, $dataFields, $id);
	}

	/**
	 * Without an id, DBObject::load() looks for an identical row using the column's collation, which
	 * also ignores accents: adding "Mao 2099" next to "Maô 2099" overwrote it. Here only a name that
	 * differs in letter case counts as the same alias, and the existing spelling is kept.
	 */
	public function load(){
		if($this->id || !isset($this->name)){
			return parent::load();
		}
		$where = $this->buildNameValueArray();
		unset($where['name']);
		$this->db->where('CAST(LOWER(`name`) AS BINARY) = CAST(LOWER('.$this->db->escape($this->name).') AS BINARY)', NULL, FALSE);
		$match = $this->db->get_where($this->table, $where);
		if(rows($match)){
			$row = $match->row_array();
			$this->id = $row['id'];
			unset($row['id']);
			$this->name = $row['name'];
			$this->initialData = $row;
		}
	}
}
?>