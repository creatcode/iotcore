# creatcode/iotcore

面向 Workerman TCP 服务的轻量 Composer 包，仅包含两项能力：

- 数据库与 Redis 的连接探活、断线重连和安全重试；
- Workerman 自定义协议：Modbus TCP、Modbus RTU、LoRa、温度协议。

本包不依赖 ThinkPHP、Laravel、Webman 等框架。数据库与 Redis 连接由宿主项目通过 `ConnectionProviderInterface` 注入。

## 安装

```bash
composer require creatcode/iotcore
```

## 数据库与 Redis 适配

在宿主项目实现 `ConnectionProviderInterface`。其中 `getConnection()` 返回框架的数据库连接或原生 Redis 客户端；`ping()` 和 `disconnect()` 使用该框架自身的连接管理方式实现。

```php
use CreatCode\IotCore\Manager\ConnectionProviderInterface;
use CreatCode\IotCore\Manager\DbManager;

final class ThinkDbProvider implements ConnectionProviderInterface
{
    public function getConnection(bool $reconnect = false)
    {
        if ($reconnect) {
            \think\facade\Db::disconnect();
        }

        return \think\facade\Db::connect();
    }

    public function ping($connection): void
    {
        $connection->query('SELECT 1');
    }

    public function disconnect($connection): void
    {
        \think\facade\Db::disconnect();
    }
}

$db = new DbManager(new ThinkDbProvider());
$rows = $db->call(function ($connection) {
    return $connection->name('device')->select();
});
```

`RedisManager::safeWrite()` 和 `RedisManager::pipeline()` 默认不重试写操作，防止连接中断后出现重复写入。只有确认命令幂等时，才应传入 `true` 开启重试。

## Workerman 协议

```php
use CreatCode\IotCore\Protocol\LoRaProtocol;

LoRaProtocol::configure([
    'extra_packets' => [
        'imei' => 19,
        'ping' => 4,
    ],
    'rtu_crc_check' => false,
]);

return [
    'protocol' => LoRaProtocol::class,
];
```

可用协议类：`ModbusTcpProtocol`、`ModbusRtuProtocol`、`LoRaProtocol`、`TemperatureProtocol`。

## 验证

### 新增协议

每个协议必须自行定义非空的 `PROTOCOL_NAME` 常量，并实现 `inputPayload()` 和 `decodePayload()`。请不要实现 `input()`：它由 `BaseProtocol` 锁定并统一处理拆包入口。协议类会在首次使用时校验 `PROTOCOL_NAME` 是否由子类自行定义，校验结果会在当前常驻进程中缓存。

```php
class CustomProtocol extends \CreatCode\IotCore\Protocol\BaseProtocol
{
    const PROTOCOL_NAME = 'custom';

    protected static function inputPayload($buffer, \Workerman\Connection\ConnectionInterface $connection)
    {
        // 返回完整帧长度；0 表示继续等待数据。
    }

    protected static function decodePayload($buffer): array
    {
        return [
            'type' => 'report',
            'data' => bin2hex($buffer),
            'protocol' => static::protocolName(),
        ];
    }
}
```

```bash
composer test
composer validate --strict --no-check-publish
```
