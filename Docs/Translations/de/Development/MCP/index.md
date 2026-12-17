# Model Context Protocol (MCP)

[English](../../../../Development/MCP/index.md)

Entwicklungsdokumentation zur MCP-Unterstützung von GenAI. Wie Designer MCP-Server konfigurieren und
verbinden, steht in der [MCP-Dokumentation](../../MCP/index.md).

## MCP-Server

- [CLI-MCP-Server](MCP_servers_via_CLI.md) - Komponenten, wann jede gestartet und beendet wird, Protokollierung und Regeln für Tools
- [MCP-Konversationsprotokoll](MCP_conversation_logging.md) - wie Aufrufe gruppiert und in der Konversationsübersicht gespeichert werden
- [Automatische MCP-Tests](Automated_MCP_tests.md) - Unit-Tests, Smoke-Test und Protokollierungsprüfungen

## MCP-Clients und Tools

Derzeit wird die Einbindung von MCP-Servern Dritter nicht unterstützt. In Zukunft könnten wir leicht als Proxy für sie dienen und LLMs den Zugriff auf mehrere MCP-Server über eine einzige API ermöglichen oder sie hinter regulären Tool-Aufrufen verbergen.
