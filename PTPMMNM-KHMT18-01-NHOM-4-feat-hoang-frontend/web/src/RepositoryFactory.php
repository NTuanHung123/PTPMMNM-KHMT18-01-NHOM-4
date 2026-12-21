<?php
declare(strict_types=1);

namespace App;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/RuleRepositoryInterface.php';
require_once __DIR__ . '/MysqlRuleRepository.php';
require_once __DIR__ . '/JsonRuleRepository.php';

class RepositoryFactory
{
    /**
     * Ưu tiên kết nối MySQL theo cấu hình.
     * Nếu máy chưa bật MySQL (và không ép DB_STRICT=1), tự động dùng JsonRuleRepository
     * để hệ thống Web/API/Admin vẫn chạy đầy đủ dữ liệu mẫu và lưu thay đổi cục bộ.
     */
    public static function create(array $config): RuleRepositoryInterface
    {
        $driver = strtolower((string) ($config['db']['driver'] ?? 'auto'));
        $jsonPath = $config['db']['json_fallback_path'] ?? (__DIR__ . '/../storage/local_db.json');

        if ($driver === 'json') {
            return new JsonRuleRepository($jsonPath);
        }

        $host = (string) ($config['db']['host'] ?? '127.0.0.1');
        $port = (int) ($config['db']['port'] ?? 3306);
        $probe = @fsockopen($host, $port, $errno, $errstr, 0.15);
        if ($probe === false) {
            if ($driver === 'mysql' || !empty($config['db']['strict'])) {
                throw new \RuntimeException("MySQL unreachable at {$host}:{$port} ({$errstr})");
            }
            return new JsonRuleRepository($jsonPath);
        }
        fclose($probe);

        try {
            $pdo = Database::getConnection($config['db']);
            return new MysqlRuleRepository($pdo);
        } catch (\Throwable $e) {
            if ($driver === 'mysql' || !empty($config['db']['strict'])) {
                throw $e;
            }
            return new JsonRuleRepository($jsonPath);
        }
    }
}
