<?php
require 'inc/bootstrap.php';

$_SESSION = [];
session_destroy();

redirect('login.php');
