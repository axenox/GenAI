<?php
namespace axenox\GenAI\Tests\PHPUnit\Integration\Mcp;

use axenox\GenAI\Common\Mcp\McpWorkbenchScope;
use exface\Core\DataConnectors\AbstractSqlConnector;
use exface\Core\DataConnectors\MySqlConnector;
use PHPUnit\Framework\TestCase;

/**
 * Requires an installed model database and an authorized CLI user, but performs no DDL.
 *
 * @author GitHub Copilot
 */
class McpWorkbenchScopeConnectionTest extends TestCase
{
    /**
     * Keeps the Workbench and native handle alive to detect connections retained until process exit.
     *
     * @return void
     */
    public function testStopClosesNativeModelConnectionBeforeReturning() : void
    {
        $originalErrorHandler = set_error_handler(static fn() => false);
        restore_error_handler();
        $originalExceptionHandler = set_exception_handler(static function (\Throwable $error) : void {});
        restore_exception_handler();
        $workbench = null;
        try {
            $workbench = McpWorkbenchScope::start();
            $connection = $workbench->model()->getModelLoader()->getDataConnection();
            self::assertInstanceOf(AbstractSqlConnector::class, $connection);
            self::assertTrue($connection->isConnected());
            $nativeConnection = $connection->getCurrentConnection();
            self::assertNotNull($nativeConnection);

            McpWorkbenchScope::stop($workbench);

            self::assertFalse($connection->isConnected());
            self::assertNull($connection->getCurrentConnection());
            if ($connection instanceof MySqlConnector) {
                $this->expectException(\Error::class);
                $this->expectExceptionMessage('mysqli object is already closed');
                $nativeConnection->ping();
            }
        } finally {
            if ($workbench !== null && $workbench->isStarted()) {
                McpWorkbenchScope::stop($workbench);
            }
            for ($attempt = 0; $attempt < 16; $attempt++) {
                $current = set_error_handler(static fn() => false);
                restore_error_handler();
                if ($current === $originalErrorHandler) {
                    break;
                }
                restore_error_handler();
            }
            for ($attempt = 0; $attempt < 16; $attempt++) {
                $current = set_exception_handler(static function (\Throwable $error) : void {});
                restore_exception_handler();
                if ($current === $originalExceptionHandler) {
                    break;
                }
                restore_exception_handler();
            }
        }
    }
}
