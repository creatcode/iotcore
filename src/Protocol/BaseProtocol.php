<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * Workerman 自定义协议基类。
 */
abstract class BaseProtocol
{
    /** @var array<string, bool> */
    private static $validatedProtocolClasses = [];

    /** @var array */
    protected static $config = [
        'extra_packets' => ['imei' => 19, 'ping' => 4],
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
     * 该入口由基类统一接管，确保每个协议在处理首个报文前都已定义标识。
     */
    final public static function input($buffer, ConnectionInterface $connection)
    {
        static::assertProtocolDefinition();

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
     * 解析完整报文。
     */
    public static function decode($buffer): array
    {
        static::assertProtocolDefinition();

        return static::decodePayload($buffer);
    }

    /**
     * 将十六进制指令转换为二进制报文。
     *
     * @return string|false
     */
    public static function encode($buffer)
    {
        static::assertProtocolDefinition();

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
        static::assertProtocolDefinition();

        return constant(static::class . '::PROTOCOL_NAME');
    }

    /**
     * 校验协议类自行定义了非空 PROTOCOL_NAME 常量。
     */
    final protected static function assertProtocolDefinition(): void
    {
        $class = static::class;
        if (isset(self::$validatedProtocolClasses[$class])) {
            return;
        }

        $reflection = new \ReflectionClass($class);
        $constant = $reflection->getReflectionConstant('PROTOCOL_NAME');

        if (
            $constant === false ||
            $constant->getDeclaringClass()->getName() !== $class
        ) {
            throw new \LogicException('子协议必须自行定义非空的 PROTOCOL_NAME 常量。');
        }

        $value = $constant->getValue();
        if (!is_string($value) || $value === '') {
            throw new \LogicException('子协议必须自行定义非空的 PROTOCOL_NAME 常量。');
        }

        self::$validatedProtocolClasses[$class] = true;
    }
}
