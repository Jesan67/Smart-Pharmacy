<?php
// logout.php - forgets the logged-in user and goes back to the login page.
require_once 'includes/functions.php';

session_unset();    // remove all session values
session_destroy();  // end the session
go_to('login.php');
