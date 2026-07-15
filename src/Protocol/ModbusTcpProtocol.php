<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * Modbus TCP 协议。
 */
class ModbusTcpProtocol extends BaseProtocol
{
    const PROTOCOL_NAME = 'mtcp';

    protected static function inputPayload($buffer, ConnectionInterface $connection)
    {
        $length = strlen($buffer);
        if ($length < 4) {
            return 0;
        }
        $tag = substr($buffer, 0, 4);
        $extraLength = static::extraPacketLength($tag);
        if ($extraLength !== null) {
            $frameLength = $extraLength;
        } else {
            if ($length < 6) {
                return 0;
            }
            $frameLength = self::getFrameLength($buffer);
            if ($frameLength === -1) {
                return self::closeInvalidConnection($connection);
            }
        }
        return $length < $frameLength ? 0 : $frameLength;
    }

    protected static function decodePayload($buffer): array
    {
        $tag = substr($buffer, 0, 4);
        $type = 'report';
        $data = bin2hex($buffer);
        if (static::extraPacketLength($tag) !== null) {
            $type = $tag;
            $data = $buffer;
        }
        $protocol = static::protocolName();
        return compact('type', 'data', 'protocol');
    }

    public static function getFrameLength($binaryData)
    {
        if ($binaryData[2] !== "\x00" || $binaryData[3] !== "\x00") {
            return -1;
        }
        $length = (ord($binaryData[4]) << 8) | ord($binaryData[5]);
        return $length < 2 || $length > 254 ? -1 : 6 + $length;
    }
}
