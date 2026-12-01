<?php 
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
if(!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
    $protoParts = explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO']);
    $link = strtolower(trim($protoParts[0]));
} elseif(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    $link = "https";
} else {
    $link = "http";
}
$link .= "://";
$link .= $_SERVER['HTTP_HOST'] ?? 'localhost';
$link .= $_SERVER['REQUEST_URI'] ?? '/';
$is_admin_logged_in = isset($_SESSION['userdata']) && (int)($_SESSION['userdata']['login_type'] ?? 0) === 1;
if(!$is_admin_logged_in && !strpos($link, 'login.php')){
	if(isset($_SESSION['userdata']) && (int)($_SESSION['userdata']['login_type'] ?? 0) !== 1){
		redirect('index.php');
		exit;
	}
	redirect('admin/login.php');
	exit;
}
if($is_admin_logged_in && strpos($link, 'login.php')){
	redirect('admin/index.php');
	exit;
}
