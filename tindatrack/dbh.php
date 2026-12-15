<?php

$server = "sql201.infinityfree.com";
$username = "if0_43704811";
$password = "Yustupid6969123";
$dbname = "if0_43704811_Croisant";

$conn = mysqli_connect($server, $username, $password, $dbname);

if(!$conn){
    die("Connected Failed:" .mysqli_connect_error()); 
}

?>

