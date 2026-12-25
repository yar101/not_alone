<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private static bool $testDatabaseEnsured = false;

    public function createApplication()
    {
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';

        putenv('DB_DATABASE=not_alone_test');
        $_ENV['DB_DATABASE'] = 'not_alone_test';
        $_SERVER['DB_DATABASE'] = 'not_alone_test';

        putenv('SESSION_DRIVER=array');
        $_ENV['SESSION_DRIVER'] = 'array';
        $_SERVER['SESSION_DRIVER'] = 'array';

        putenv('QUEUE_CONNECTION=sync');
        $_ENV['QUEUE_CONNECTION'] = 'sync';
        $_SERVER['QUEUE_CONNECTION'] = 'sync';

        putenv('CACHE_STORE=array');
        $_ENV['CACHE_STORE'] = 'array';
        $_SERVER['CACHE_STORE'] = 'array';

        putenv('REDIS_DB=15');
        $_ENV['REDIS_DB'] = '15';
        $_SERVER['REDIS_DB'] = '15';

        putenv('REDIS_CACHE_DB=15');
        $_ENV['REDIS_CACHE_DB'] = '15';
        $_SERVER['REDIS_CACHE_DB'] = '15';

        putenv('REDIS_PREFIX=test_');
        $_ENV['REDIS_PREFIX'] = 'test_';
        $_SERVER['REDIS_PREFIX'] = 'test_';

        putenv('FILESYSTEM_DISK=local');
        $_ENV['FILESYSTEM_DISK'] = 'local';
        $_SERVER['FILESYSTEM_DISK'] = 'local';

        putenv('BROADCAST_CONNECTION=null');
        $_ENV['BROADCAST_CONNECTION'] = 'null';
        $_SERVER['BROADCAST_CONNECTION'] = 'null';

        putenv('MAIL_MAILER=array');
        $_ENV['MAIL_MAILER'] = 'array';
        $_SERVER['MAIL_MAILER'] = 'array';

        $app = parent::createApplication();

        $app['config']->set('database.connections.pgsql.database', 'not_alone_test');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.redis.default.database', 15);
        $app['config']->set('database.redis.cache.database', 15);
        $app['config']->set('database.redis.options.prefix', 'test_');
        $app['config']->set('filesystems.default', 'local');
        $app['config']->set('broadcasting.default', 'null');
        $app['config']->set('mail.default', 'array');

        $this->ensureTestDatabaseExists($app['config']->get('database'));

        return $app;
    }

    /**
     * Automatically create the isolated PostgreSQL test database once per process
     * so tests work out-of-the-box on fresh dev volumes and CI/CD runners.
     */
    private function ensureTestDatabaseExists(array $databaseConfig): void
    {
        if (self::$testDatabaseEnsured || ($databaseConfig['default'] ?? null) !== 'pgsql') {
            return;
        }

        self::$testDatabaseEnsured = true;

        $pgsql = $databaseConfig['connections']['pgsql'] ?? [];
        $targetDb = (string) ($pgsql['database'] ?? '');
        if ($targetDb !== 'not_alone_test') {
            return;
        }

        $host = $pgsql['host'] ?? '127.0.0.1';
        $port = $pgsql['port'] ?? '5432';
        $username = $pgsql['username'] ?? 'postgres';
        $password = $pgsql['password'] ?? '';

        try {
            $pdo = new \PDO(
                "pgsql:host={$host};port={$port};dbname=postgres",
                $username,
                $password,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 3]
            );

            $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
            $stmt->execute([$targetDb]);

            if (! $stmt->fetchColumn()) {
                $pdo->exec('CREATE DATABASE "'.$targetDb.'"');
            }
        } catch (\Throwable) {
            // Let Laravel/PHPUnit surface connection or permission errors if the DB is genuinely unavailable.
        }
    }

    protected function settlePaymentIntent(\App\Models\PaymentIntent $intent, string $method = 'sbp'): void
    {
        $payload = [
            'event_id' => 'evt_'.$intent->gateway_operation_id.'_'.\Illuminate\Support\Str::random(6),
            'event' => 'payment.succeeded',
            'idempotency_key' => 'idem_'.$intent->gateway_operation_id,
            'data' => [
                'operation_id' => $intent->gateway_operation_id,
                'amount' => (float) $intent->amount,
                'payment_method' => $method,
                'safe_deal_id' => 'sd_'.$intent->gateway_operation_id,
            ],
        ];

        app(\App\Services\Payments\PaymentWebhookService::class)->handleWebhook(
            $payload,
            json_encode($payload),
            'test-signature',
            (string) now()->timestamp
        );
    }

    protected function payOrderViaWebhook(
        \App\Models\Order $order,
        \App\Models\User $customer,
        bool $feeCoveredPlatform = false,
        bool $feeCoveredWithdrawal = false,
        string $method = 'sbp'
    ): \App\Models\Order {
        $res = app(\App\Services\OrderService::class)->pay(
            $order,
            $customer,
            $feeCoveredPlatform,
            $feeCoveredWithdrawal
        );

        if (! empty($res['payment_intent_id'])) {
            $intent = \App\Models\PaymentIntent::findOrFail($res['payment_intent_id']);
            $this->settlePaymentIntent($intent, $method);
        }

        return $order->fresh();
    }
}
