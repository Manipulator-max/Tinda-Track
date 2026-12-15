<?php

$server = "sql204.infinityfree.com";
$username = "if0_43705468";
$password = "Yustupid6969123";
$dbname = "if0_43705468_Croisant";

$conn = mysqli_connect($server, $username, $password, $dbname);

if(!$conn){
    die("Connected Failed:" .mysqli_connect_error()); 
}

?>

