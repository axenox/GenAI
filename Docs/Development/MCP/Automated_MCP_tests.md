# Automated MCP tests

[Deutsch](../../Translations/de/Development/MCP/Automated_MCP_tests.md)

For checking what an endpoint advertises with MCP Inspector, see
[Testing MCP servers](../../MCP/Testing_MCP_Servers.md).

## Automated verification

From the **GenAI package root**, run `composer test:unit` for the Workbench-free tests, or
see [Testing](../../Testing/index.md) for running them inside ExFace. For the example endpoint,
apply the conversation schema/model migrations, then run:

```powershell
.\Tests\Integration\Mcp\assert-endpoint-smoke.ps1 -EndpointSelector axenox.GenAI.ide_mcp_server
```

The smoke test requires both `SearchModel` and `SearchComponents`. It checks the advertised
schemas, model-search argument normalization, read-only calls with text and numeric queries,
rejection of invalid model-search arguments, recovery after errors, and clean `STDOUT`.
Component-registry searches are checked with a query and with the query omitted.
The example model-search tool declares no enum values or argument defaults; those cases need
a tool that advertises them. To send the JSON-RPC fixture directly:

```powershell
Get-Content .\Tests\Integration\Mcp\endpoint-smoke.jsonl | php .\bin\mcp axenox.GenAI.ide_mcp_server
```

A bare launch waits for requests on `STDIN`. Closing `STDIN` ends the process.

`McpConceptInstructionsTest` covers endpoint and nested skill concept rendering, the empty startup
prompt, concept-contributed tools, toolbox merging and missing-context failures.
`McpSkillInstructionsTest` covers instruction ordering, empty guidance, nested placement and
unavailable placeholders. These tests use an unstarted real Workbench without database access.

## Verify logging

`McpLoggerTest` and `McpToolResultLoggingTest` cover the central logging boundaries: foreign
errors wrapped once, nested boundaries logging a failure only once, SDK warnings and debug-level
exceptions, protocol errors of non-tool requests, and failed results that carry warnings or no
exception at all. They replace the logger of the Workbench and do not need a database.

To check the process boundary manually, start an endpoint that does not exist
(`php .\bin\mcp axenox.GenAI.no_such_endpoint`): it must exit with code 1 and print a `Log ID` on
`STDERR` that appears in the error monitor, while `STDOUT` stays empty.

## Verify conversation logging

`McpConversationContractTest` covers grouping boundaries, explicit-chat separation, request/Fiber
isolation, blocked initial persistence, SDK rejections before invocation, and conversion from
durable diagnostics. These Workbench-free checks do not prove database allocation under contention
or authorization. Without the required migrations, the live smoke test intentionally blocks tool
calls rather than executing them without an audit.

In the configured installation, also verify persisted initial and completed messages, rejected
attempts, shared grouping, and overlapping requests. The smoke test deliberately sends invalid
requests, so expect rejection warnings in the [conversation monitor](MCP_conversation_logging.md).
