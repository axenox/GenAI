<?php
namespace axenox\GenAI\Facades;

use axenox\GenAI\Factories\McpFactory;
use axenox\GenAI\Common\Mcp\McpLogger;
use exface\Core\Exceptions\RuntimeException;
use Mcp\Server\Transport\StdioTransport;

/**
 * Owns the CLI process boundary for an MCP server using STDIO transport.
 *
 * Endpoint loading and authenticated Workbench operation scopes remain independent of the
 * long-lived protocol transport.
 */
final class AiMcpCliServerFacade
{
    /**
     * Runs the selected MCP server until its input stream is closed.
     *
     * @param string $endpointSelector Endpoint selector supplied by the MCP client configuration.
     * @return int Process exit code returned by the SDK transport.
     */
    public function run(string $endpointSelector) : int
    {
        try {
            $server = McpFactory::createServer($endpointSelector);
            $exitCode = $server->run(new StdioTransport(logger: new McpLogger()));
            if ($exitCode !== 0) {
                McpLogger::logException(new RuntimeException(
                    'MCP endpoint "' . $endpointSelector . '" stopped with exit code ' . $exitCode . '.'
                ));
            }
            return $exitCode;
        } catch (\Throwable $error) {
            throw McpLogger::logException($error);
        }
    }
}