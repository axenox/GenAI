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

Alternatively - or additionally - assign [skills](../AI/Skills/index.md) to the version. An MCP
server uses the **tools** of its skills, including nested ones. It does not use their instructions
or concepts. A tool configured directly in the version replaces a skill tool with the same name.

Tools are executed with the permissions of the operating-system user running the MCP server.
Offer only tools that user may use, and prefer read-only tools for assistants.

## Write instructions

Like agents, MCP servers need good instructions. Write them as Markdown in the **Instructions**
field of the version: explain what the tools are for, in which order to use them and what to
avoid. The client passes them to its assistant as written.

Unlike agent instructions, they are **static text**: [concepts](../AI/Concepts/index.md) and
`[#placeholders#]` are not rendered. Do not put secrets into them - every client sees the text.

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
