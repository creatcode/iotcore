<?php

declare(strict_types=1);

namespace CreatCode\IotCore\Manager;

/**
 * 宿主项目的连接适配器。
 *
 * ThinkPHP、Laravel、Webman 或原生 Workerman 项目各自实现此接口，
 * 核心包不直接依赖任何框架的 Facade、容器或配置系统。
 */
interface ConnectionProviderInterface
{
    /**
     * 获取连接实例；$reconnect 为 true 时必须创建或取得新连接。
     *
     * @return mixed
     */
    public function getConnection(bool $reconnect = false);

    /**
     * 检测连接是否可用。
     *
     * @param mixed $connection
     */
    public function ping($connection): void;

    /**
     * 断开或释放指定连接。
     *
     * @param mixed $connection
     */
    public function disconnect($connection): void;
}
