
<?php
class Access {
    public function checkLogin() {
        if (!isset($_SESSION['user'])) {
            header("Location: login.php");
            exit;
        }
    }

    public function checkAdmin() {
        $this->checkLogin();

        if ($_SESSION['role'] !== 'admin') {
            die("Anda tidak memiliki hak akses!");
        }
    }
}
?>
