<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Protocol;

use Workerman\Connection\ConnectionInterface;

/**
 * Modbus RTU 协议。
 */
class ModbusRtuProtocol extends BaseProtocol
{
    const READ_COILS = 1;
    const READ_INPUT_DISCRETES = 2;
    const READ_HOLDING_REGISTERS = 3;
    const READ_INPUT_REGISTERS = 4;
    const WRITE_SINGLE_COIL = 5;
    const WRITE_SINGLE_REGISTER = 6;
    const WRITE_MULTIPLE_COILS = 15;
    const WRITE_MULTIPLE_REGISTERS = 16;
    const MASK_WRITE_REGISTER = 22;
    const READ_WRITE_MULTIPLE_REGISTERS = 23;
    const EXCEPTION_BITMASK = 128;
    const PROTOCOL_NAME = 'mrtu';

    /** @var array|null */
    private static $crcTable;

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
            if ($length < 5) {
                return 0;
            }
            $frameLength = self::getFrameLength($buffer);
            if ($frameLength === -1) {
                return self::closeInvalidConnection($connection);
            }
        }
        if ($length < $frameLength) {
            return 0;
        }
        if ($extraLength === null && self::shouldCheckCrc() && !self::checkCrc($buffer, $frameLength)) {
            return self::closeInvalidConnection($connection);
        }
        return $frameLength;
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
        $functionCode = ord($binaryData[1]);
        if ($functionCode & self::EXCEPTION_BITMASK) {
            return 5;
        }
        switch ($functionCode) {
            case self::READ_COILS:
            case self::READ_INPUT_DISCRETES:
                $count = ord($binaryData[2]);
                return $count >= 1 && $count <= 250 ? 5 + $count : -1;
            case self::READ_HOLDING_REGISTERS:
            case self::READ_INPUT_REGISTERS:
            case self::READ_WRITE_MULTIPLE_REGISTERS:
                $count = ord($binaryData[2]);
                return $count >= 2 && $count <= 250 && ($count & 1) === 0 ? 5 + $count : -1;
            case self::WRITE_SINGLE_COIL:
            case self::WRITE_SINGLE_REGISTER:
            case self::WRITE_MULTIPLE_COILS:
            case self::WRITE_MULTIPLE_REGISTERS:
                return 8;
            case self::MASK_WRITE_REGISTER:
                return 10;
            default:
                return -1;
        }
    }

    public static function crc16Modbus(string $data, int $length = null)
    {
        self::initCrcTable();
        $crc = 0xFFFF;
        $length = $length === null ? strlen($data) : $length;
        for ($index = 0; $index < $length; $index++) {
            $crc = ($crc >> 8) ^ self::$crcTable[($crc ^ ord($data[$index])) & 0xFF];
        }
        return $crc;
    }

    private static function shouldCheckCrc(): bool
    {
        $value = static::protocolConfig('rtu_crc_check', false);
        if (is_bool($value)) {
            return $value;
        }
        return !in_array(strtolower(trim((string) $value)), ['', '0', 'false', 'off', 'no', 'close'], true);
    }

    private static function checkCrc(string $buffer, int $frameLength): bool
    {
        $crc = self::crc16Modbus(substr($buffer, 0, $frameLength - 2));
        $received = ord($buffer[$frameLength - 2]) | (ord($buffer[$frameLength - 1]) << 8);
        return $crc === $received;
    }

    private static function initCrcTable(): void
    {
        if (self::$crcTable !== null) {
            return;
        }
        self::$crcTable = [];
        for ($index = 0; $index < 256; $index++) {
            $crc = $index;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 1) ? (($crc >> 1) ^ 0xA001) : ($crc >> 1);
            }
            self::$crcTable[$index] = $crc;
        }
    }
}
