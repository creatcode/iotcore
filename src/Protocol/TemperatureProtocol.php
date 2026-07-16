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

    /**
     * 判断温度协议缓冲区是否已包含完整报文。
     *
     * @param string $buffer 当前接收缓冲区。
     * @param ConnectionInterface $connection 当前客户端连接。
     * @return int 完整帧长度；数据不足或非法连接时返回 0。
     */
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

    /**
     * 将温度协议报文解析为统一的数据结构。
     *
     * @param string $buffer 完整二进制报文。
     * @return array 包含报文类型和数据内容。
     */
    protected static function decodePayload($buffer): array
    {
        $tag = substr($buffer, 0, 4);
        $type = 'report';
        $data = bin2hex($buffer);
        if (static::extraPacketLength($tag) !== null) {
            $type = $tag;
            $data = $buffer;
        }
        return compact('type', 'data');
    }

    /**
     * 校验温度上报报文的累加校验和。
     *
     * @param string $binaryData 待校验的二进制报文。
     * @return int|false 校验通过时返回固定帧长度，否则返回 false。
     */
    public static function validateReportPacket($binaryData)
    {
        $checksum = 0;
        for ($index = 0; $index < 5; $index++) {
            $checksum += ord($binaryData[$index]);
        }
        return (($checksum & 0xFF) === ord($binaryData[5])) ? self::REPORT_PACKET_SIZE : false;
    }
}
