
<?php
session_start();

class Auth {
    public function login($username, $password) {
        // Akun sementara untuk pengujian
        if ($username === "admin" && $password === "admin123") {
            $_SESSION['user'] = $username;
            $_SESSION['role'] = "admin";
            return true;
        }

        return false;
    }

    public function logout() {
        session_destroy();
        header("Location: login.php");
        exit;
    }

    public function isLogin() {
        return isset($_SESSION['user']);
    }
}
?>
