<?php

// curl '10.0.0.12/set_allowed_ips.php?user_id=fror@dtu.dk&pod=ubuntu-focal-fror-dtu-dk&ips=&web=private'

require_once __DIR__ . '/trusted_source.php';
sciencedata_require_trusted_source();

$_GET = array_map(function($x){return escapeshellcmd($x);}, $_GET);

$owner = $_GET['user_id']; // ID of the user logged into ScienceData
$pod = $_GET['pod']; // Name of the pod
$ips = empty($_GET['ips'])?"":$_GET['ips']; // Comma-separated list of CIDRs, each of which can be fed to iptables
// Web port: "public" (open to everyone) or "private" (like SSH: only $ips); empty = unchanged
$web = empty($_GET['web'])?"":$_GET['web'];
if($web!=="" && $web!=="public" && $web!=="private"){
	header($_SERVER['SERVER_PROTOCOL'] . " 400 Bad Request", true, 400);
	echo "<h1>web must be public or private</h1>";
	exit;
}

$output = null;
$retval = null;

if(empty($owner) || empty($pod)){
	header($_SERVER['SERVER_PROTOCOL'] . " 403 Forbidden", true, 403);
	echo "<h1>Missing parameter(s)!</h1>";
	exit;
}

exec('export KUBECONFIG=/etc/kubernetes/pods.conf; set_allowed_ips -u "'.$owner.'" '.($web===""?"":'-w "'.$web.'" ').' "'.$pod.'" "'.$ips.'"', $output, $retval);

if($retval===0){
	echo "{\"data\":{\"name\":\"$pod\", ".
			"\"message\":\"OK\"}, ".
			"\"status\":\"success\"}";
}
else{
	header($_SERVER['SERVER_PROTOCOL'] . " 500 Internal Server Error", true, 500);
	echo "{\"data\":{\"error\": \"".serialize($output)."\", ".
									"\"message\":\"Something went wrong...\"}, ".
				"\"status\":\"error\"}";
}

?>
