<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Mcp;

use axenox\GenAI\Common\AiToolResultString;
use axenox\GenAI\Common\Mcp\AiToolMcpAdapter;
use axenox\GenAI\Common\Mcp\McpLogger;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Verifies failed-result logging independently of conversation or database persistence.
 */
class McpToolResultLoggingTest extends TestCase
{
    /**
     * A failed argument-normalization warning gets a real log ID without reclassification.
     *
     * @return void
     */
    public function testWarningOnlyFailureIsLoggedAndReferenced(): void
    {
        $workbench = new Workbench();
        $warning = new RuntimeException('Use an advertised argument.');
        $warning->setLogLevel(LoggerInterface::WARNING);
        $result = (new AiToolResultString($workbench, '', null, [], [$warning]))->setFailed(true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->with($warning, LoggerInterface::ERROR);
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);

        $ids = McpLogger::logToolResult($result, 'ExampleTool', 'conversation');
        $converted = AiToolMcpAdapter::convertResult($result, $ids);

        self::assertSame([$warning->getId()], $ids);
        self::assertSame(LoggerInterface::WARNING, $warning->getLogLevel());
        self::assertSame(['Use an advertised argument.'], $result->getWarnings());
        self::assertTrue($converted->isError);
        self::assertStringContainsString('Log ID: ' . $warning->getId(), $converted->content[0]->text);
    }

    /**
     * Corrective rejections without exceptions also have searchable central diagnostics.
     *
     * @return void
     */
    public function testExceptionlessFailureIsLoggedWithItsReason(): void
    {
        $workbench = new Workbench();
        $result = AiToolMcpAdapter::createRejectedResult($workbench, 'Use an allowed method.');
        $logged = null;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('logException')->willReturnCallback(
            static function (\Throwable $error) use (&$logged, $logger): LoggerInterface {
                $logged = $error;
                return $logger;
            }
        );
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);

        $ids = McpLogger::logToolResult($result, 'ExampleTool', 'conversation');

        self::assertInstanceOf(RuntimeException::class, $logged);
        self::assertStringContainsString('Use an allowed method.', $logged->getMessage());
        self::assertStringContainsString('Conversation: conversation', $logged->getMessage());
        self::assertSame([$logged->getId()], $ids);
    }

    /**
     * Successful results keep ordinary warnings out of the central error monitor.
     *
     * @return void
     */
    public function testSuccessfulWarningDoesNotBecomeAnError(): void
    {
        $workbench = new Workbench();
        $warning = new RuntimeException('Optional data was omitted.');
        $warning->setLogLevel(LoggerInterface::WARNING);
        $result = new AiToolResultString($workbench, 'Useful output.', null, [], [$warning]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('logException');
        (new ReflectionProperty(Workbench::class, 'logger'))->setValue($workbench, $logger);

        self::assertSame([], McpLogger::logToolResult($result, 'ExampleTool', 'conversation'));
        self::assertFalse($result->isFailed());
        self::assertSame('Useful output.', $result->getValue());
    }
}
