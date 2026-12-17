# Model context protocol (MCP) support

[Deutsch](../../Translations/de/Development/MCP/index.md)

Developer documentation for the MCP support of GenAI. Designers find how to configure and connect
MCP servers in the [MCP documentation](../../MCP/index.md).

## MCP servers

- [CLI MCP servers](MCP_servers_via_CLI.md) - components, when each is started and stopped, logging and rules for tools
- [MCP conversation logging](MCP_conversation_logging.md) - how calls are grouped and recorded in the conversation monitor
- [Automated MCP tests](Automated_MCP_tests.md) - unit tests, smoke test and logging checks

## MCP clients & tools

Currently, we do not support integrating third-party MCP servers. In future we could easily act as a proxy for them, allowing LLMs to access multiple MCP server through a single API or even masking them behind regular tool calls.
