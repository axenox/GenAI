<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Mcp;

use axenox\GenAI\AI\Agents\McpServer;
use axenox\GenAI\AI\Concepts\MockConcept;
use axenox\GenAI\AI\Skills\GenericSkill;
use axenox\GenAI\Common\AbstractAiTaskHandler;
use axenox\GenAI\Common\Selectors\AiAgentSelector;
use axenox\GenAI\Tests\PHPUnit\Support\McpStartupConcept;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Exceptions\TemplateRenderer\TemplateRendererRuntimeError;
use PHPUnit\Framework\TestCase;

/**
 * Exercises concepts in MCP endpoint and nested skill instructions with a real startup context.
 */
class McpConceptInstructionsTest extends TestCase
{
    /**
     * Endpoint concepts use an empty prompt rather than external HTTP/chat state.
     */
    public function testRendersEndpointConceptWithEmptyStartupContext() : void
    {
        $server = $this->createServer([
            'instructions' => "Server\n\\[#\\~context#]",
            'concepts' => ['~context' => ['class' => McpStartupConcept::class]]
        ]);

        self::assertSame(
            "Server\n" . McpServer::class . '|no messages|no input|no page|no conversation',
            $server->getInstructions()
        );
        self::assertSame(['concept_time'], array_keys($server->getTools()));
    }

    /**
     * Concepts render inside assigned and nested skills, with local placeholder scopes.
     */
    public function testRendersSkillAndNestedSkillConcepts() : void
    {
        $server = $this->createServer([
            'instructions' => 'Endpoint [#context#]',
            'concepts' => ['context' => ['class' => MockConcept::class, 'value' => 'endpoint']]
        ]);
        $prompt = (new \ReflectionMethod(McpServer::class, 'getInstructionPrompt'))->invoke($server);
        $parent = new GenericSkill($server, $prompt, 'parent', new UxonObject([
            'instructions' => 'Skill [#context#] [#child#]',
            'concepts' => ['context' => ['class' => MockConcept::class, 'value' => 'parent']]
        ]));
        $child = new GenericSkill($server, $prompt, 'child', new UxonObject([
            'instructions' => 'Child [#context#]',
            'concepts' => ['context' => ['class' => MockConcept::class, 'value' => 'nested']]
        ]));
        (new \ReflectionProperty(GenericSkill::class, 'skills'))->setValue($parent, [$child]);
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skills'))->setValue($server, [$parent]);
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skillsPrompt'))->setValue($server, $prompt);

        self::assertSame("Endpoint endpoint\n\nSkill parent Child nested", $server->getInstructions());
    }

    /**
     * Concept tools are available without rendering skill text and retain standard toolbox merging.
     */
    public function testLoadsSkillConceptToolsAndPreservesToolboxMerging() : void
    {
        $server = $this->createServer([
            'tools' => ['concept_time' => [
                'class' => \axenox\GenAI\AI\Tools\GetTimeTool::class,
                'description' => 'Direct endpoint tool'
            ]]
        ]);
        $prompt = (new \ReflectionMethod(McpServer::class, 'getInstructionPrompt'))->invoke($server);
        $skill = new GenericSkill($server, $prompt, 'skill', new UxonObject([
            'concepts' => ['context' => ['class' => McpStartupConcept::class]]
        ]));
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skills'))->setValue($server, [$skill]);
        (new \ReflectionProperty(AbstractAiTaskHandler::class, 'skillsPrompt'))->setValue($server, $prompt);

        self::assertSame(
            "Direct endpoint tool\n\nContributed by concept",
            $server->getTool('concept_time')->getDescription()
        );
        self::assertNull($server->getInstructions());
    }

    /**
     * Concepts determine whether required prompt context is missing and propagate their error.
     */
    public function testMissingUserPromptFailsExplicitly() : void
    {
        $server = $this->createServer([
            'instructions' => '[#context#]',
            'concepts' => ['context' => [
                'class' => McpStartupConcept::class,
                'require_user_prompt' => true
            ]]
        ]);

        $this->expectException(TemplateRendererRuntimeError::class);
        $this->expectExceptionMessage('requires a user prompt');
        $server->getInstructions();
    }

    /**
     * Unknown endpoint placeholders cannot leak unresolved into the advertised guidance.
     */
    public function testUnknownEndpointPlaceholderFails() : void
    {
        $server = $this->createServer(['instructions' => '[#missing#]']);

        $this->expectException(TemplateRendererRuntimeError::class);
        $this->expectExceptionMessage('missing');
        $server->getInstructions();
    }

    /**
     * An unused concept cannot mask an unavailable input placeholder in the renderer.
     */
    public function testMissingInputIsNotMaskedByUnusedConcept() : void
    {
        $server = $this->createServer([
            'instructions' => '[#~input:UID#]',
            'concepts' => ['unused' => ['class' => MockConcept::class, 'value' => 'Unused']]
        ]);

        $this->expectException(TemplateRendererRuntimeError::class);
        $this->expectExceptionMessage('~input:UID');
        $server->getInstructions();
    }

    /**
     * Unused concept output is not generated, but its contributed tools remain available.
     */
    public function testUnusedConceptDoesNotRequireOutputContext() : void
    {
        $server = $this->createServer([
            'instructions' => 'Server guidance',
            'concepts' => ['unused' => [
                'class' => McpStartupConcept::class,
                'require_user_prompt' => true
            ]]
        ]);

        self::assertSame('Server guidance', $server->getInstructions());
        self::assertSame(['concept_time'], array_keys($server->getTools()));
    }

    /**
     * Creates a real, unstarted Workbench without persisted endpoint access.
     *
     * @param array<string,mixed> $config
     */
    private function createServer(array $config) : McpServer
    {
        return new McpServer(
            new AiAgentSelector(new Workbench(['DEBUG.LIVE_CLASS_AUTOLOADER' => false]), McpServer::class),
            new UxonObject($config)
        );
    }
}
