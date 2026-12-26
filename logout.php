<?php
require_once 'config/config.php';
logAuditTrail('logout', 'User logged out', 'success');
session_destroy();
header('Location: index.php');
exit();
?>