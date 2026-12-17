<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Mcp;

use axenox\GenAI\AI\Agents\McpServer;
use axenox\GenAI\AI\Skills\GenericSkill;
use axenox\GenAI\Common\AbstractAiTaskHandler;
use axenox\GenAI\Common\Selectors\AiAgentSelector;
use axenox\GenAI\Interfaces\AiPromptInterface;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Exceptions\TemplateRenderer\TemplateRendererRuntimeError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks MCP skill guidance without external chat data, a database or started Workbench.
 */
class McpSkillInstructionsTest extends TestCase
{
    /**
     * Assigned skill instructions follow server instructions in assignment order.
     */
    public function testAppendsSkillsAndSkipsEmptyInstructions() : void
    {
        $server = $this->createServer('Server guidance');
        $this->assignSkills($server, [
            $this->createSkill($server, 'first', 'First skill'),
            $this->createSkill($server, 'empty', " \n "),
            $this->createSkill($server, 'second', 'Second skill')
        ]);

        self::assertSame("Server guidance\n\nFirst skill\n\nSecond skill", $server->getInstructions());
        self::assertSame("Server guidance\n\nFirst skill\n\nSecond skill", $server->getInstructions());
    }

    /**
     * Skills supply guidance even when the endpoint has no instructions of its own.
     */
    public function testSkillOnlyGuidanceHasNoLeadingSeparator() : void
    {
        $server = $this->createServer();
        $this->assignSkills($server, [$this->createSkill($server, 'skill', 'Skill guidance')]);

        self::assertSame('Skill guidance', $server->getInstructions());
    }

    /**
     * An endpoint without any non-empty guidance retains the optional null result.
     */
    public function testEmptyGuidanceRemainsNull() : void
    {
        $server = $this->createServer();
        self::assertNull($server->getInstructions());

        $this->assignSkills($server, [$this->createSkill($server, 'empty', '')]);
        self::assertNull($server->getInstructions());
    }

    /**
     * Nested instructions are included only where the parent references their local placeholder.
     */
    public function testResolvesNestedSkillsOnlyAtTheirPlaceholders() : void
    {
        $server = $this->createServer('Server guidance');
        $parent = $this->createSkill($server, 'parent', "Parent\n\\[#\\~child#]");
        $child = $this->createSkill($server, '~child', 'Child [#grandchild#]');
        (new \ReflectionProperty(GenericSkill::class, 'skills'))->setValue($child, [
            $this->createSkill($server, 'grandchild', 'Grandchild')
        ]);
        (new \ReflectionProperty(GenericSkill::class, 'skills'))->setValue($parent, [
            $child,
            $this->createSkill($server, 'unused', '[#unsupported#]')
        ]);
        $this->assignSkills($server, [$parent]);

        self::assertSame("Server guidance\n\nParent\nChild Grandchild", $server->getInstructions());
    }

    /**
     * Unsupported placeholders fail explicitly rather than leaking into advertised instructions.
     */
    #[DataProvider('unsupportedPlaceholders')]
    public function testRejectsUnavailablePlaceholders(string $placeholder) : void
    {
        $server = $this->createServer();
        $skill = $this->createSkill($server, 'skill', '[#' . $placeholder . '#]');
        $this->assignSkills($server, [$skill]);

        $this->expectException(TemplateRendererRuntimeError::class);
        $this->expectExceptionMessage($placeholder);
        $server->getInstructions();
    }

    /**
     * Unknown placeholders and unavailable input/page context still fail at startup.
     *
     * @return array<string,array{string}>
     */
    public static function unsupportedPlaceholders() : array
    {
        return [
            'unknown' => ['unknown'],
            'input' => ['~input:NAME'],
            'app' => ['~app:alias']
        ];
    }

    /**
     * Creates an unstarted real Workbench and an endpoint without persisted model access.
     */
    private function createServer(?string $instructions = null) : McpServer
    {
        $workbench = new Workbench(['DEBUG.LIVE_CLASS_AUTOLOADER' => false]);
        return new McpServer(
            new AiAgentSelector($workbench, McpServer::class),
            new UxonObject(['instructions' => $instructions])
        );
    }

    /**
     * Creates a real skill with the server's startup rendering context.
     */
    private function createSkill(McpServer $server, string $placeholder, string $instructions) : GenericSkill
    {
        return new GenericSkill($server, $this->getStartupPrompt($server), $placeholder, new UxonObject(['instructions' => $instructions]));
    }

    /**
     * Supplies skill instances without loading persisted skill records.
     *
     * @param GenericSkill[] $skills
     */
    private function assignSkills(McpServer $server, array $skills) : void
    {
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skills'))->setValue($server, $skills);
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skillsPrompt'))->setValue($server, $this->getStartupPrompt($server));
    }

    /**
     * Shares the real startup context with manually supplied skill fixtures.
     */
    private function getStartupPrompt(McpServer $server) : AiPromptInterface
    {
        return (new \ReflectionMethod(McpServer::class, 'getInstructionPrompt'))->invoke($server);
    }
}
