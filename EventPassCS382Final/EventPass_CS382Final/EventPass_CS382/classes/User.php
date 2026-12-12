<?php

class User {

    // Database connection
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    // Update user profile
    public function updateProfile($id, $name, $password): void {

        // Check if name is empty
        if (!trim($name)) {
            throw new Exception('Name is required.');
        }

        // Update name and password if password is provided
        if ($password !== '') {

            if (strlen($password) < 6) {
                throw new Exception(
                    'Password must be at least 6 characters.'
                );
            }

            $q = $this->db->prepare(
                'UPDATE users
                 SET name=?, password=?
                 WHERE user_id=?'
            );

            $q->execute([
                trim($name),
                password_hash($password, PASSWORD_DEFAULT),
                $id
            ]);

        } else {

            // Update name only
            $q = $this->db->prepare(
                'UPDATE users
                 SET name=?
                 WHERE user_id=?'
            );

            $q->execute([
                trim($name),
                $id
            ]);
        }
    }

    // Get all users
    public function all(): array {

        return $this->db->query(
            'SELECT user_id, name, email, role, status
             FROM users
             ORDER BY user_id DESC'
        )->fetchAll();
    }

    // Update user role or status
    public function update($id, $field, $value): void {

        // Update user role
        if (
            $field === 'role' &&
            in_array($value, ['user', 'admin'], true)
        ) {

            $q = $this->db->prepare(
                'UPDATE users SET role=? WHERE user_id=?'
            );

            $q->execute([$value, $id]);

        }

        // Update user status
        elseif (
            $field === 'status' &&
            in_array($value, ['active', 'inactive'], true)
        ) {

            $q = $this->db->prepare(
                "UPDATE users
                 SET status=?
                 WHERE user_id=? AND role<>'admin'"
            );

            $q->execute([$value, $id]);

        }

        // Reject invalid updates
        else {
            throw new Exception('Invalid user update.');
        }
    }

    // Delete user
    public function delete($id): void {

        $q = $this->db->prepare(
            "DELETE FROM users
             WHERE user_id=? AND role<>'admin'"
        );

        $q->execute([$id]);
    }
}
