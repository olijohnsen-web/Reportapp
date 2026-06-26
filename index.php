<?php
require_once 'includes/db.php';

if (!configExists()) {
    header('Location: setup.php');
} else {
    header('Location: login.php');
}
exit;
