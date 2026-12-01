<?php
require_once __DIR__ . '/../config.php';
class Login extends DBConnection {
	private $settings;
	public function __construct(){
		global $_settings;
		$this->settings = $_settings;

		parent::__construct();
		ini_set('display_errors', 0);
	}
	public function __destruct(){
		parent::__destruct();
	}
	public function index(){
		echo "<h1>Access Denied</h1> <a href='".base_url."'>Go Back.</a>";
	}
	public function login(){
		if(!($this->conn instanceof mysqli)){
			return json_encode(array('status'=>'failed','msg'=>'Database connection error.'));
		}
		$username = $this->conn->real_escape_string($_POST['username'] ?? '');
		$password = $_POST['password'] ?? '';
		$passHash = md5($password);

		$qry = @$this->conn->query("SELECT * from users where username = '{$username}' and password = '{$passHash}' ");
		if($qry && $qry instanceof mysqli_result && $qry->num_rows > 0){
			foreach($qry->fetch_array() as $k => $v){
				if(!is_numeric($k) && $k != 'password'){
					$this->settings->set_userdata($k,$v);
				}
			}
			$this->settings->set_userdata('login_type',1);
			return json_encode(array('status'=>'success'));
		}else{
			return json_encode(array('status'=>'incorrect'));
		}
	}
	public function logout(){
		if($this->settings->sess_des()){
			redirect('admin/login.php');
		}
	}
	function login_user(){
		if(!($this->conn instanceof mysqli)){
			return json_encode(array('status'=>'failed','_error'=>'Database connection error.'));
		}
		$email = $this->conn->real_escape_string($_POST['email'] ?? '');
		$password = $_POST['password'] ?? '';
		$passHash = md5($password);

		$qry = @$this->conn->query("SELECT * from clients where email = '{$email}' and password = '{$passHash}' ");
		if($qry && $qry instanceof mysqli_result && $qry->num_rows > 0){
			foreach($qry->fetch_array() as $k => $v){
				if(!is_numeric($k) && $k != 'password'){
					$this->settings->set_userdata($k,$v);
				}
			}
			$this->settings->set_userdata('login_type',1);
			$resp['status'] = 'success';
		}else{
			$resp['status'] = 'incorrect';
		}
		if($this->conn->error){
			$resp['status'] = 'failed';
			$resp['_error'] = $this->conn->error;
		}
		return json_encode($resp);
	}
}
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
$auth = new Login();
switch ($action) {
	case 'login':
		echo $auth->login();
		break;
	case 'login_user':
		echo $auth->login_user();
		break;
	case 'logout':
		echo $auth->logout();
		break;
	default:
		echo $auth->index();
		break;
}
