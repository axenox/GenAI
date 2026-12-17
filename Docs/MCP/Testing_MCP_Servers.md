# Testing MCP servers

[Deutsch](../Translations/de/MCP/Testing_MCP_Servers.md)

Use MCP Inspector to check what an endpoint advertises independently of your IDE. For
installation paths and endpoint configuration, see [Using CLI MCP servers](Using_CLI_MCP_servers.md).

## Test with MCP Inspector

Check `node -v` against the
[current Inspector requirements](https://github.com/modelcontextprotocol/inspector/blob/main/docs/v1-to-v2-migration.md#requirements)
before installing. Run these PowerShell commands from the **ExFace installation root**.
Substitute your script path, selector, and tool as needed:

```powershell
npm install --global @modelcontextprotocol/inspector
mcp-inspector --cli php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server --method tools/list --format json
mcp-inspector --cli php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server --method tools/call --tool-name SearchModel --tool-arg search_query=AI_AGENT
```

For the interactive interface, run `mcp-inspector php .\vendor\bin\mcp axenox.GenAI.ide_mcp_server`.
To verify that two endpoints expose different tool sets, run `tools/list` for both selectors
and compare each result with its endpoint configuration.

After a call, open the endpoint in **Administration → AI → MCP Servers**: the call and its result
appear in the conversation monitor. See [Creating MCP servers](Creating_MCP_servers.md#review-calls-and-errors).

Developers can find the automated test suite in [Automated MCP tests](../Development/MCP/Automated_MCP_tests.md).
