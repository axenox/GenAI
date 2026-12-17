# Entwicklungsdokumentation für axenox.GenAI

[English](../../../Development/index.md)

Dokumentation für Entwickler, die die GenAI-App erweitern.

- [AIChat-Widget](AIChat_widget.md) - Fassade-unabhängiges Chat-Widget
- [Kommunikation mit einem LLM](Conversation_with_an_LLM.md) - Konversationen, Queries, Nachrichten und API-Adapter
- [Streaming von Nachrichten an die UI](Streaming_messages_to_UI.md) - Heartbeats, ersetzbare Tool-Batches und zukünftiges Reasoning
- [Model Context Protocol (MCP)](MCP/index.md) - CLI-MCP-Server, Lebenszyklus, Protokollierung und Tests

## PostgreSQL-Statistik-Views

PostgreSQL-Statistik-Views aggregieren UUID-Spalten mit `MAX(column::text)::uuid`,
da PostgreSQL kein eingebautes `MAX(uuid)` besitzt. Die Rückkonvertierung erhält
die UUID-Spaltentypen. Nach dem Update einer betroffenen Installation
`action axenox.PackageManager:InstallApp axenox.GenAI` erneut ausführen, um das
korrigierte statische SQL anzuwenden.

Den Regressionstest für Workflow-Statistiken im App-Verzeichnis gegen eine
PostgreSQL-Testdatenbank ausführen:
`psql -X -v ON_ERROR_STOP=1 -d <test_database> -f Tests/Integration/PostgreSQL/workflow_stats_per_day.sql`.
Er verwendet temporäre Tabellen und setzt seine Änderungen zurück.
