<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * GC433-RX043 LoRa 无线测温接收协议。
 */
class TemperatureProtocol extends BaseProtocol
{
    const REPORT_PACKET_SIZE = 7;
    const PROTOCOL_NAME = 'temp';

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
            if ($length < self::REPORT_PACKET_SIZE) {
                return 0;
            }
            $frameLength = self::validateReportPacket($buffer);
            if ($frameLength === false) {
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

    public static function validateReportPacket($binaryData)
    {
        $checksum = 0;
        for ($index = 0; $index < 5; $index++) {
            $checksum += ord($binaryData[$index]);
        }
        return (($checksum & 0xFF) === ord($binaryData[5])) ? self::REPORT_PACKET_SIZE : false;
    }
}
