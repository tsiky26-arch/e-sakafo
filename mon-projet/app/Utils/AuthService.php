<?php

declare(strict_types=1);

namespace App\Utils;

use DomainException;
use flight\database\SimplePdo;
use flight\Session;
use PDO;
use PDOException;

final class AuthService
{
    public const ROLE_USER = 'utilisateur';
    public const ROLE_MANAGER = 'gestionnaire';
    public const ROLE_ADMIN = 'administrateur';

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    public function __construct(SimplePdo $db, Session $session)
    {
        $this->db = $db;
        $this->session = $session;
    }

    public function emailExists(string $email): bool
    {
        $count = $this->db->runQuery(
            'SELECT COUNT(*) FROM users WHERE email = ?',
            [$email]
        )->fetchColumn();

        return (int) $count > 0;
    }

    public function emailExistsForAnotherUser(string $email, int $userId): bool
    {
        return (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?',
            [$email, $userId]
        )->fetchColumn() > 0;
    }

    public function passwordMatches(int $userId, string $password): bool
    {
        $hash = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE id = ?',
            [$userId]
        )->fetchColumn();
        return is_string($hash) && password_verify($password, $hash);
    }

    public function updateProfile(int $userId, string $name, string $email, string $currentPassword): void
    {
        if (!$this->passwordMatches($userId, $currentPassword)) {
            throw new DomainException('Le mot de passe actuel est incorrect.');
        }
        if ($this->emailExistsForAnotherUser($email, $userId)) {
            throw new DomainException('Cette adresse e-mail est déjà utilisée.');
        }
        try {
            $this->db->runQuery(
                'UPDATE users SET nom = ?, email = ? WHERE id = ?',
                [$name, $email, $userId]
            );
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new DomainException('Cette adresse e-mail est déjà utilisée.', 0, $exception);
            }
            throw $exception;
        }
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        if (!$this->passwordMatches($userId, $currentPassword)) {
            throw new DomainException('Le mot de passe actuel est incorrect.');
        }
        $this->db->runQuery(
            'UPDATE users SET password_hash = ? WHERE id = ?',
            [password_hash($newPassword, PASSWORD_DEFAULT), $userId]
        );
    }

    public function register(string $name, string $email, string $password): bool
    {
        try {
            $this->db->runQuery(
                'INSERT INTO users (nom, email, password_hash, role) VALUES (?, ?, ?, ?)',
                [$name, $email, password_hash($password, PASSWORD_DEFAULT), self::ROLE_USER]
            );
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return false;
            }

            throw $exception;
        }

        return true;
    }

    public function authenticate(string $email, string $password): bool
    {
        $user = $this->db->runQuery(
            "SELECT id, password_hash, failed_attempts, locked_until,
                    CASE WHEN locked_until IS NOT NULL AND locked_until > datetime('now')
                         THEN 1 ELSE 0 END AS is_locked
             FROM users
             WHERE email = ?",
            [$email]
        )->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user) || (int) $user['is_locked'] === 1) {
            return false;
        }

        if ($user['locked_until'] !== null) {
            $this->db->runQuery(
                'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?',
                [(int) $user['id']]
            );
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->db->runQuery(
                "UPDATE users
                 SET failed_attempts = failed_attempts + 1,
                     locked_until = CASE
                         WHEN failed_attempts + 1 >= 5 THEN datetime('now', '+15 minutes')
                         ELSE NULL
                     END
                 WHERE id = ?",
                [(int) $user['id']]
            );
            return false;
        }

        $this->db->runQuery(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?',
            [(int) $user['id']]
        );
        $this->session->regenerate(true);
        $this->session->set('user_id', (int) $user['id']);
        return true;
    }

    /**
     * @return array{id:int,nom:string,email:string,role:string,cree_le:string}|null
     */
    public function currentUser(): ?array
    {
        $userId = $this->session->get('user_id');
        if (!is_int($userId) || $userId < 1) {
            return null;
        }

        $user = $this->db->runQuery(
            'SELECT id, nom, email, role, cree_le FROM users WHERE id = ?',
            [$userId]
        )->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user)) {
            $this->session->delete('user_id');
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'nom' => (string) $user['nom'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'cree_le' => (string) $user['cree_le'],
        ];
    }

    public function logout(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);
    }

    /**
     * @return array<int,array{id:int,nom:string,email:string,role:string,cree_le:string}>
     */
    public function allUsers(): array
    {
        $rows = $this->db->runQuery(
            'SELECT id, nom, email, role, cree_le FROM users ORDER BY nom, id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $users = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $users[] = [
                    'id' => (int) $row['id'],
                    'nom' => (string) $row['nom'],
                    'email' => (string) $row['email'],
                    'role' => (string) $row['role'],
                    'cree_le' => (string) $row['cree_le'],
                ];
            }
        }

        return $users;
    }

    public function changeRole(int $targetUserId, string $role, int $currentUserId): void
    {
        $allowedRoles = [self::ROLE_USER, self::ROLE_MANAGER, self::ROLE_ADMIN];
        if (!in_array($role, $allowedRoles, true)) {
            throw new DomainException('Le rôle demandé est invalide.');
        }

        if ($targetUserId === $currentUserId) {
            throw new DomainException('Vous ne pouvez pas modifier votre propre rôle.');
        }

        $target = $this->db->runQuery(
            'SELECT role FROM users WHERE id = ?',
            [$targetUserId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!is_array($target)) {
            throw new DomainException('Ce compte est introuvable.');
        }

        if ($target['role'] === self::ROLE_ADMIN && $role !== self::ROLE_ADMIN) {
            $admins = (int) $this->db->runQuery(
                'SELECT COUNT(*) FROM users WHERE role = ?',
                [self::ROLE_ADMIN]
            )->fetchColumn();
            if ($admins <= 1) {
                throw new DomainException('Le dernier administrateur ne peut pas être rétrogradé.');
            }
        }

        $this->db->runQuery(
            'UPDATE users SET role = ? WHERE id = ?',
            [$role, $targetUserId]
        );
    }

    public function setFlash(string $type, string $message): void
    {
        $this->session->set('flash_message', ['type' => $type, 'message' => $message]);
    }

    /**
     * @return array{type:string,message:string}|null
     */
    public function consumeFlash(): ?array
    {
        $flash = $this->session->get('flash_message');
        $this->session->delete('flash_message');

        if (!is_array($flash) || !isset($flash['type'], $flash['message'])) {
            return null;
        }

        return [
            'type' => (string) $flash['type'],
            'message' => (string) $flash['message'],
        ];
    }
}
