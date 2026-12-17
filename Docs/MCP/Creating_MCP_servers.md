# Creating MCP servers

[Deutsch](../Translations/de/MCP/Creating_MCP_servers.md)

An MCP server is configured like an AI agent, but it does not talk to an LLM. It offers a set of
[tools](../AI/Tools/index.md) to an AI assistant running in an IDE. The assistant's own LLM decides
when to call them. See the [overview](index.md) for the big picture.

## Create the endpoint

1. In **Administration → AI**, open **MCP Servers** and create a server.
2. Add a version and enable it. Use the prototype `axenox/genai/AI/Agents/McpServer.php` and leave
   the model connection empty.
3. Configure the tools of the version (see below).
4. Note the fully qualified alias of the server, such as `axenox.GenAI.ide_mcp_server`. Clients
   need this alias, not the display name - see [Using CLI MCP servers](Using_CLI_MCP_servers.md).

As with agents, changes to a published version should be made in a new version. Restart running
MCP servers after changing tools, skills, instructions or the version.

## Choose the tools

Tools are the same prototypes that agents use. Add them to the `tools` of the version's
`CONFIG_UXON` and, if needed, give each tool a name and a description that tells the assistant
when to use it. For example, to offer a read-only model search:

```json
{
  "tools": {
    "SearchModel": {
      "alias": "axenox.GenAI.ModelSearchTool",
      "description": "Searches model components and their usages."
    }
  }
}
```

Alternatively - or additionally - [assign skills](#use-skills) to the version.

Tools are executed with the permissions of the operating-system user running the MCP server.
Offer only tools that user may use, and prefer read-only tools for assistants.

## Write instructions

Like agents, MCP servers need good instructions. Write them as Markdown in the **Instructions**
field of the version: explain what the tools are for, in which order to use them and what to
avoid. The server advertises this guidance to the client, which decides how to use it with its assistant.

Like agent instructions, they can contain [concepts](../AI/Concepts/index.md) as
`[#placeholders#]`. These are rendered when the MCP server starts, not for each client message.
Do not put secrets into instructions or concept output - every connected client receives the text.

## Use concepts

Configure concepts in the version's `CONFIG_UXON` and place their names in the **Instructions**
field, for example `Platform documentation:\n\n[#platform_docs#]`:

```json
{
  "concepts": {
    "platform_docs": {
      "alias": "axenox.GenAI.AppDocsConcept",
      "app_alias": "exface.Core",
      "starting_page": "index.md",
      "depth": 0
    }
  }
}
```

Concepts receive the MCP server as their task handler and an empty startup prompt: no external
chat messages, conversation, selected input data, page or widget. They can use server-side context
such as documentation, configured data sources and the authenticated user. Formula and configuration
placeholders are resolved using the same mechanism as in agents.

Each concept remains responsible for checking the context it needs. Errors raised by concepts
or unresolved instruction placeholders prevent startup and appear in the server log; existing
prototype-specific fallback behavior remains unchanged. For example, `[#~input:UID#]` cannot be
resolved without input data. Concepts that contribute tools make those tools available through MCP.
Restart the MCP server to refresh generated instructions after changing concepts or their source data.

## Use skills

Assign [skills](../AI/Skills/index.md) to the endpoint version to reuse tools, instructions and
concepts. Direct and nested skill tools are advertised through MCP. A tool
configured directly in the version replaces a skill tool with the same name.

Instructions of assigned skills are appended after the version's instructions, in assignment order.
Empty skill instructions are skipped; skills can provide all guidance even if the version's field is
empty. Inside skill instructions, placeholders for nested skills are resolved only where referenced.
Skill concepts use the same [startup context](#use-concepts) as endpoint concepts, including inside
nested skills. Concept-contributed tools and nested skill tools remain available even when their
instruction placeholder is not used.

If an assigned skill no longer exists, it is skipped when loading the MCP server. A warning
exception in the server log identifies the missing skill and the affected endpoint version.
Other assigned skills continue to load.

Restart the MCP process after changing a skill or its assignment. Skills are non-versioned, so a
skill change affects every endpoint version that uses it after restart. MCP clients decide how to
use the advertised instructions with their assistant.

## Group the calls in conversations

Every call is recorded in a conversation, so you can follow what assistants did. Calls close in
time form one conversation. Optional properties in the version's `CONFIG_UXON` change this:

| UXON property | Default | Meaning |
| --- | --- | --- |
| `conversation_inactivity_timeout_seconds` | `300` | Seconds without a call, after which a new conversation starts. |
| `conversation_grouping_scope` | `"session"` | `"session"` keeps the calls of one client session together. `"user"` also combines sessions of the same user, which can mix separate clients and chats. |
| `devmode` | `false` | Marks new conversations as development activity, so they stay out of production statistics. |

## Review calls and errors

In **Administration → AI → MCP Servers**, select the endpoint and open **Details** for a conversation.
**Conversation** shows the messages and warnings, **Tool calls** shows every call with its arguments
and result. Without a chat identifier from the client, a conversation is one MCP session, not
necessarily one chat in the IDE.

If a tool fails, its result in the client ends with `Log ID: xxx`. Search for this ID in the Power UI
error monitor to open the details. The ID belongs to the installation running the MCP server - a log
ID in the body of an HTTP response from a web service belongs to that remote service instead.

If the server does not start at all, the IDE shows the error text and a `Log ID` in its MCP output.
Use the ID in the error monitor in the same way.

## Next steps

- [Connect VS Code or PhpStorm](Using_CLI_MCP_servers.md)
- [Check the endpoint with MCP Inspector](Testing_MCP_Servers.md)
- [How MCP servers work internally](../Development/MCP/index.md)
