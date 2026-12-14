<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\AuthService;
use App\Utils\CsrfService;
use DomainException;
use flight\database\SimplePdo;
use flight\Session;
use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $sessionPath;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    protected function setUp(): void
    {
        $id = uniqid('', true);
        $this->dbPath = sys_get_temp_dir() . '/esakafo_auth_' . $id . '.sqlite';
        $this->sessionPath = sys_get_temp_dir() . '/esakafo_sessions_' . $id;
        $this->db = new SimplePdo('sqlite:' . $this->dbPath);
        $this->db->exec(
            "CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'utilisateur',
                failed_attempts INTEGER NOT NULL DEFAULT 0,
                locked_until TEXT,
                cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $this->session = new Session([
            'test_mode' => true,
            'save_path' => $this->sessionPath,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
        foreach (glob($this->sessionPath . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->sessionPath)) {
            rmdir($this->sessionPath);
        }
    }

    public function testRegistrationHashesPasswordsAndAssignsLeastPrivilegeRole(): void
    {
        $auth = new AuthService($this->db, $this->session);

        self::assertTrue($auth->register('Mialy Andria', 'mialy@example.test', 'une phrase secrète longue'));
        $user = $this->db->runQuery(
            'SELECT password_hash, role FROM users WHERE email = ?',
            ['mialy@example.test']
        )->fetch(\PDO::FETCH_ASSOC);

        self::assertIsArray($user);
        self::assertNotSame('une phrase secrète longue', $user['password_hash']);
        self::assertTrue(password_verify('une phrase secrète longue', $user['password_hash']));
        self::assertSame(AuthService::ROLE_USER, $user['role']);
        self::assertFalse($auth->register('Autre nom', 'mialy@example.test', 'autre mot de passe'));
    }

    public function testAuthenticationRotatesSessionAndNeverExposesPasswordHash(): void
    {
        $auth = new AuthService($this->db, $this->session);
        $auth->register('Mialy Andria', 'mialy@example.test', 'une phrase secrète longue');
        $oldSessionId = $this->session->id();

        self::assertFalse($auth->authenticate('mialy@example.test', 'incorrect'));
        self::assertTrue($auth->authenticate('mialy@example.test', 'une phrase secrète longue'));
        self::assertNotSame($oldSessionId, $this->session->id());

        $user = $auth->currentUser();
        self::assertIsArray($user);
        self::assertArrayNotHasKey('password_hash', $user);
        self::assertSame('mialy@example.test', $user['email']);
    }

    public function testRepeatedInvalidPasswordsTemporarilyLockTheAccount(): void
    {
        $auth = new AuthService($this->db, $this->session);
        $auth->register('Mialy Andria', 'mialy@example.test', 'une phrase secrète longue');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertFalse($auth->authenticate('mialy@example.test', 'incorrect'));
        }

        self::assertFalse($auth->authenticate('mialy@example.test', 'une phrase secrète longue'));
        $lockedUntil = $this->db->runQuery(
            'SELECT locked_until FROM users WHERE email = ?',
            ['mialy@example.test']
        )->fetchColumn();
        self::assertNotNull($lockedUntil);
    }

    public function testRoleChangesAreRestrictedAndKeepOneAdministrator(): void
    {
        $auth = new AuthService($this->db, $this->session);
        $auth->register('Admin Un', 'admin1@example.test', 'phrase secrète numéro un');
        $auth->register('Admin Deux', 'admin2@example.test', 'phrase secrète numéro deux');
        $this->db->runQuery('UPDATE users SET role = ? WHERE id = ?', [AuthService::ROLE_ADMIN, 1]);

        try {
            $auth->changeRole(1, AuthService::ROLE_USER, 2);
            self::fail('The last administrator must not be demoted.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('dernier administrateur', $exception->getMessage());
        }

        $auth->changeRole(2, AuthService::ROLE_ADMIN, 1);
        $auth->changeRole(1, AuthService::ROLE_USER, 2);
        self::assertSame(1, (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM users WHERE role = ?',
            [AuthService::ROLE_ADMIN]
        )->fetchColumn());
    }

    public function testProfileUpdatesRequireCurrentPasswordAndCannotChangeRole(): void
    {
        $auth = new AuthService($this->db, $this->session);
        $auth->register('Mialy Andria', 'mialy@example.test', 'une phrase secrète longue');
        $this->db->runQuery('UPDATE users SET role = ? WHERE id = 1', [AuthService::ROLE_MANAGER]);

        self::assertFalse($auth->passwordMatches(1, 'incorrect'));
        $auth->updateProfile(1, 'Mialy R.', 'mialy-new@example.test', 'une phrase secrète longue');
        $account = $this->db->runQuery(
            'SELECT nom, email, role FROM users WHERE id = 1'
        )->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Mialy R.', $account['nom']);
        self::assertSame('mialy-new@example.test', $account['email']);
        self::assertSame(AuthService::ROLE_MANAGER, $account['role']);

        $auth->changePassword(1, 'une phrase secrète longue', 'un nouveau secret solide');
        self::assertTrue($auth->passwordMatches(1, 'un nouveau secret solide'));
    }

    public function testCsrfTokensAreRandomAndRejectMismatches(): void
    {
        $csrf = new CsrfService($this->session);
        $token = $csrf->token();

        self::assertSame(64, strlen($token));
        self::assertTrue($csrf->isValid($token));
        self::assertFalse($csrf->isValid('not-the-token'));
        self::assertNotSame($token, $csrf->rotate());
    }
}
