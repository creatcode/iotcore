<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * Workerman 自定义协议基类。
 */
abstract class BaseProtocol
{
    /** @var array */
    protected static $config = [
        'extra_packets' => ['imei' => 10, 'ping' => 4],
        'rtu_crc_check' => false,
    ];

    /**
     * 设置协议配置，不依赖任何框架的配置函数。
     */
    public static function configure(array $config): void
    {
        static::$config = array_replace_recursive(static::$config, $config);
    }

    /**
     * Workerman 拆包入口。
     *
     * 协议标识缺失或为空时关闭当前连接，避免异常进入事件循环。
     */
    final public static function input($buffer, ConnectionInterface $connection)
    {
        $constant = static::class . '::PROTOCOL_NAME';
        if (!defined($constant) || !is_string(constant($constant)) || constant($constant) === '') {
            return static::closeInvalidConnection($connection);
        }

        return static::inputPayload($buffer, $connection);
    }

    /**
     * 具体协议的拆包实现。
     */
    abstract protected static function inputPayload($buffer, ConnectionInterface $connection);

    /**
     * 协议报文解析实现。
     */
    abstract protected static function decodePayload($buffer): array;

    /**
     * 解析完整报文，并统一补充协议标识。
     */
    public static function decode($buffer): array
    {
        $protocol = static::protocolName();
        $result = static::decodePayload($buffer);
        $result['protocol'] = $protocol;

        return $result;
    }

    /**
     * 将十六进制指令转换为二进制报文。
     *
     * @return string|false
     */
    public static function encode($buffer)
    {
        $buffer = (string) $buffer;
        if ($buffer === '') {
            return '';
        }
        if (!ctype_xdigit($buffer)) {
            $buffer = preg_replace('/[^a-fA-F0-9]/', '', $buffer);
            if ($buffer === '') {
                return '';
            }
        }
        if ((strlen($buffer) & 1) !== 0) {
            $buffer = '0' . $buffer;
        }

        return hex2bin($buffer);
    }

    protected static function extraPacketLength(string $tag): ?int
    {
        $extraPackets = static::$config['extra_packets'] ?? [];

        return array_key_exists($tag, $extraPackets) ? (int) $extraPackets[$tag] : null;
    }

    protected static function protocolConfig(string $name, $default = null)
    {
        return array_key_exists($name, static::$config) ? static::$config[$name] : $default;
    }

    protected static function closeInvalidConnection(ConnectionInterface $connection): int
    {
        $connection->close();

        return 0;
    }

    /**
     * 获取协议标识。
     */
    final protected static function protocolName(): string
    {
        return static::PROTOCOL_NAME;
    }
}
