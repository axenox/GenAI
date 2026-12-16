<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Conversation;

use axenox\GenAI\Common\AiConversation;
use axenox\GenAI\Exceptions\AiConversationNotFoundError;
use axenox\GenAI\Interfaces\AiTaskHandlerInterface;
use exface\Core\CommonLogic\DataSheets\DataSheet;
use exface\Core\CommonLogic\Model\Model;
use exface\Core\CommonLogic\Model\Relation;
use exface\Core\CommonLogic\Workbench;
use exface\Core\DataConnectors\TransparentConnector;
use exface\Core\DataTypes\ComparatorDataType;
use exface\Core\DataTypes\RelationCardinalityDataType;
use exface\Core\Factories\DataConnectionFactory;
use exface\Core\Factories\MetaObjectFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks conversation write projections with real columns and an isolated persistence boundary.
 */
class AiConversationUpdateTest extends TestCase
{
    /**
     * {@inheritDoc}
     * @see TestCase::tearDown()
     */
    protected function tearDown() : void
    {
        MetaObjectFactory::clearCache(null, true, true);
    }

    /**
     * Supplies successful and missing-row persistence outcomes.
     *
     * @return iterable<string,array{int}>
     */
    public static function affectedRows() : iterable
    {
        yield 'updated' => [1];
        yield 'no longer available' => [0];
    }

    /**
     * Excludes related, aggregate and read-only non-system attributes, retaining local system snapshots.
     *
     * @param int $affectedRows
     * @return void
     */
    #[DataProvider('affectedRows')]
    public function testUpdatesOnlyConversationColumns(int $affectedRows) : void
    {
        $workbench = new Workbench();
        (new \ReflectionProperty(Workbench::class, 'mm'))->setValue($workbench, new Model($workbench));
        $connection = DataConnectionFactory::createFromPrototype($workbench, TransparentConnector::class);
        $object = MetaObjectFactory::createTemporary(
            $workbench, 'Conversation update fixture', '', \exface\Core\QueryBuilders\DummyQueryBuilder::class, $connection
        );
        foreach (['UID', 'MODIFIED_ON', 'TITLE', 'USER', 'AGENT_VERSION', 'READ_ONLY'] as $alias) {
            $attribute = MetaObjectFactory::addAttributeTemporary($object, $alias, $alias, $alias);
            $attribute->setSystem(in_array($alias, ['UID', 'MODIFIED_ON'], true));
            $attribute->setWritable(! in_array($alias, ['UID', 'MODIFIED_ON', 'READ_ONLY'], true));
        }
        $object->setUidAttributeAlias('UID');
        $key = $object->getAttribute('AGENT_VERSION');
        $key->setRelationFlag(true);
        $object->addRelation(new Relation(
            $workbench, RelationCardinalityDataType::N_TO_ONE($workbench),
            $key->getId(), 'AGENT_VERSION', '', $object, $key, $object->getId()
        ));
        $row = [
            'UID' => 'conversation-id', 'MODIFIED_ON' => '2026-01-01 10:00:00',
            'TITLE' => 'Original', 'USER' => 'owner-id', 'AGENT_VERSION' => 'agent-id-2.0',
            'AGENT_VERSION__UID' => 'agent-id-2.0', 'AGENT_VERSION__MODIFIED_ON' => 'version-snapshot',
            'UID:COUNT' => 3, 'AGENT_VERSION__UID:COUNT' => 3, 'READ_ONLY' => 'Stored'
        ];
        $updateSheet = $this->getMockBuilder(DataSheet::class)
            ->setConstructorArgs([$object])
            ->onlyMethods(['dataUpdate'])
            ->getMock();
        $updateSheet->addRow($row);
        $updateSheet->getFilters()->addConditionFromString('UID', 'conversation-id', ComparatorDataType::EQUALS);
        $updateSheet->getFilters()->addConditionFromString('USER', 'owner-id', ComparatorDataType::EQUALS);
        $filters = $updateSheet->getFilters()->exportUxonObject()->toArray();
        $source = $this->getMockBuilder(DataSheet::class)
            ->setConstructorArgs([$object])
            ->onlyMethods(['copy'])
            ->getMock();
        $source->addRow($row);
        // Keep real system-column extraction; replace only its copy and the eventual database write.
        $source->method('copy')->willReturn($updateSheet);
        $updateSheet->expects($this->once())->method('dataUpdate')->with(false)
            ->willReturnCallback(static function () use ($updateSheet, $filters, $affectedRows) : int {
                self::assertSame([
                    'UID' => 'conversation-id', 'MODIFIED_ON' => '2026-01-01 10:00:00', 'TITLE' => 'Updated'
                ], $updateSheet->getRow(0));
                self::assertSame($filters, $updateSheet->getFilters()->exportUxonObject()->toArray());
                $updateSheet->setCellValue('MODIFIED_ON', 0, '2026-01-01 10:01:00');
                return $affectedRows;
            });
        $handler = $this->createStub(AiTaskHandlerInterface::class);
        $handler->method('getWorkbench')->willReturn($workbench);
        $conversation = $this->getMockBuilder(AiConversation::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getConversationData'])
            ->getMock();
        $conversation->method('getConversationData')->willReturn($source);
        $conversation->__construct($handler, 'conversation-id');
        if ($affectedRows === 0) {
            $this->expectException(AiConversationNotFoundError::class);
            $this->expectExceptionMessage('Conversation no longer available.');
        }
        (new \ReflectionMethod(AiConversation::class, 'updateConversationData'))->invoke(
            $conversation, ['TITLE' => 'Updated', 'READ_ONLY' => 'Must not write']
        );
        self::assertSame('Updated', $conversation->getTitle());
        self::assertSame('2026-01-01 10:01:00', $source->getCellValue('MODIFIED_ON', 0));
        self::assertSame('agent-id-2.0', $source->getCellValue('AGENT_VERSION__UID', 0));
        self::assertSame(3, $source->getColumns()->getByExpression('UID:COUNT')->getValue(0));
        self::assertSame('Stored', $source->getCellValue('READ_ONLY', 0));
    }
}
