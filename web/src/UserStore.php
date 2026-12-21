<?php
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/Database.php';

use PDO;
use RuntimeException;

/** Stores user accounts in MySQL when available, with a private local JSON fallback. */
class UserStore
{
    private ?PDO $pdo = null;
    private string $jsonPath;

    public function __construct(private array $config)
    {
        $this->jsonPath = (string) ($config['auth']['users_path'] ?? dirname(__DIR__, 2) . '/storage/users.json');
        $driver = strtolower((string) ($config['db']['driver'] ?? 'auto'));

        if ($driver !== 'json') {
            try {
                $this->pdo = Database::getConnection($config['db']);
            } catch (\Throwable $error) {
                if ($driver === 'mysql' || !empty($config['db']['strict'])) {
                    throw $error;
                }
            }
        }
    }

    public function ensureDefaultAdmin(): void
    {
        if ($this->hasAdmin()) {
            return;
        }

        $email = strtolower(trim((string) ($this->config['admin']['email'] ?? 'admin@dainam.edu.vn')));
        $name = trim((string) ($this->config['admin']['name'] ?? 'Quản trị viên'));
        $password = (string) ($this->config['admin']['password'] ?? 'admin123');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || $this->findByEmail($email) !== null) {
            return;
        }

        $this->createAccount($name, $email, $password, 'admin');
    }

    public function register(string $name, string $email, string $password): array
    {
        $email = strtolower(trim($email));
        if ($this->findByEmail($email) !== null) {
            throw new RuntimeException('EMAIL_EXISTS');
        }
        return $this->createAccount(trim($name), $email, $password, 'user');
    }

    public function authenticate(string $email, string $password): ?array
    {
        $user = $this->findByEmail(strtolower(trim($email)));
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }
        return $this->publicUser($user);
    }

    public function findById(int $id): ?array
    {
        if ($this->pdo instanceof PDO) {
            $statement = $this->pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
            $statement->execute(['id' => $id]);
            $row = $statement->fetch();
            return is_array($row) ? $this->publicUser($row) : null;
        }

        return $this->withJson(false, function (array $state) use ($id): ?array {
            foreach ($state['users'] as $row) {
                if ((int) ($row['id'] ?? 0) === $id && (int) ($row['is_active'] ?? 1) === 1) {
                    return $this->publicUser($row);
                }
            }
            return null;
        });
    }

    private function hasAdmin(): bool
    {
        if ($this->pdo instanceof PDO) {
            return (bool) $this->pdo->query("SELECT 1 FROM users WHERE role = 'admin' AND is_active = 1 LIMIT 1")->fetchColumn();
        }

        return $this->withJson(false, static function (array $state): bool {
            foreach ($state['users'] as $row) {
                if (($row['role'] ?? '') === 'admin' && (int) ($row['is_active'] ?? 1) === 1) {
                    return true;
                }
            }
            return false;
        });
    }

    private function findByEmail(string $email): ?array
    {
        if ($this->pdo instanceof PDO) {
            $statement = $this->pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = :email AND is_active = 1 LIMIT 1');
            $statement->execute(['email' => $email]);
            $row = $statement->fetch();
            return is_array($row) ? $row : null;
        }

        return $this->withJson(false, static function (array $state) use ($email): ?array {
            foreach ($state['users'] as $row) {
                if (strtolower((string) ($row['email'] ?? '')) === $email && (int) ($row['is_active'] ?? 1) === 1) {
                    return $row;
                }
            }
            return null;
        });
    }

    private function createAccount(string $name, string $email, string $password, string $role): array
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new RuntimeException('PASSWORD_HASH_FAILED');
        }

        if ($this->pdo instanceof PDO) {
            $statement = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active) VALUES (:name, :email, :password_hash, :role, 1)'
            );
            try {
                $statement->execute(['name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => $role]);
            } catch (\PDOException $error) {
                if ((string) $error->getCode() === '23000') {
                    throw new RuntimeException('EMAIL_EXISTS');
                }
                throw $error;
            }
            return ['id' => (int) $this->pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => $role];
        }

        return $this->withJson(true, static function (array &$state) use ($name, $email, $hash, $role): array {
            foreach ($state['users'] as $row) {
                if (strtolower((string) ($row['email'] ?? '')) === $email) {
                    throw new RuntimeException('EMAIL_EXISTS');
                }
            }
            $id = 1;
            foreach ($state['users'] as $row) {
                $id = max($id, (int) ($row['id'] ?? 0) + 1);
            }
            $account = [
                'id' => $id,
                'name' => $name,
                'email' => $email,
                'password_hash' => $hash,
                'role' => $role,
                'is_active' => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $state['users'][] = $account;
            return ['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role];
        });
    }

    private function publicUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
        ];
    }

    /** @param callable(array|array&): mixed $callback */
    private function withJson(bool $write, callable $callback): mixed
    {
        $directory = dirname($this->jsonPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('ACCOUNT_STORAGE_UNAVAILABLE');
        }
        $handle = fopen($this->jsonPath, 'c+');
        if ($handle === false) {
            throw new RuntimeException('ACCOUNT_STORAGE_UNAVAILABLE');
        }

        try {
            if (!flock($handle, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException('ACCOUNT_STORAGE_UNAVAILABLE');
            }
            rewind($handle);
            $raw = stream_get_contents($handle);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($state) || !isset($state['users']) || !is_array($state['users'])) {
                $state = ['users' => []];
            }
            $result = $callback($state);
            if ($write) {
                rewind($handle);
                ftruncate($handle, 0);
                fwrite($handle, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                fflush($handle);
                @chmod($this->jsonPath, 0600);
            }
            flock($handle, LOCK_UN);
            return $result;
        } finally {
            fclose($handle);
        }
    }
}
