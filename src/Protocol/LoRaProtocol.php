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
        $protocol = static::protocolName();
        return compact('type', 'data', 'protocol');
    }
}
