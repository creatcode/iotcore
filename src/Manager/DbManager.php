<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Manager;

/**
 * 数据库连接管理器。
 *
 * 仅管理探活和连接异常后的单次重试，查询构造器与 ORM 仍由宿主框架负责。
 */
final class DbManager
{
    /** @var ConnectionProviderInterface */
    private $provider;

    /** @var int */
    private $pingInterval;

    /** @var int */
    private $lastPingAt = 0;

    /** @var mixed|null */
    private $activeConnection;

    /** @var bool */
    private $forceReconnect = false;

    /** @var callable|null */
    private $logger;

    /**
     * 创建数据库连接管理器。
     *
     * @param ConnectionProviderInterface $provider 宿主项目提供的连接适配器。
     * @param int $pingInterval 两次探活之间的最小间隔，单位为秒。
     * @param callable|null $logger 可选的异常日志回调。
     */
    public function __construct(ConnectionProviderInterface $provider, int $pingInterval = 30, callable $logger = null)
    {
        $this->provider = $provider;
        $this->pingInterval = $pingInterval;
        $this->logger = $logger;
    }

    /**
     * 在有效连接上执行数据库操作；连接异常时仅重试一次。
     *
     * @return mixed
     * @throws \Throwable
     */
    public function call(callable $callback)
    {
        try {
            return $callback($this->connection());
        } catch (\Throwable $exception) {
            if (!$this->isConnectionException($exception)) {
                throw $exception;
            }

            $this->log('数据库连接异常，准备重连：' . $exception->getMessage());
            $this->discard();

            try {
                return $callback($this->connection(true));
            } catch (\Throwable $retryException) {
                if ($this->isConnectionException($retryException)) {
                    $this->discard();
                }
                $this->log('数据库重试失败：' . $retryException->getMessage());
                throw $retryException;
            }
        }
    }

    /**
     * 主动丢弃当前连接；适合常驻进程收到连接故障信号时调用。
     */
    public function reconnect(): void
    {
        $this->discard();
        $this->forceReconnect = true;
    }

    /**
     * 获取并按间隔探活数据库连接。
     *
     * @return mixed
     */
    private function connection(bool $reconnect = false)
    {
        $reconnect = $reconnect || $this->forceReconnect;
        $this->forceReconnect = false;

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
     * 丢弃当前连接，避免常驻进程复用失效连接。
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
            $this->log('数据库旧连接释放失败：' . $exception->getMessage());
        }
    }

    /**
     * 判断异常是否由数据库连接不可用引起。
     *
     * @param \Throwable $exception 待识别的异常。
     * @return bool 是连接异常时返回 true。
     */
    private function isConnectionException(\Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());
        foreach (['server has gone away', 'mysql server has gone away', 'lost connection', 'connection lost', 'connection reset', 'connection refused', 'broken pipe', 'server closed the connection unexpectedly', 'is dead or not enabled', 'error while sending', 'communication link failure', 'packet sequence number wrong', 'php_network_getaddresses', 'sqlstate[hy000] [2002]', 'sqlstate[hy000] [2006]', 'sqlstate[hy000] [2013]', 'timed out', 'no route to host', 'network is unreachable'] as $keyword) {
            if (strpos($message, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * 将连接管理器运行信息交由宿主项目记录。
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
