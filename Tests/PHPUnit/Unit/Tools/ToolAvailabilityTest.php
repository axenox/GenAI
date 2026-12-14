<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Tools;

use axenox\GenAI\AI\Tools\GitTool;
use axenox\GenAI\AI\Tools\MockTool;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\CommonLogic\Workbench;
use PHPUnit\Framework\TestCase;

/**
 * Verifies that availability metadata stays separate from descriptions and rules.
 *
 * @author GitHub Copilot
 */
final class ToolAvailabilityTest extends TestCase
{
    /**
     * UXON can temporarily disable a tool and restore its normal availability.
     *
     * @return void
     */
    public function testDisabledUxonProperty(): void
    {
        $tool = new MockTool(new Workbench(), new UxonObject(['disabled' => true]));
        self::assertTrue($tool->isDisabled());

        $tool->importUxonObject(new UxonObject(['disabled' => false]));
        self::assertFalse($tool->isDisabled());
        self::assertNull($tool->getDisabledReason());
    }

    /**
     * A reason can be explicitly null or omitted when enabling a disabled tool.
     *
     * @return void
     */
    public function testDisabledReasonIsNullableAndOptional(): void
    {
        $tool = new MockTool(new Workbench());
        $tool->setDisabled(true, null);
        self::assertTrue($tool->isDisabled());
        self::assertNull($tool->getDisabledReason());

        $tool->setDisabled(true, 'Configure the optional connection.');
        self::assertSame($tool, $tool->setDisabled(false));
        self::assertFalse($tool->isDisabled());
        self::assertNull($tool->getDisabledReason());
    }

    /**
     * Disabling a tool records the remedy without changing its description or rules.
     *
     * @return void
     */
    public function testDisabledReasonDoesNotChangeDescriptionOrRules(): void
    {
        $tool = new GitTool(new Workbench(), new UxonObject(['description' => 'Inspect Git changes.']));
        $rules = $tool->getRules();
        $tool->setDisabled(true, 'the Git client is missing. Install Git to enable this tool.');

        self::assertSame('Inspect Git changes.', $tool->getDescription());
        self::assertSame('the Git client is missing. Install Git to enable this tool.', $tool->getDisabledReason());
        self::assertSame($rules, $tool->getRules());
    }

    /**
     * Enabling a tool clears its reason without changing the description.
     *
     * @return void
     */
    public function testReenablingRestoresDescription(): void
    {
        $tool = new MockTool(new Workbench(), new UxonObject(['description' => 'Read optional data.']));
        $tool->setDisabled(true, 'the optional app must be installed.');
        self::assertSame('the optional app must be installed.', $tool->getDisabledReason());
        self::assertSame('Read optional data.', $tool->getDescription());

        $tool->setDisabled(false, '');

        self::assertSame('Read optional data.', $tool->getDescription());
        self::assertNull($tool->getDisabledReason());
        self::assertFalse($tool->isDisabled());
    }

    /**
     * Reading a description never evaluates optional prerequisites.
     *
     * @return void
     */
    public function testDescriptionDoesNotCheckAvailability(): void
    {
        $tool = $this->getMockBuilder(MockTool::class)
            ->setConstructorArgs([new Workbench(), new UxonObject(['description' => 'Read optional data.'])])
            ->onlyMethods(['isDisabled'])
            ->getMock();
        $tool->expects(self::never())->method('isDisabled');

        self::assertSame('Read optional data.', $tool->getDescription());
    }
}
