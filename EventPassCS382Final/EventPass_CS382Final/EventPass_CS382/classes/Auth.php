<?php

class Auth {

    // Database connection
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    // Register new user
    public function register($name, $email, $password): array {

        $name = trim($name);
        $email = strtolower(trim($email));

        // Validate user information
        if (
            !$name ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($password) < 6
        ) {
            throw new Exception(
                'Enter a name, valid email and password of at least 6 characters.'
            );
        }

        // Check if email already exists
        $q = $this->db->prepare(
            'SELECT user_id FROM users WHERE email=?'
        );

        $q->execute([$email]);

        if ($q->fetch()) {
            throw new Exception('Email is already registered.');
        }

        // Insert new user into database
        $q = $this->db->prepare(
            "INSERT INTO users(name,email,password,role,status)
             VALUES(?,?,?,'user','active')"
        );

        $q->execute([
            $name,
            $email,
            password_hash($password, PASSWORD_DEFAULT)
        ]);

        // Regenerate the session ID after registration to prevent session fixation.
        session_regenerate_id(true);

        // Save user ID in session
        $_SESSION['user_id'] = (int)$this->db->lastInsertId();

        return $this->currentUser();
    }

    // Login user
    public function login($email, $password): array {

        $q = $this->db->prepare(
            'SELECT * FROM users WHERE email=?'
        );

        $q->execute([strtolower(trim($email))]);

        $u = $q->fetch();

        // Verify email and password
        if (!$u || !password_verify($password, $u['password'])) {
            throw new Exception('Incorrect email or password.');
        }

        // Check account status
        if ($u['status'] !== 'active') {
            throw new Exception('Account is inactive.');
        }

        // Create secure session
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int)$u['user_id'];

        return $this->currentUser();
    }

    // Get current logged-in user
    public function currentUser(): ?array {

        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $q = $this->db->prepare(
            'SELECT user_id,name,email,role,status FROM users WHERE user_id=?'
        );

        $q->execute([$_SESSION['user_id']]);

        $u = $q->fetch();

        if (!$u || $u['status'] !== 'active') {
            unset($_SESSION['user_id']);
            return null;
        }

        return $u;
    }

    // Logout user
    public function logout(): void {

        // Clear authentication data but keep a fresh session for the next login.
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}
