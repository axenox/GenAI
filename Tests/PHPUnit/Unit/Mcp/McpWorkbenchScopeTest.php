<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Mcp;

use axenox\GenAI\Common\Mcp\McpWorkbenchScope;
use exface\Core\CommonLogic\Model\Model;
use exface\Core\CommonLogic\Selectors\ModelLoaderSelector;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Events\Workbench\OnBeforeStopEvent;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\DataSources\SqlDataConnectorInterface;
use exface\Core\Interfaces\Log\LoggerInterface;
use exface\Core\ModelLoaders\MySqlModelLoader;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Covers model-loader cleanup using a real, database-free Workbench and model loader.
 *
 * @author GitHub Copilot
 */
class McpWorkbenchScopeTest extends TestCase
{
    /**
     * Even a partially started scope can own a model connection outside the data manager.
     *
     * @return void
     */
    public function testStopDisconnectsModelLoaderConnection() : void
    {
        $workbench = new Workbench();
        $connection = $this->createMock(SqlDataConnectorInterface::class);
        $connection->method('isConnected')->willReturn(true);
        $connection->expects(self::once())->method('disconnect');
        $loader = new MySqlModelLoader(new ModelLoaderSelector($workbench, MySqlModelLoader::class));
        $loader->setDataConnection($connection);
        $model = new Model($workbench);
        $model->setModelLoader($loader);
        (new ReflectionProperty(Workbench::class, 'mm'))->setValue($workbench, $model);

        McpWorkbenchScope::stop($workbench);
    }

    /**
     * A shutdown listener must not prevent model connection cleanup or escape the MCP boundary.
     *
     * @return void
     */
    public function testShutdownFailureStillDisconnectsModelLoaderConnection() : void
    {
        $workbench = new Workbench();
        $connection = $this->createMock(SqlDataConnectorInterface::class);
        $connection->method('isConnected')->willReturn(true);
        $connection->expects(self::once())->method('disconnect');
        $loader = new MySqlModelLoader(new ModelLoaderSelector($workbench, MySqlModelLoader::class));
        $loader->setDataConnection($connection);
        $model = new Model($workbench);
        $model->setModelLoader($loader);
        (new ReflectionProperty(Workbench::class, 'mm'))->setValue($workbench, $model);
        $error = new RuntimeException('Scope shutdown failed.');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with($error);
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);
        $workbench->eventManager()->addListener(OnBeforeStopEvent::getEventName(), static function () use ($error) : void {
            throw $error;
        });
        $started = new ReflectionProperty(Workbench::class, 'started');
        $started->setValue($workbench, true);

        try {
            McpWorkbenchScope::stop($workbench);
        } finally {
            $started->setValue($workbench, false);
        }
    }
}
