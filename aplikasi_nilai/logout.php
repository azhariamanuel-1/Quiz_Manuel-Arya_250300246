<?php
session_start();

session_unset();
session_destroy();

header("Location: login.php");
exit;
?>
<a href="logout.php" class="logout-btn">
    <i class="bi bi-box-arrow-right"></i>
    Logout
</a>