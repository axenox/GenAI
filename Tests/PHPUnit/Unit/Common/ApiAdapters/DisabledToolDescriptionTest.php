<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\Common\ApiAdapters;

use axenox\GenAI\Common\ApiAdapters\ClaudeMessagesApiRequestAdapter;
use axenox\GenAI\Common\ApiAdapters\CompletionsApiRequestAdapter;
use axenox\GenAI\Common\ApiAdapters\ResponsesApiRequestAdapter;
use axenox\GenAI\Common\DataQueries\AiQuery;
use axenox\GenAI\Common\Mcp\AiToolMcpAdapter;
use axenox\GenAI\DataConnectors\ClaudeConnector;
use axenox\GenAI\DataConnectors\OpenAiConnector;
use axenox\GenAI\Interfaces\AiToolInterface;
use exface\Core\CommonLogic\Selectors\DataConnectorSelector;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\CommonLogic\Workbench;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies availability-aware presentation at the LLM and MCP adapter boundaries.
 *
 * @author GitHub Copilot
 */
final class DisabledToolDescriptionTest extends TestCase
{
    /**
     * Disabled tools advertise their remedy without evaluating connection-dependent rules.
     *
     * @param string $api
     * @param bool $disabled
     * @param string|null $description
     * @return void
     */
    #[DataProvider('toolStates')]
    public function testBundlesDescriptionWithRulesOrDisabledReason(string $api, bool $disabled, ?string $description): void
    {
        $reason = 'the API connection is missing. Configure it to enable this tool.';
        $rules = 'Read the API metadata before making requests.';
        $tool = $this->createMock(AiToolInterface::class);
        $tool->method('getName')->willReturn('optional_api');
        $tool->method('getArguments')->willReturn([]);
        $tool->method('getDescription')->willReturn($description);
        $tool->expects(self::once())->method('isDisabled')->willReturn($disabled);
        $tool->expects($disabled ? self::once() : self::never())->method('getDisabledReason')->willReturn($reason);
        $tool->expects($disabled ? self::never() : self::once())->method('getRules')->willReturn($rules);

        if ($api === 'mcp') {
            $advertisedDescription = (new AiToolMcpAdapter($tool))->createDefinition()->description;
        } else {
            $workbench = new Workbench();
            $query = (new AiQuery($workbench))->addTool($tool);
            $configuration = new UxonObject(['model' => 'fixture']);
            if ($api === 'claude') {
                $connector = new ClaudeConnector(new DataConnectorSelector($workbench, ClaudeConnector::class), $configuration);
                $adapter = new ClaudeMessagesApiRequestAdapter($connector);
            } else {
                $connector = new OpenAiConnector(new DataConnectorSelector($workbench, OpenAiConnector::class), $configuration);
                $adapter = $api === 'responses'
                    ? new ResponsesApiRequestAdapter($connector)
                    : new CompletionsApiRequestAdapter($connector);
            }
            $request = json_decode($adapter->buildBody($query), false, 512, JSON_THROW_ON_ERROR);
            $definition = $api === 'completions' ? $request->tools[0]->function : $request->tools[0];
            $advertisedDescription = $definition->description;
        }

        $expected = $disabled
            ? 'WARNING: this tool is disabled because ' . $reason . ($description !== null ? "\n\n" . $description : '')
            : $description . "\n\n" . $rules;
        self::assertSame($expected, $advertisedDescription);
        self::assertSame($description, $tool->getDescription());
    }

    /**
     * Covers every adapter, unchanged enabled rules, and disabled tools without descriptions.
     *
     * @return iterable<string, array{string, bool, string|null}>
     */
    public static function toolStates(): iterable
    {
        foreach (['responses', 'completions', 'claude', 'mcp'] as $api) {
            yield $api . ' enabled' => [$api, false, 'Read optional API data.'];
            yield $api . ' disabled' => [$api, true, 'Read optional API data.'];
            yield $api . ' disabled without description' => [$api, true, null];
        }
    }
}
