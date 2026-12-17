# Command line MCP servers

[Deutsch](../../Translations/de/Development/MCP/MCP_servers_via_CLI.md)

A CLI MCP server is a PHP process started by an MCP client (VS Code, PhpStorm, ...) with
`vendor/bin/mcp <endpoint-selector>`. It talks to the client over standard input and output
(STDIO) using the official PHP MCP SDK (`mcp/sdk`) and exposes the tools of one enabled
[`McpServer`](../../../AI/Agents/McpServer.php) version. For the designer's view see
[Creating MCP servers](../../MCP/Creating_MCP_servers.md).

## Components

| Component | Purpose | Lifetime |
| --- | --- | --- |
| `bin/mcp` | Entry point: configures PHP error output, calls the facade and turns uncaught errors into an exit code. | Process |
| `AiMcpCliServerFacade` | Owns the process boundary: creates the server, runs the STDIO transport, reports transport failures. | Process |
| `McpFactory` | Loads the endpoint once and builds immutable tool definitions and combined server/skill instructions for the SDK. | Startup only |
| `McpWorkbenchScope` | Starts, authenticates and stops a short-lived Workbench. | One per scope |
| SDK `Server` and `StdioTransport` | Protocol, JSON-RPC framing, schema validation. Owned by the SDK. | Process |
| `McpLogger` | PSR-3 adapter and shared reporting helper. Sends SDK and MCP errors to the central logger. Holds no Workbench. | Process |
| `McpConversationEvents` | Listens to SDK events and records every `tools/call` before it is validated. | Process, no Workbench |
| `AiToolMcpHandler` | Executes one tool call in its own Workbench. | Per call |
| Central logger | The Workbench's regular log (daily CSV and debug widgets), the same as for any other request. | Process-wide, see below |

## Process lifetime

```mermaid
sequenceDiagram
    autonumber
    participant C as MCP client
    participant P as bin/mcp + facade
    participant F as McpFactory
    participant W as Workbench
    participant L as Central logger
    participant S as SDK server (STDIO)

    C->>P: start php vendor/bin/mcp selector
    P->>P: load autoloader, send PHP errors to STDERR
    P->>F: createServer(selector)

    rect rgb(235, 245, 255)
    Note over F,W: Startup scope - the only scope outside of tool calls
    F->>W: new Workbench and start()
    W->>L: logger is created here, first use in this process
    F->>W: authenticate as the operating-system user
    F->>W: load exact endpoint version, build tool definitions and server/skill instructions
    Note over F,W: tool rules are evaluated now, disabled tools get a warning text
    F->>W: stop(), close all database connections
    end

    F-->>P: immutable server definition, no Workbench kept
    P->>S: run(StdioTransport) with McpLogger as SDK logger

    Note over S: Idle - no Workbench is alive between requests
    C->>S: initialize, tools/list, ping
    S-->>C: answered from the stored definitions

    C->>S: tools/call
    Note over S,W: Every call starts and stops its own Workbenches - see next diagram

    C->>S: closes STDIN
    S-->>P: exit code 0

    alt startup or transport error
        P->>L: McpLogger writes the exception (unstarted Workbench is enough to reach the logger)
        P-->>C: STDERR with message and Log ID, exit code 1
    end
```

The central logger is **process-wide**: the first Workbench created in the process builds it and
all later scopes reuse it. `McpLogger` does not need a started Workbench either - for errors
before any scope exists, it creates an unstarted Workbench only to reach that logger. If even
this fails, it writes the original error and the logging error to `STDERR`.

At startup, `McpServer::getInstructions()` appends non-empty assigned skill instructions to the
rendered endpoint text. It reuses `GenericSkill` for endpoint concepts and supplies one `AiPrompt`
created from an explicit empty HTTP request, never HTTP globals. This rendering context has an empty
message list and no conversation, page, widget or selected input. `AbstractConcept` and concept
factories accept `AiTaskHandlerInterface`, so MCP does not need a dummy AI agent.

Endpoint, skill and nested skill concepts use the same context; their tool models join the normal
toolbox, with directly configured tools applied last. Formula and configuration resolvers work as
in agents. Raised concept errors and unknown instruction placeholders propagate to the factory,
which logs startup failures. Prototype-specific fallback behavior remains unchanged. Custom concept
constructors must accept the task-handler contract rather than require an AI agent.
The SDK keeps only combined text and immutable tool definitions after the startup Workbench stops.

## One tool call

