<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * LoRa 网络协议。
 */
class LoRaProtocol extends BaseProtocol
{
    const START_FLAG = 0x6C;
    const END_FLAG = 0x16;
    const SCHEME = 0x11;
    const PROTOCOL_NAME = 'lora';

    /**
     * 判断 LoRa 缓冲区是否包含校验通过的完整帧。
     *
     * @param string $buffer 当前接收缓冲区。
     * @param ConnectionInterface $connection 当前客户端连接。
     * @return int 完整帧长度；数据不足或非法连接时返回 0。
     */
    protected static function inputPayload($buffer, ConnectionInterface $connection)
    {
        $length = strlen($buffer);
        if ($length === 0) {
            return 0;
        }
        if (ord($buffer[0]) !== self::START_FLAG) {
            return self::closeInvalidConnection($connection);
        }
        if ($length < 3) {
            return 0;
        }
        if (ord($buffer[2]) !== self::SCHEME) {
            return self::closeInvalidConnection($connection);
        }
        if ($length < 7) {
            return 0;
        }
        $payloadLength = ord($buffer[1]);
        if ($payloadLength < 2 || $payloadLength > 250) {
            return self::closeInvalidConnection($connection);
        }
        $frameLength = 5 + $payloadLength;
        if ($length < $frameLength) {
            return 0;
        }
        if (ord($buffer[$frameLength - 1]) !== self::END_FLAG) {
            return self::closeInvalidConnection($connection);
        }
        $checksum = 0;
        for ($index = 0; $index < $frameLength - 2; $index++) {
            $checksum += ord($buffer[$index]);
        }
        if (($checksum & 0xFF) !== ord($buffer[$frameLength - 2])) {
            return self::closeInvalidConnection($connection);
        }
        return $frameLength;
    }

    /**
     * 解析 LoRa 报文并识别上报、设备标识和心跳类型。
     *
     * @param string $buffer 完整二进制报文。
     * @return array 包含报文类型和十六进制数据。
     */
    protected static function decodePayload($buffer): array
    {
        $type = 'report';
        $command = substr($buffer, 3, 2);
        if ($command === "\x04\x01") {
            $type = 'imei';
        } elseif ($command === "\x04\x02") {
            $type = 'ping';
        }
        $data = bin2hex($buffer);
        return compact('type', 'data');
    }
}
