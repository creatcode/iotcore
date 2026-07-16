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

    /**
     * 判断 Modbus TCP 缓冲区是否已包含完整报文。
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

    /**
     * 将 Modbus TCP 报文解析为统一的数据结构。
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
     * 根据 MBAP 长度字段计算 Modbus TCP 完整帧长度。
     *
     * @param string $binaryData 至少包含完整 MBAP 头部的报文。
     * @return int 合法帧长度；协议标识或长度非法时返回 -1。
     */
    public static function getFrameLength($binaryData)
    {
        if ($binaryData[2] !== "\x00" || $binaryData[3] !== "\x00") {
            return -1;
        }
        $length = (ord($binaryData[4]) << 8) | ord($binaryData[5]);
        return $length < 2 || $length > 254 ? -1 : 6 + $length;
    }
}
