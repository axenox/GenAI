<?php
namespace axenox\GenAI\Tests\PHPUnit\Integration\Conversation;

use axenox\GenAI\Common\Mcp\McpWorkbenchScope;
use axenox\GenAI\DataTypes\AiConversationTypeDataType;
use axenox\GenAI\Factories\AiFactory;
use exface\Core\CommonLogic\DataSheets\CrudCounter;
use exface\Core\DataConnectors\PostgreSqlConnector;
use exface\Core\DataTypes\ComparatorDataType;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Factories\DataSheetFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regresses error feedback on restored PostgreSQL conversations without contacting an LLM.
 */
class ConversationErrorFeedbackTest extends TestCase
{
    /**
     * Covers preservation of an existing rating and automatic rating of an unrated conversation.
     *
     * @return iterable<string,array{int|null,int}>
     */
    public static function ratings() : iterable
    {
        yield 'rated' => [4, 4];
        yield 'unrated' => [null, 1];
    }

    /**
     * Feedback updates must not write an agent version or mask the diagnostic that caused them.
     *
     * @param int|null $rating
     * @param int $expectedRating
     * @return void
     */
    #[DataProvider('ratings')]
    public function testRestoredConversationKeepsErrorAndAgentVersion(?int $rating, int $expectedRating) : void
    {
        $selector = getenv('GENAI_TEST_HANDLER');
        if ($selector === false || $selector === '') {
            self::markTestSkipped('Set GENAI_TEST_HANDLER to an installed handler in a PostgreSQL installation.');
        }
        $originalErrorHandler = set_error_handler(static fn() => false);
        restore_error_handler();
        $originalExceptionHandler = set_exception_handler(static function (\Throwable $error) : void {});
        restore_exception_handler();
        $conversationId = null;
        $workbench = McpWorkbenchScope::start();
        try {
            $sheet = DataSheetFactory::createFromObjectIdOrAlias($workbench, 'axenox.GenAI.AI_CONVERSATION');
            if (! ($sheet->getMetaObject()->getDataConnection() instanceof PostgreSqlConnector)) {
                self::markTestSkipped('This regression requires PostgreSQL conversation storage.');
            }
            $handler = AiFactory::createTaskHandlerFromString($workbench, $selector);
            $conversation = AiFactory::createConversation($handler, null, [
                'TYPE' => AiConversationTypeDataType::AGENT, 'TITLE' => 'Error feedback regression',
                'RATING' => $rating, 'RATING_FEEDBACK' => 'Existing feedback'
            ]);
            $conversationId = $conversation->getConversationId();
            $sheet->getColumns()->addMultiple([
                'AI_AGENT', 'AI_AGENT_VERSION_NO', 'AGENT_VERSION__UID', 'AGENT_VERSION__MODIFIED_ON',
                'RATING', 'RATING_FEEDBACK'
            ]);
            $sheet->getFilters()->addConditionFromString('UID', $conversationId, ComparatorDataType::EQUALS);
            $sheet->dataRead();
            $before = $sheet->getRow(0);
            // Restoration includes the related UID and message aggregates that triggered PostgreSQL 22P02.
            $restored = AiFactory::createConversation($handler, $conversationId);
            $counter = new CrudCounter($workbench);
            $counter->start([$workbench->model()->getObject('axenox.GenAI.AI_AGENT_VERSION')]);
            $error = new RuntimeException('Recursive tool-call limit regression');
            try {
                self::assertSame($error, $restored->saveError($error));
                $restored->saveError(new RuntimeException('Second error regression'));
            } finally {
                $counter->stop();
            }
            self::assertSame(0, (int) $counter->getWrites(), 'Saving feedback must never write an agent version.');
            $sheet->dataRead();
            self::assertSame($expectedRating, (int) $sheet->getCellValue('RATING', 0));
            self::assertSame(
                "Existing feedback\n\nError: Recursive tool-call limit regression\n\nError: Second error regression",
                $sheet->getCellValue('RATING_FEEDBACK', 0)
            );
            foreach (['AI_AGENT', 'AI_AGENT_VERSION_NO', 'AGENT_VERSION__UID', 'AGENT_VERSION__MODIFIED_ON'] as $alias) {
                self::assertSame($before[$alias], $sheet->getCellValue($alias, 0), $alias . ' must remain unchanged.');
            }
            $messages = DataSheetFactory::createFromObjectIdOrAlias($workbench, 'axenox.GenAI.AI_MESSAGE');
            $messages->getColumns()->addMultiple(['MESSAGE', 'ROLE', 'ERROR_LOG_ID']);
            $messages->getFilters()->addConditionFromString('AI_CONVERSATION', $conversationId, ComparatorDataType::EQUALS);
            $messages->getFilters()->addConditionFromString('ERROR_LOG_ID', $error->getId(), ComparatorDataType::EQUALS);
            $messages->dataRead();
            self::assertSame(1, $messages->countRows());
            self::assertSame('error', $messages->getCellValue('ROLE', 0));
            self::assertStringContainsString($error->getMessage(), $messages->getCellValue('MESSAGE', 0));
        } finally {
            try {
                if ($conversationId !== null) {
                    foreach (['AI_MESSAGE', 'AI_CONVERSATION'] as $alias) {
                        $cleanup = DataSheetFactory::createFromObjectIdOrAlias($workbench, 'axenox.GenAI.' . $alias);
                        $cleanup->getFilters()->addConditionFromString(
                            $alias === 'AI_CONVERSATION' ? 'UID' : 'AI_CONVERSATION',
                            $conversationId, ComparatorDataType::EQUALS
                        );
                        $cleanup->dataDelete();
                    }
                }
            } finally {
                try {
                    McpWorkbenchScope::stop($workbench);
                } finally {
                    set_error_handler($originalErrorHandler);
                    set_exception_handler($originalExceptionHandler);
                }
            }
        }
    }
}
