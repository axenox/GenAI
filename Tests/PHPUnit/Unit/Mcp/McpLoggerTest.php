<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Mcp;

use axenox\GenAI\Common\Mcp\McpConversationEvents;
use axenox\GenAI\Common\Mcp\McpLogger;
use axenox\GenAI\Common\Mcp\McpRequestBridge;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Exceptions\InternalError;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Factories\LoggerFactory;
use exface\Core\Interfaces\Log\LoggerInterface;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\Request\PingRequest;
use Mcp\Server\Event\ErrorEvent;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Session\Session;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Verifies MCP diagnostics survive SDK severity choices and nested process boundaries.
 */
class McpLoggerTest extends TestCase
{
    /**
     * Foreign PHP errors gain platform debug details and are not lost at warning severity.
     *
     * @return void
     */
    public function testForeignErrorIsWrappedAndLogged(): void
    {
        $workbench = new Workbench();
        $original = new \TypeError('Invalid tool metadata.');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with(
            self::callback(static fn(\Throwable $error): bool =>
                $error instanceof InternalError && $error->getPrevious() === $original
            ),
            LoggerInterface::CRITICAL
        );
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);

        self::assertInstanceOf(InternalError::class, McpLogger::logException($original, $workbench));
    }

    /**
     * Factory, facade and CLI propagation must not log the same failure repeatedly.
     *
     * @return void
     */
    public function testNestedBoundariesLogOnceAndPreserveExceptionId(): void
    {
        $workbench = new Workbench();
        $error = new RuntimeException('Endpoint initialization failed.');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with($error, LoggerInterface::CRITICAL);
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);

        self::assertSame($error, McpLogger::logException($error, $workbench));
        self::assertSame($error, McpLogger::logException($error, $workbench));
        $outer = new \RuntimeException('Transport failed.', 0, $error);
        self::assertSame($outer, McpLogger::logException($outer, $workbench));
    }

    /**
     * The SDK reports recoverable tool exceptions at debug level; these still need a log.
     *
     * @return void
     */
    public function testSdkExceptionIsPersistedWithoutCopyingRequestContext(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $error = new RuntimeException('Tool invocation failed.');
        $logger->expects(self::once())->method('logException')->with($error, LoggerInterface::CRITICAL);
        $property = new ReflectionProperty(LoggerFactory::class, 'logger');
        $previous = $property->getValue();
        $property->setValue(null, $logger);
        try {
            (new McpLogger())->debug('Tool call failed.', [
                'exception' => $error,
                'arguments' => ['private' => 'Do not forward request context.'],
            ]);
        } finally {
            $property->setValue(null, $previous);
        }
    }

    /**
     * Protocol warnings are persisted, while routine SDK payload traces are not forwarded.
     *
     * @return void
     */
    public function testSdkWarningIsPersistedButNormalTrafficIsNotLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with(
            self::callback(static fn(\Throwable $error): bool => $error->getMessage() === 'MCP: Invalid protocol message.'),
            LoggerInterface::CRITICAL
        );
        $property = new ReflectionProperty(LoggerFactory::class, 'logger');
        $previous = $property->getValue();
        $property->setValue(null, $logger);
        try {
            $adapter = new McpLogger();
            $adapter->debug('Received payload.', ['message' => 'Private request data.']);
            $adapter->info('Server started.');
            $adapter->warning('Invalid protocol message.');
        } finally {
            $property->setValue(null, $previous);
        }
    }

    /**
     * Errors from non-tool requests must reach the logger even without conversation records.
     *
     * @return void
     */
    public function testNonToolProtocolErrorIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with(
            self::callback(static fn(\Throwable $error): bool =>
                $error->getMessage() === 'MCP ping failed (-32603): Protocol request failed.'
            ),
            LoggerInterface::CRITICAL
        );
        $property = new ReflectionProperty(LoggerFactory::class, 'logger');
        $previous = $property->getValue();
        $property->setValue(null, $logger);
        try {
            $event = new ErrorEvent(
                Error::forInternalError('Protocol request failed.', 1),
                new PingRequest(),
                new Session(new InMemorySessionStore()),
                null
            );
            $events = new McpConversationEvents('example.App.endpoint:1.0', 'connection', new McpRequestBridge());

            self::assertSame($event, $events->dispatch($event));
        } finally {
            $property->setValue(null, $previous);
        }
    }
}
