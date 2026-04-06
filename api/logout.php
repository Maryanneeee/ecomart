<?php
// api/logout.php
require_once __DIR__ . '/../includes/bootstrap.php';
logoutUser();
flashInfo('You have been signed out.');
redirect('pages/login.php');