```mermaid
sequenceDiagram
    autonumber
    participant C as MCP client
    participant S as SDK server
    participant E as McpConversationEvents
    participant H as AiToolMcpHandler
    participant W as Workbench
    participant L as Central logger

    C->>S: tools/call
    S->>E: RequestEvent (before validation)

    rect rgb(235, 245, 255)
    Note over E,W: Receipt scope
    E->>W: new Workbench, start(), authenticate
    E->>W: allocate conversation, save the in-progress tool message
    E->>W: stop(), close connections
    end

    alt the request could not be saved
        E->>L: McpLogger writes the error
        S-->>C: JSON-RPC error, tool is not executed
    else request saved
        S->>S: validate the arguments against the advertised schema
        alt schema or tool name invalid
            S->>E: ErrorEvent
            E->>L: McpLogger writes the error
            rect rgb(255, 245, 235)
            Note over E,W: Rejection scope
            E->>W: new Workbench, start(), authenticate
            E->>W: complete the saved message as rejected
            E->>W: stop(), close connections
            end
            S-->>C: JSON-RPC error
        else valid
            S->>H: execute(arguments)
            rect rgb(235, 255, 240)
            Note over H,W: Execution scope
            H->>W: new Workbench, start(), authenticate
            H->>W: recreate exact handler version and tool, call the tool
            H->>L: McpLogger writes errors of failed results first
            H->>W: save results to the conversation
            H->>W: stop(), close connections
            end
            S->>E: ResponseEvent (already completed, nothing to do)
            S-->>C: result, failed results end with Log ID
        end
    end
```

### Workbench scopes at a glance

| Scope | Started by | Does | Stopped |
| --- | --- | --- | --- |
| Startup | `McpFactory::createServer()` | Loads the endpoint and builds tool definitions. | Before the first request is read |
| Receipt | `McpConversationEvents` on `RequestEvent` | Saves the attempt before the SDK validates it. | Right after saving |
| Execution | `AiToolMcpHandler::execute()` | Recreates the handler and tool and runs the call. | In a `finally` block after the call |
| Rejection | `McpConversationEvents` on `ErrorEvent` | Completes the record of a call the SDK refused. | Right after saving |

Every scope is created by `McpWorkbenchScope::start()` and ended by `McpWorkbenchScope::stop()`. Nothing
else is shared between scopes: Workbench, task handler, tool instances, authentication state and
conversation objects are recreated each time. Only scalar correlation data lives in the
`McpRequestBridge`. When a scope stops, the Workbench is stopped and its data connections
**and** the separate model-loader connection are closed, even if stopping fails. Otherwise an idle
read transaction would hold database locks between requests.

## Logging and errors

Failures are written to the central log at the point where they happen, so they never depend on
the conversation being saved:

- **Startup and process errors** - endpoint loading, tool definitions, Workbench startup and
  authentication, transport errors. The process exits with code 1 and prints the message and `Log ID` on
  `STDERR`.
- **SDK errors** - the SDK gets `McpLogger` as its logger. Warnings and errors - including exceptions the
  SDK itself only reports at debug level - are persisted at least with level `ERROR`, so log buffering
  does not discard them. Routine SDK traffic and request payloads are not copied.
- **Protocol errors** - every SDK `ErrorEvent`, including errors of requests that are not tool calls.
  The JSON-RPC response is unchanged and has no log reference.
- **Failed tool results** - logged before the conversation is saved, including warning-only failures
  such as invalid arguments and corrective rejections without an exception. The result text ends with
  `Log ID: xxx` for each logged exception.
- **Persistence and shutdown errors** - reported separately. They never discard a finished result
  and never re-run a tool.

`McpLogger::logException()` writes each exception only once, even if it passes several boundaries,
wraps foreign exceptions in `InternalError` to keep the debug widget available and preserves higher
severities. Authorization denials are logged for security monitoring but not shown to the client
in detail.

Logging does not need successful authentication or a working model database. If PHP, the
autoloader, the configuration or the logger itself cannot be initialized, diagnostics fall back to
`STDERR`.

**Known limitation:** the SDK's private STDIO pre-dispatch refusals - malformed input and some
protocol-version or protocol-era rejections - are returned directly, without calling the logger or
emitting an error event. They remain visible to the client but are not in the central log. Covering them
needs an SDK change; the installed dependency is intentionally left unchanged.

See [MCP conversation logging](MCP_conversation_logging.md) for how calls are recorded in the
conversation monitor.

## Tool adapter

The adapter converts `AiToolInterface` metadata and results at the MCP boundary - tool prototypes
stay MCP-agnostic.

- The advertised description combines the tool's description with its usage rules. For
  disabled tools, it shows the disabled reason instead and does not evaluate the rules. Disabled tools
  stay listed, so clients can explain what must be configured.
- The input schema is generated from the tool's service parameters, preserving custom schemas,
  defaults, examples and required arguments.
- Failed results include `Log ID: xxx` for error-level exceptions, matching the Power UI error monitor.
  The ID refers to the installation running the MCP process.

## Rules for tools and custom code

- **Keep `STDOUT` clean.** Every non-empty line on `STDOUT` must be an MCP JSON-RPC message. Never
  `echo`, `print` or dump data in tools, concepts or events - the client will report a protocol parse
  error. PHP diagnostics are routed to `STDERR`.
- **Do not keep state between calls.** Tools are recreated for every call in a new Workbench. Do not
  hold a Workbench, tool or request state in static variables or the long-lived server.
- **Throw typed exceptions.** Platform exceptions are logged with debug widgets and surface as a `Log ID`.
- **Restart after changes.** The process loads the endpoint version, tools and skills once, at
  startup. Restart it after changing PHP code, endpoint configuration, tools, skills or skill
  assignments.

## Testing

See [Automated MCP tests](Automated_MCP_tests.md).
