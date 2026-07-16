<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Manager;

/**
 * Redis 连接管理器。
 *
 * 连接由宿主项目提供；读操作可选择重试，写操作和 pipeline 默认不重放。
 */
final class RedisManager
{
    /** @var ConnectionProviderInterface */
    private $provider;

    /** @var int */
    private $pingInterval;

    /** @var int */
    private $lastPingAt = 0;

    /** @var mixed|null */
    private $activeConnection;

    /** @var callable|null */
    private $logger;

    /**
     * 创建 Redis 连接管理器。
     *
     * @param ConnectionProviderInterface $provider 宿主项目提供的连接适配器。
     * @param int $pingInterval 两次探活之间的最小间隔，单位为秒。
     * @param callable|null $logger 可选的异常日志回调。
     */
    public function __construct(ConnectionProviderInterface $provider, int $pingInterval = 15, callable $logger = null)
    {
        $this->provider = $provider;
        $this->pingInterval = $pingInterval;
        $this->logger = $logger;
    }

    /**
     * 在 Redis 客户端上执行回调。
     *
     * @return mixed
     * @throws \Throwable
     */
    public function call(callable $callback, $default = null, bool $swallowException = false, bool $retryOnConnectionException = true)
    {
        try {
            return $callback($this->connection());
        } catch (\Throwable $exception) {
            if (!$this->isConnectionException($exception) || !$retryOnConnectionException) {
                if ($swallowException) {
                    $this->log('Redis 操作失败：' . $exception->getMessage());
                    return $default;
                }
                throw $exception;
            }

            $this->log('Redis 连接异常，准备重连：' . $exception->getMessage());
            $this->discard();
            try {
                return $callback($this->connection(true));
            } catch (\Throwable $retryException) {
                if ($this->isConnectionException($retryException)) {
                    $this->discard();
                }
                $this->log('Redis 重试失败：' . $retryException->getMessage());
                if ($swallowException) {
                    return $default;
                }
                throw $retryException;
            }
        }
    }

    /**
     * 执行可安全降级的写命令；默认不因连接异常重放。
     *
     * @return mixed
     */
    public function safeWrite(string $method, array $arguments = [], $default = null, bool $retryOnConnectionException = false)
    {
        return $this->call(function ($redis) use ($method, $arguments) {
            return call_user_func_array([$redis, $method], $arguments);
        }, $default, true, $retryOnConnectionException);
    }

    /**
     * 执行 Redis pipeline；默认不重试，避免重复写入。
     *
     * @return array
     * @throws \Throwable
     */
    public function pipeline(callable $callback, bool $retryOnConnectionException = false): array
    {
        try {
            return $this->runPipeline($this->connection(), $callback);
        } catch (\Throwable $exception) {
            $this->discard();

            if (!$retryOnConnectionException || !$this->isConnectionException($exception)) {
                throw $exception;
            }

            $this->log('Redis pipeline 连接异常，准备重连：' . $exception->getMessage());
            try {
                return $this->runPipeline($this->connection(true), $callback);
            } catch (\Throwable $retryException) {
                $this->discard();
                $this->log('Redis pipeline 重试失败：' . $retryException->getMessage());
                throw $retryException;
            }
        }
    }

    /**
     * 主动丢弃当前 Redis 连接，并返回新连接。
     *
     * @return mixed
     */
    public function reconnect()
    {
        $this->discard();

        return $this->connection(true);
    }

    /**
     * 获取 Redis 连接，并按设定间隔执行探活。
     *
     * @param bool $reconnect 是否强制获取新连接。
     * @return mixed 宿主项目提供的 Redis 客户端连接。
     * @throws \Throwable 获取连接或探活失败时抛出异常。
     */
    public function connection(bool $reconnect = false)
    {
        $connection = $this->provider->getConnection($reconnect);
        $this->activeConnection = $connection;
        $now = time();
        if ($reconnect || $this->pingInterval <= 0 || $now - $this->lastPingAt >= $this->pingInterval) {
            $this->provider->ping($connection);
            $this->lastPingAt = $now;
        }
        return $connection;
    }

    /**
     * 执行单次 pipeline。
     *
     * @param mixed $redis
     * @return array
     * @throws \Throwable
     */
    private function runPipeline($redis, callable $callback): array
    {
        $redis->multi(\Redis::PIPELINE);
        $callback($redis);
        $result = $redis->exec();
        if ($result === false) {
            throw new \RuntimeException('Redis pipeline exec failed');
        }

        return $result;
    }

    /**
     * 丢弃当前连接，避免复用异常连接或未清理的 pipeline 状态。
     */
    private function discard(): void
    {
        $connection = $this->activeConnection;
        $this->activeConnection = null;
        $this->lastPingAt = 0;

        if ($connection === null) {
            return;
        }

        try {
            $this->provider->disconnect($connection);
        } catch (\Throwable $exception) {
            $this->log('Redis 旧连接释放失败：' . $exception->getMessage());
        }
    }

    /**
     * 判断异常是否由 Redis 连接不可用引起。
     *
     * @param \Throwable $exception 待识别的异常。
     * @return bool 是连接异常时返回 true。
     */
    private function isConnectionException(\Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());
        foreach (['server has gone away', 'lost connection', 'connection lost', 'connection reset', 'connection refused', 'connection is empty', 'connection closed', 'broken pipe', 'send of', 'read error on connection', 'socket', 'went away', 'redis ping failed', 'timed out', 'timeout', 'no route to host', 'network is unreachable', 'php_network_getaddresses', 'resource temporarily unavailable', 'temporary failure in name resolution', 'name or service not known', 'cannot assign requested address'] as $keyword) {
            if (strpos($message, $keyword) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * 将 Redis 连接管理器运行信息交由宿主项目记录。
     *
     * 未配置日志回调时静默忽略，避免日志能力影响连接恢复流程。
     *
     * @param string $message 日志内容。
     */
    private function log(string $message): void
    {
        if ($this->logger !== null) {
            call_user_func($this->logger, $message);
        }
    }
}
