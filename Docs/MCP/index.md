# MCP servers

[Deutsch](../Translations/de/MCP/index.md)

The Model Context Protocol (MCP) lets AI assistants in tools like VS Code or PhpStorm use tools
from your Power UI installation - for example, to search the metamodel or read and write tickets.
You configure an MCP server in Power UI much like an AI agent: choose its tools, add instructions
for the assistant and publish a version. The IDE then starts the server on demand.

## How it works

```mermaid
flowchart LR
    Dev(["Developer"])

    subgraph Client["Your computer"]
        VSC["VS Code<br/>Copilot Chat"]
    end

    LLM["LLM<br/>(model provider)"]

    subgraph PowerUI["Power UI installation"]
        MCP["MCP server<br/>(started by VS Code)"]
        WB["Workbench<br/>runs the tools with your permissions"]
        Data[("Apps, model<br/>and data sources")]
        Log[("Error log and<br/>conversation monitor")]
    end

    Dev -->|"asks a question"| VSC
    VSC <-->|"prompts, tool requests,<br/>answers"| LLM
    VSC <-->|"lists and calls tools<br/>(MCP via stdio)"| MCP
    MCP -->|"tool call"| WB
    WB -->|"reads / writes"| Data
    WB -->|"records every call<br/>and every error"| Log
    WB -->|"tool result"| MCP
```

- The **LLM is connected to VS Code only**. It never talks to Power UI directly: it asks VS Code to
  call a tool, and VS Code forwards the request to the MCP server.
- The **workbench executes the tool** with the permissions of the operating-system user, who runs the
  MCP server, and returns the result to VS Code.
- The **workbench does the logging**: every call is recorded in the conversation monitor and
  every error in the regular error log. The LLM and the IDE do not write these logs.

## MCP servers and agents

MCP servers are configured very similarly to [AI agents](../AI/Agents/index.md):

| | AI agent | MCP server |
| --- | --- | --- |
| Configured in | **Administration → AI** | **Administration → AI → MCP Servers** |
| Versions | Yes - enable a version to publish changes | Yes - enable a version to publish changes |
| [Tools](../AI/Tools/index.md) | Yes | Yes - the same tool prototypes |
| [Skills](../AI/Skills/index.md) | Yes | Yes - tools, instructions and concepts |
| Instructions | Yes, with [concepts](../AI/Concepts/index.md) as placeholders | Yes, with concepts rendered at startup |
| LLM connection | Required | Not needed - the LLM runs in the client |
| Who talks to the LLM | The agent | The client (VS Code, PhpStorm, ...) |

## Contents

- [Creating MCP servers](Creating_MCP_servers.md) - configure the tools, instructions and monitoring of an endpoint
- [Using CLI MCP servers](Using_CLI_MCP_servers.md) - connect VS Code or PhpStorm to an endpoint
- [Testing MCP servers](Testing_MCP_Servers.md) - check what an endpoint offers
- [Development documentation](../Development/MCP/index.md) - architecture, logging and automated tests

## Finding errors

If a tool fails, its result in the client contains a `Log ID`. Search for it in the Power UI error
monitor to see the full details. See [Creating MCP servers](Creating_MCP_servers.md#review-calls-and-errors).
