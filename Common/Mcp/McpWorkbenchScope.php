<?php
namespace axenox\GenAI\Common\Mcp;

use exface\Core\CommonLogic\Security\AuthenticationToken\CliEnvAuthToken;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Interfaces\WorkbenchInterface;
use axenox\GenAI\Interfaces\AiConversationInterface;

/**
 * Starts an isolated Workbench authenticated as the current operating-system user.
 * 
 * @author GitHub Copilot
 */
abstract class McpWorkbenchScope
{
    /**
     * Starts and authenticates a fresh MCP operation scope.
     * 
     * @return Workbench
     */
    public static function start() : Workbench
    {
        $workbench = null;
        try {
            $workbench = new Workbench();
            $workbench->start();
            $workbench->getSecurity()->authenticate(new CliEnvAuthToken());
            return $workbench;
        } catch (\Throwable $exception) {
            $exception = McpLogger::logException($exception, $workbench);
            if ($workbench !== null) {
                self::stop($workbench);
            }
            throw $exception;
        }
    }

    /**
     * Shutdown failures must not discard an already completed tool result or corrupt the protocol.
     *
     * The model loader owns a connection outside the data manager. Close it explicitly,
     * even if shutdown fails, so implicit read transactions cannot outlive this scope.
     * 
     * @param WorkbenchInterface $workbench
     * @param AiConversationInterface|null $conversation
     * @return void
     */
    public static function stop(WorkbenchInterface $workbench, ?AiConversationInterface $conversation = null) : void
    {
        try {
            $workbench->stop();
        } catch (\Throwable $error) {
            try {
                if ($conversation !== null) {
                    $conversation->reportOperationalError($error);
                } else {
                    McpLogger::logException($error, $workbench);
                }
            } catch (\Throwable $loggingError) {
                McpLogger::logException($error, $workbench);
                McpLogger::logException($loggingError, $workbench);
            }
            try {
                $workbench->data()?->disconnectAll();
            } catch (\Throwable $disconnectError) {
                McpLogger::logException($disconnectError, $workbench);
            }
        } finally {
            try {
                $connection = $workbench->model()->getModelLoader()?->getDataConnection();
                if ($connection !== null && $connection->isConnected()) {
                    $connection->disconnect();
                }
            } catch (\Throwable $disconnectError) {
                McpLogger::logException($disconnectError, $workbench);
            }
        }
    }
}
