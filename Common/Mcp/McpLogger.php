<?php
namespace axenox\GenAI\Common\Mcp;

use exface\Core\CommonLogic\Workbench;
use exface\Core\DataTypes\LogLevelDataType;
use exface\Core\Exceptions\InternalError;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\Exceptions\ExceptionInterface;
use exface\Core\Interfaces\Log\LoggerInterface;
use exface\Core\Interfaces\WorkbenchInterface;
use Psr\Log\AbstractLogger;
use axenox\GenAI\Interfaces\AiToolResultInterface;

/**
 * Sends MCP failures to the central logger without retaining an operation's Workbench.
 *
 * SDK warnings and exceptions, including exceptions logged at debug level, are persisted
 * at error level so normal log buffering cannot discard them. Routine SDK traffic and
 * request payloads are not forwarded. STDERR is the last resort if logging itself fails.
 */
class McpLogger extends AbstractLogger
{
    /** @var \WeakMap<\Throwable, bool>|null */
    private static ?\WeakMap $reported = null;

    /**
     * Logs an exception once across nested MCP boundaries and preserves its diagnostic ID.
     *
     * A non-started Workbench can initialize the logger without authentication or database
     * access, allowing bootstrap and authentication failures to be recorded too.
     *
     * @param \Throwable $error
     * @param WorkbenchInterface|null $workbench
     * @return \Throwable
     */
    public static function logException(\Throwable $error, ?WorkbenchInterface $workbench = null) : \Throwable
    {
        self::$reported ??= new \WeakMap();
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if (isset(self::$reported[$cause])) {
                self::$reported[$error] = true;
                return $error;
            }
        }
        $original = $error;
        if (! $error instanceof ExceptionInterface) {
            $error = new InternalError('MCP failure: ' . $error->getMessage(), null, $error);
        }
        try {
            $level = LogLevelDataType::compareLogLevels($error->getLogLevel(), LoggerInterface::ERROR) > 0
                ? $error->getLogLevel() : LoggerInterface::ERROR;
            ($workbench ?? new Workbench())->getLogger()->logException($error, $level);
        } catch (\Throwable $loggingError) {
            fwrite(STDERR, 'MCP logging failed: ' . $loggingError->getMessage()
                . PHP_EOL . 'Original MCP error: ' . $error . PHP_EOL);
        }
        self::$reported[$original] = true;
        self::$reported[$error] = true;
        return $error;
    }

    /**
     * Logs failed-result diagnostics before conversation persistence can fail.
     *
     * Warning-only failures are centrally logged without changing the result's diagnostic
     * severity. Ordinary warnings on successful results retain their existing behavior.
     *
     * @param AiToolResultInterface $result
     * @param string $toolName
     * @param string $conversationId
     * @return string[] Log IDs for the client-facing result.
     */
    public static function logToolResult(AiToolResultInterface $result, string $toolName, string $conversationId) : array
    {
        $logIds = [];
        foreach ($result->getExceptions() as $error) {
            if ($result->isFailed() || LogLevelDataType::compareLogLevels($error->getLogLevel(), LoggerInterface::ERROR) >= 0) {
                self::logException($error, $result->getWorkbench());
                $logIds[] = $error->getId();
            }
        }
        if ($result->isFailed() && $result->getExceptions() === []) {
            $error = new RuntimeException(
                'MCP tool "' . $toolName . '" returned a failed result. Conversation: ' . $conversationId
                . PHP_EOL . implode(PHP_EOL, array_merge($result->getErrors(), $result->getWarnings()))
            );
            self::logException($error, $result->getWorkbench());
            $logIds[] = $error->getId();
        }
        return $logIds;
    }

    /**
     * Routes SDK failures without copying arbitrary context such as tool arguments into logs.
     *
     * {@inheritDoc}
     * @see \Psr\Log\LoggerInterface::log()
     *
     * @param mixed $level
     * @param string|\Stringable $message
     * @param array<string, mixed> $context
     * @return void
     */
    public function log($level, string|\Stringable $message, array $context = []) : void
    {
        if (($context['exception'] ?? null) instanceof \Throwable) {
            self::logException($context['exception']);
        } elseif (LogLevelDataType::compareLogLevels($level, LoggerInterface::WARNING) >= 0) {
            self::logException(new RuntimeException('MCP: ' . $message));
        }
    }
}
