<?php
namespace axenox\GenAI\Tests\PHPUnit\Unit\DataConnectors;

use axenox\GenAI\DataConnectors\OpenAiConnector;
use exface\Core\CommonLogic\Selectors\DataConnectorSelector;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\CommonLogic\Workbench;
use exface\Core\Factories\DataConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Covers multiline LLM cost formulas loaded from connection variables.
 */
class OpenAiConnectionVariablePlaceholdersTest extends TestCase
{
    /**
     * Both variable sources must preserve multiline formulas and their usage placeholders.
     *
     * @return void
     */
    public function testImportsMultilineCostFormulaFromVariables() : void
    {
        $key = 'EXFACE_TEST_OPENAI_MULTILINE_COST_FORMULA';
        $server = $_SERVER;
        $environmentValue = getenv($key);
        $formula = "([#$.completion_tokens#] * 8 / 1000000)\r\n"
            . "+ ([#$.prompt_tokens#] * 2 / 1000000)\n";
        $workbench = new Workbench([
            'SERVER.INSTALLATION_NAME' => 'openai-connection-variables-unit-test',
            'DEBUG.LIVE_CLASS_AUTOLOADER' => false
        ]);

        try {
            $_SERVER[$key] = $formula;
            putenv($key . '=' . $formula);

            foreach (['~system:', '~env:'] as $prefix) {
                $connection = DataConnectionFactory::create(
                    new DataConnectorSelector($workbench, OpenAiConnector::class),
                    new UxonObject([
                        'model' => 'example-model',
                        'url' => 'https://example.com/v1',
                        'costs_calculation' => '[#' . $prefix . $key . '#]'
                    ])
                );

                $this->assertSame($formula, $connection->exportUxonObject()->getProperty('costs_calculation'));
                $this->assertSame('example-model', $connection->exportUxonObject()->getProperty('model'));
                $this->assertSame('https://example.com/v1', $connection->exportUxonObject()->getProperty('url'));
            }
        } finally {
            $_SERVER = $server;
            putenv($environmentValue === false ? $key : $key . '=' . $environmentValue);
        }
    }
}
